<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CalendarEvent;
use App\Models\CalendarEventAttendee;
use App\Models\IaOfficer;
use App\Models\IaProfile;
use App\Services\AttendanceSheetDocx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attendance sheet of one calendar event.
 *   calendar.view    -> see the list, print, export
 *   calendar.manage  -> add / edit / remove people, mark attendance
 * The number of people marked "present" is copied to the event's "actual participants".
 */
class CalendarAttendanceController extends Controller
{
    public function index(CalendarEvent $event): View
    {
        $this->authorizeView();

        return view('calendar.attendance', [
            'event' => $event->load('office'),
            'typeLabel' => CalendarEvent::typeLabel($event->type),
            'when' => $this->when($event),
            'canManage' => (bool) auth()->user()->hasPermission('calendar.manage'),
            'statuses' => collect(CalendarEventAttendee::STATUSES)->map(fn ($l, $k) => ['key' => $k, 'label' => __($l)])->values(),
            'dataUrl' => route('calendar.attendance.data', $event),
            'storeUrl' => route('calendar.attendance.store', $event),
            'officersUrl' => route('calendar.attendance.officers', $event),
            'markAllUrl' => route('calendar.attendance.mark-all', $event),
        ]);
    }

    /** Everything the page needs in one JSON: rows, totals, the IAs that can be picked and their officers. */
    public function data(CalendarEvent $event): JsonResponse
    {
        $this->authorizeView();

        $rows = $event->attendees()->with('iaProfile:id,ia_name')->orderBy('name')->get();

        $ias = $this->pickableIas($event);
        $officers = IaOfficer::query()
            ->whereIn('ia_profile_id', $ias->pluck('id'))
            ->where('is_active', true)
            ->orderBy('officer_name')
            ->get(['id', 'ia_profile_id', 'officer_name', 'position', 'contact_number'])
            ->groupBy('ia_profile_id')
            ->map(fn ($group) => $group->map(fn ($o) => [
                'id' => $o->id, 'name' => $o->officer_name, 'position' => $o->position, 'contact_number' => $o->contact_number,
            ])->values());

        return response()->json([
            'rows' => $rows->map(fn (CalendarEventAttendee $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'position' => $a->position,
                'sex' => $a->sex,
                'contact_number' => $a->contact_number,
                'is_senior' => (bool) $a->is_senior,
                'is_pwd' => (bool) $a->is_pwd,
                'is_ip' => (bool) $a->is_ip,
                'ip_tribe' => $a->ip_tribe,
                'organization' => $a->organization,
                'ia_id' => $a->ia_profile_id,
                'ia_name' => $a->iaProfile?->ia_name,
                'officer_id' => $a->ia_officer_id,
                'status' => $a->status,
                'remarks' => $a->remarks,
                'update_url' => route('calendar.attendance.update', [$event, $a]),
                'delete_url' => route('calendar.attendance.destroy', [$event, $a]),
            ])->values(),
            'summary' => $this->summary($event),
            'ias' => $ias->map(fn ($ia) => ['id' => $ia->id, 'name' => $ia->ia_name])->values(),
            'targeted' => $event->iaProfiles()->exists(),
            'officers' => $officers,
        ]);
    }

    public function store(Request $request, CalendarEvent $event): JsonResponse
    {
        $this->authorizeManage();

        $data = $this->validated($request, $event);

        if (! empty($data['ia_officer_id']) && $event->attendees()->where('ia_officer_id', $data['ia_officer_id'])->exists()) {
            throw ValidationException::withMessages(['ia_officer_id' => __('That officer is already on the list.')]);
        }

        $attendee = $event->attendees()->create($data + ['created_by' => $request->user()->id]);

        $this->syncActual($event);
        AuditLog::tryRecord('updated', CalendarEvent::ENTITY, $event->id, 'Added attendee "'.$attendee->name.'" to "'.$event->title.'"');

        return response()->json(['message' => __(':name added to the list.', ['name' => $attendee->name])], 201);
    }

    public function update(Request $request, CalendarEvent $event, CalendarEventAttendee $attendee): JsonResponse
    {
        $this->authorizeManage();
        $this->belongs($event, $attendee);

        // the inline status switch only sends "status"; the edit form sends everything
        $statusOnly = $request->has('status') && count($request->except(['_token', '_method'])) === 1;

        $data = $statusOnly
            ? $request->validate(['status' => ['required', Rule::in(array_keys(CalendarEventAttendee::STATUSES))]])
            : $this->validated($request, $event);

        $attendee->update($data);

        $this->syncActual($event);
        AuditLog::tryRecord('updated', CalendarEvent::ENTITY, $event->id, 'Updated attendee "'.$attendee->name.'" ('.$attendee->status.') in "'.$event->title.'"');

        return response()->json(['message' => __('Saved.')]);
    }

    public function destroy(CalendarEvent $event, CalendarEventAttendee $attendee): JsonResponse
    {
        $this->authorizeManage();
        $this->belongs($event, $attendee);

        $attendee->delete();

        $this->syncActual($event);
        AuditLog::tryRecord('updated', CalendarEvent::ENTITY, $event->id, 'Removed attendee "'.$attendee->name.'" from "'.$event->title.'"');

        return response()->json(['message' => __(':name removed from the list.', ['name' => $attendee->name])]);
    }

    /** Add every active officer of the target IAs (or of the IAs sent in ia_ids) who is not on the list yet. */
    public function addOfficers(Request $request, CalendarEvent $event): JsonResponse
    {
        $this->authorizeManage();

        $request->validate(['ia_ids' => ['sometimes', 'array'], 'ia_ids.*' => ['integer']]);

        $allowed = $this->pickableIas($event)->pluck('id');
        $iaIds = $request->filled('ia_ids')
            ? $allowed->intersect($request->input('ia_ids'))->values()
            : ($event->iaProfiles()->exists() ? $event->iaProfiles()->pluck('ia_profiles.id') : collect());

        if ($iaIds->isEmpty()) {
            throw ValidationException::withMessages(['ia_ids' => __('This event has no target IAs. Pick an IA first, or add people one by one.')]);
        }

        $already = $event->attendees()->whereNotNull('ia_officer_id')->pluck('ia_officer_id');

        $officers = IaOfficer::query()
            ->whereIn('ia_profile_id', $iaIds)
            ->where('is_active', true)
            ->whereNotIn('id', $already)
            ->get();

        foreach ($officers as $o) {
            $event->attendees()->create([
                'ia_profile_id' => $o->ia_profile_id,
                'ia_officer_id' => $o->id,
                'name' => $o->officer_name,
                'position' => $o->position,
                'contact_number' => $o->contact_number,
                'status' => 'registered',
                'created_by' => $request->user()->id,
            ]);
        }

        AuditLog::tryRecord('updated', CalendarEvent::ENTITY, $event->id, 'Added '.$officers->count().' IA officers to the attendance of "'.$event->title.'"');

        return response()->json([
            'message' => $officers->isEmpty()
                ? __('Every officer of those IAs is already on the list.')
                : __(':n officers added as registered.', ['n' => $officers->count()]),
        ]);
    }

    /** Everyone still "registered" becomes "present". */
    public function markAll(CalendarEvent $event): JsonResponse
    {
        $this->authorizeManage();

        $n = $event->attendees()->where('status', 'registered')->update(['status' => 'present']);

        $this->syncActual($event);
        AuditLog::tryRecord('updated', CalendarEvent::ENTITY, $event->id, 'Marked '.$n.' registered attendees present in "'.$event->title.'"');

        return response()->json(['message' => $n ? __(':n marked present.', ['n' => $n]) : __('Nobody is waiting to be marked.')]);
    }

    /** Printable attendance sheet with a signature column. */
    public function print(CalendarEvent $event): View
    {
        $this->authorizeView();

        return view('calendar.attendance-print', [
            'event' => $event->load('office'),
            'typeLabel' => CalendarEvent::typeLabel($event->type),
            'when' => $this->when($event),
            'rows' => $event->attendees()->with('iaProfile:id,ia_name')->orderBy('name')->get(),
            'summary' => $this->summary($event),
        ]);
    }

    /** The office's own Form 38 template, filled in (.docx). */
    public function docx(CalendarEvent $event)
    {
        $this->authorizeView();

        $rows = $event->attendees()->with('iaProfile:id,ia_name')->orderBy('name')->get()->map(fn (CalendarEventAttendee $a) => [
            'name' => $a->name,
            'designation' => trim(($a->position ? $a->position.' / ' : '').($a->iaProfile?->ia_name ?: $a->organization), ' /'),
            'contact' => (string) $a->contact_number,
            'sex' => $a->sex,
            'senior' => (bool) $a->is_senior,
            'pwd' => (bool) $a->is_pwd,
            'ip' => (bool) $a->is_ip,
            'tribe' => (string) $a->ip_tribe,
        ])->all();

        $tmp = tempnam(sys_get_temp_dir(), 'att').'.docx';

        AttendanceSheetDocx::build(
            storage_path('app/templates/attendance-template.docx'),
            [
                'type' => CalendarEvent::typeLabel($event->type).' - '.$event->title,
                'venue' => (string) $event->venue,
                'when' => $this->when($event),
            ],
            $rows,
            $tmp,
        );

        return response()->download($tmp, 'Attendance-'.Str::slug($event->title ?: 'event').'.docx')->deleteFileAfterSend(true);
    }

    public function export(CalendarEvent $event): StreamedResponse
    {
        $this->authorizeView();

        $rows = $event->attendees()->with('iaProfile:id,ia_name')->orderBy('name')->get();
        $s = $this->summary($event);

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Attendance');

        $sheet->setCellValue('A1', 'ATTENDANCE SHEET')->mergeCells('A1:H1');
        $sheet->setCellValue('A2', $event->title)->mergeCells('A2:H2');
        $sheet->setCellValue('A3', CalendarEvent::typeLabel($event->type).' · '.$this->when($event))->mergeCells('A3:H3');
        $sheet->setCellValue('A4', trim(($event->venue ? $event->venue.' · ' : '').($event->office?->code ?: $event->office?->name)))->mergeCells('A4:H4');
        $sheet->getStyle('A1:A4')->getFont()->setBold(true);
        $sheet->getStyle('A1')->getFont()->setSize(14);

        $head = ['No.', 'Name', 'Position', 'IA / Organization', 'Sex', 'Contact number', 'Status', 'Remarks'];
        foreach ($head as $i => $label) {
            $sheet->setCellValue([$i + 1, 6], $label);
        }
        $sheet->getStyle('A6:H6')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DCFCE7']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $r = 7;
        foreach ($rows as $i => $a) {
            $values = [$i + 1, $a->name, $a->position, $a->iaProfile?->ia_name ?: $a->organization, $a->sex ? CalendarEventAttendee::SEXES[$a->sex] : '', $a->contact_number, ucfirst($a->status), $a->remarks];
            foreach ($values as $c => $v) {
                // text stays text, so phone numbers keep their leading zeros
                $sheet->getCell([$c + 1, $r])->setValueExplicit((string) ($v ?? ''), DataType::TYPE_STRING);
            }
            $r++;
        }

        if ($rows->isNotEmpty()) {
            $sheet->getStyle('A7:H'.($r - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }

        $r++;
        foreach ([['Registered', $s['total']], ['Present', $s['present']], ['Absent', $s['absent']], ['Male', $s['male']], ['Female', $s['female']], ['IAs represented', $s['ias']]] as [$label, $value]) {
            $sheet->setCellValue('B'.$r, $label)->getStyle('B'.$r)->getFont()->setBold(true);
            $sheet->setCellValue('C'.$r, $value)->getStyle('C'.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $r++;
        }

        foreach (['A' => 6, 'B' => 30, 'C' => 22, 'D' => 30, 'E' => 9, 'F' => 18, 'G' => 12, 'H' => 28] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $filename = 'Attendance_'.Str::slug($event->title).'_'.$event->starts_at->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /* ------------------------------------------------------------------ helpers */

    private function authorizeView(): void
    {
        abort_unless(auth()->user()?->hasPermission('calendar.view'), 403);
    }

    private function authorizeManage(): void
    {
        abort_unless(auth()->user()?->hasPermission('calendar.manage'), 403);
    }

    private function belongs(CalendarEvent $event, CalendarEventAttendee $attendee): void
    {
        abort_unless((int) $attendee->calendar_event_id === (int) $event->id, 404);
    }

    /** IAs that can be added: the event's target IAs, or all IAs of the event's office. */
    private function pickableIas(CalendarEvent $event)
    {
        $targets = $event->iaProfiles()->orderBy('ia_name')->get(['ia_profiles.id', 'ia_profiles.ia_name']);

        return $targets->isNotEmpty()
            ? $targets
            : IaProfile::query()->where('office_id', $event->office_id)->orderBy('ia_name')->get(['id', 'ia_name']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, CalendarEvent $event): array
    {
        $v = $request->validate([
            'ia_profile_id' => ['nullable', 'integer'],
            'ia_officer_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:160'],
            'position' => ['nullable', 'string', 'max:100'],
            'sex' => ['nullable', Rule::in(array_keys(CalendarEventAttendee::SEXES))],
            'contact_number' => ['nullable', 'string', 'max:100'],
            'is_senior' => ['nullable', 'boolean'],
            'is_pwd' => ['nullable', 'boolean'],
            'is_ip' => ['nullable', 'boolean'],
            'ip_tribe' => ['nullable', 'string', 'max:100'],
            'organization' => ['nullable', 'string', 'max:160'],
            'status' => ['required', Rule::in(array_keys(CalendarEventAttendee::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $ia = null;
        if (! empty($v['ia_profile_id'])) {
            $ia = $this->pickableIas($event)->firstWhere('id', (int) $v['ia_profile_id']);

            if (! $ia) {
                throw ValidationException::withMessages(['ia_profile_id' => __('Choose an IA from the list.')]);
            }
        }

        $officer = null;
        if (! empty($v['ia_officer_id'])) {
            $officer = IaOfficer::query()->where('id', $v['ia_officer_id'])->where('ia_profile_id', $ia?->id)->first();

            if (! $officer) {
                throw ValidationException::withMessages(['ia_officer_id' => __('That officer does not belong to the chosen IA.')]);
            }
        }

        $name = trim($v['name'] ?? '') ?: ($officer?->officer_name ?? '');

        if ($name === '') {
            throw ValidationException::withMessages(['name' => __('Enter the name of the participant.')]);
        }

        $clean = fn ($x) => filled($x) ? trim($x) : null;

        return [
            'ia_profile_id' => $ia?->id,
            'ia_officer_id' => $officer?->id,
            'name' => $name,
            'position' => $clean($v['position'] ?? null) ?? $officer?->position,
            'sex' => $clean($v['sex'] ?? null),
            'contact_number' => $clean($v['contact_number'] ?? null) ?? $officer?->contact_number,
            'is_senior' => (bool) ($v['is_senior'] ?? false),
            'is_pwd' => (bool) ($v['is_pwd'] ?? false),
            'is_ip' => (bool) ($v['is_ip'] ?? false),
            'ip_tribe' => ! empty($v['is_ip']) ? $clean($v['ip_tribe'] ?? null) : null,
            'organization' => $ia ? null : $clean($v['organization'] ?? null),
            'status' => $v['status'],
            'remarks' => $clean($v['remarks'] ?? null),
        ];
    }

    /** @return array{total:int, present:int, absent:int, registered:int, male:int, female:int, ias:int, rate:int} */
    private function summary(CalendarEvent $event): array
    {
        $all = $event->attendees()->get(['status', 'sex', 'ia_profile_id']);
        $present = $all->where('status', 'present');
        $total = $all->count();
        $decided = $present->count() + $all->where('status', 'absent')->count();

        return [
            'total' => $total,
            'present' => $present->count(),
            'absent' => $all->where('status', 'absent')->count(),
            'registered' => $all->where('status', 'registered')->count(),
            'male' => $present->where('sex', 'M')->count(),
            'female' => $present->where('sex', 'F')->count(),
            'ias' => $present->pluck('ia_profile_id')->filter()->unique()->count(),
            'rate' => $decided > 0 ? (int) round($present->count() / $decided * 100) : 0,
        ];
    }

    /** Keep the event's "actual participants" equal to the people marked present. */
    private function syncActual(CalendarEvent $event): void
    {
        CalendarEvent::query()->whereKey($event->id)->update([
            'actual_participants' => $event->attendees()->where('status', 'present')->count(),
        ]);
    }

    private function when(CalendarEvent $event): string
    {
        $start = $event->starts_at;
        $end = $event->ends_at;

        if ($event->all_day) {
            return $end && ! $end->isSameDay($start) ? $start->format('M j, Y').' to '.$end->format('M j, Y') : $start->format('F j, Y');
        }

        return $start->format('F j, Y g:i A').($end ? ($end->isSameDay($start) ? ' to '.$end->format('g:i A') : ' to '.$end->format('M j, Y g:i A')) : '');
    }
}
