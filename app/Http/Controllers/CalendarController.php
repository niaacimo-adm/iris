<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CalendarEvent;
use App\Models\CalendarEventAttachment;
use App\Models\IaProfile;
use App\Support\IaAccess;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Calendar of events, seminars and trainings.
 *   calendar.view    -> see the calendar and download attachments
 *   calendar.manage  -> create, edit, reschedule (drag) and delete
 * Office-scoped roles only get their own office's events (OfficeScope on the model).
 */
class CalendarController extends Controller
{
    private const MAX_FILES_PER_EVENT = 10;

    public function index(Request $request): View
    {
        $this->authorizeView();
        $me = $request->user();

        return view('calendar.index', [
            'types' => collect(CalendarEvent::TYPES)
                ->map(fn ($t, $key) => ['key' => $key, 'label' => __($t[0]), 'color' => $t[1]])->values(),
            'statuses' => collect(CalendarEvent::STATUSES)
                ->map(fn ($label, $key) => ['key' => $key, 'label' => __($label)])->values(),
            'canManage' => $me->hasPermission('calendar.manage'),
            'regionWide' => IaAccess::regionWide($me),
            'offices' => IaAccess::allowedOffices($me)
                ->map(fn ($o) => ['id' => $o->id, 'name' => $o->code ?: $o->name])->values(),
            'iaOptions' => IaProfile::query()->orderBy('ia_name')->get(['id', 'ia_name', 'office_id'])
                ->map(fn ($ia) => ['id' => $ia->id, 'name' => $ia->ia_name, 'office_id' => $ia->office_id])->values(),
        ]);
    }

    /** JSON feed for FullCalendar (the visible date range + the filters). */
    public function feed(Request $request): JsonResponse
    {
        $this->authorizeView();

        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date'],
            'types' => ['sometimes', 'array'],
            'types.*' => [Rule::in(array_keys(CalendarEvent::TYPES))],
            'status' => ['nullable', Rule::in(array_keys(CalendarEvent::STATUSES))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $tz = config('app.timezone');
        $start = Carbon::parse($data['start'])->setTimezone($tz);
        $end = Carbon::parse($data['end'])->setTimezone($tz);

        $events = CalendarEvent::query()
            ->with(['office:id,code,name', 'iaProfiles:id,ia_name', 'attachments'])
            ->withCount(['attendees as attendees_total', 'attendees as attendees_present' => fn ($q) => $q->where('status', 'present')])
            ->where('starts_at', '<', $end)
            ->where(fn ($q) => $q
                ->where('ends_at', '>=', $start)
                ->orWhere(fn ($q) => $q->whereNull('ends_at')->where('starts_at', '>=', $start)))
            ->when(! empty($data['types']), fn ($q) => $q->whereIn('type', $data['types']))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$term}%")
                ->orWhere('venue', 'like', "%{$term}%")
                ->orWhere('resource_person', 'like', "%{$term}%")))
            ->orderBy('starts_at')
            ->get()
            ->map(fn (CalendarEvent $e) => $this->payload($e))
            ->values();

        return response()->json($events);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeManage();

        [$data, $iaIds] = $this->validated($request);

        $event = DB::transaction(function () use ($request, $data, $iaIds) {
            $event = CalendarEvent::create($data + [
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $event->iaProfiles()->sync($iaIds);

            return $event;
        });

        $this->storeFiles($request, $event);

        AuditLog::tryRecord('created', CalendarEvent::ENTITY, $event->id,
            'Created '.CalendarEvent::typeLabel($event->type).' "'.$event->title.'" on '.$event->starts_at->format('M j, Y'));

        return response()->json(['message' => __('Event added to the calendar.'), 'id' => $event->id], 201);
    }

    public function update(Request $request, CalendarEvent $event): JsonResponse
    {
        $this->authorizeManage();

        [$data, $iaIds] = $this->validated($request, $event);

        $this->removeAttachments($request, $event);

        $event->fill($data + ['updated_by' => $request->user()->id]);
        $changed = array_keys(array_diff_key($event->getDirty(), ['updated_by' => 1]));

        DB::transaction(function () use ($event, $iaIds) {
            $event->save();
            $event->iaProfiles()->sync($iaIds);
        });

        $this->storeFiles($request, $event);

        AuditLog::tryRecord('updated', CalendarEvent::ENTITY, $event->id,
            'Updated "'.$event->title.'"'.($changed ? ' ('.implode(', ', $changed).')' : ''));

        return response()->json(['message' => __('Event updated.')]);
    }

    /** Drag-and-drop / resize on the calendar. */
    public function dates(Request $request, CalendarEvent $event): JsonResponse
    {
        $this->authorizeManage();

        $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'all_day' => ['sometimes', 'boolean'],
        ]);

        [$start, $end] = $this->normalizeDates($request);

        $event->update(['starts_at' => $start, 'ends_at' => $end, 'all_day' => $request->boolean('all_day'), 'updated_by' => $request->user()->id]);

        AuditLog::tryRecord('updated', CalendarEvent::ENTITY, $event->id,
            'Rescheduled "'.$event->title.'" to '.$start->format('M j, Y'));

        return response()->json(['message' => __('Event rescheduled.')]);
    }

    public function destroy(CalendarEvent $event): JsonResponse
    {
        $this->authorizeManage();

        $event->delete(); // soft delete: attachments stay on disk in case it is restored

        AuditLog::tryRecord('deleted', CalendarEvent::ENTITY, $event->id, 'Deleted "'.$event->title.'"');

        return response()->json(['message' => __('Event deleted.')]);
    }

    public function download(CalendarEvent $event, CalendarEventAttachment $attachment): StreamedResponse
    {
        $this->authorizeView();

        abort_unless((int) $attachment->calendar_event_id === (int) $event->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404, __('The file is no longer on the server.'));

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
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

    /** @return array{0: array<string, mixed>, 1: array<int, int>} the columns to save and the target IA ids */
    private function validated(Request $request, ?CalendarEvent $event = null): array
    {
        $officeIds = IaAccess::allowedOffices($request->user())->pluck('id')->all();

        $v = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(CalendarEvent::TYPES))],
            'status' => ['required', Rule::in(array_keys(CalendarEvent::STATUSES))],
            'office_id' => ['required', 'integer', Rule::in($officeIds)],
            'venue' => ['nullable', 'string', 'max:200'],
            'resource_person' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'expected_participants' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'actual_participants' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'all_day' => ['sometimes', 'boolean'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'ia_ids' => ['sometimes', 'array', 'max:300'],
            'ia_ids.*' => ['integer'],
            'files' => ['sometimes', 'array', 'max:'.self::MAX_FILES_PER_EVENT],
            'files.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png'],
            'remove_attachments' => ['sometimes', 'array'],
            'remove_attachments.*' => ['integer'],
        ], [
            'title.required' => __('Enter the event title.'),
            'starts_at.required' => __('Choose when the event starts.'),
            'ends_at.after_or_equal' => __('The end cannot be earlier than the start.'),
            'office_id.in' => __('You cannot add events for that office.'),
            'files.*.max' => __('Each file must be 10 MB or smaller.'),
            'files.*.mimes' => __('Attach PDF, Word, Excel, PowerPoint or image files only.'),
        ]);

        // keep the number of files per event sane (existing - removed + new)
        if ($event) {
            $remaining = $event->attachments()->whereNotIn('id', $v['remove_attachments'] ?? [])->count();

            if ($remaining + count($request->file('files', [])) > self::MAX_FILES_PER_EVENT) {
                throw ValidationException::withMessages(['files' => __('An event can have at most :n attachments.', ['n' => self::MAX_FILES_PER_EVENT])]);
            }
        }

        [$start, $end] = $this->normalizeDates($request);

        // only IAs of the event's own office can be linked (and only ones this user can see)
        $iaIds = IaProfile::query()
            ->where('office_id', $v['office_id'])
            ->whereIn('id', $v['ia_ids'] ?? [])
            ->pluck('id')
            ->all();

        $columns = [
            'office_id' => (int) $v['office_id'],
            'type' => $v['type'],
            'status' => $v['status'],
            'title' => trim($v['title']),
            'venue' => filled($v['venue'] ?? null) ? trim($v['venue']) : null,
            'resource_person' => filled($v['resource_person'] ?? null) ? trim($v['resource_person']) : null,
            'description' => filled($v['description'] ?? null) ? trim($v['description']) : null,
            'expected_participants' => $v['expected_participants'] ?? null,
            'actual_participants' => $v['actual_participants'] ?? null,
            'all_day' => $request->boolean('all_day'),
            'starts_at' => $start,
            'ends_at' => $end,
        ];

        return [$columns, $iaIds];
    }

    /**
     * All-day events keep whole days (start 00:00, end 23:59:59 of the last day).
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface|null}
     */
    private function normalizeDates(Request $request): array
    {
        $start = Carbon::parse($request->input('starts_at'));
        $end = $request->filled('ends_at') ? Carbon::parse($request->input('ends_at')) : null;

        if ($request->boolean('all_day')) {
            $end = ($end ?? $start)->copy()->endOfDay();
            $start = $start->copy()->startOfDay();
        }

        return [$start, $end];
    }

    private function storeFiles(Request $request, CalendarEvent $event): void
    {
        foreach ($request->file('files', []) as $file) {
            $name = $file->getClientOriginalName();
            $mime = $file->getClientMimeType();
            $size = $file->getSize();

            $event->attachments()->create([
                'original_name' => mb_substr($name, 0, 255),
                'path' => $file->store("calendar/{$event->id}", 'local'),
                'mime' => $mime,
                'size' => $size,
                'uploaded_by' => $request->user()->id,
            ]);
        }
    }

    private function removeAttachments(Request $request, CalendarEvent $event): void
    {
        $ids = array_map('intval', (array) $request->input('remove_attachments', []));

        if ($ids === []) {
            return;
        }

        $event->attachments()->whereIn('id', $ids)->get()->each(function (CalendarEventAttachment $a) {
            Storage::disk('local')->delete($a->path);
            $a->delete();
        });
    }

    /** One event in the shape FullCalendar wants, plus everything the popup and the form need. */
    private function payload(CalendarEvent $e): array
    {
        $allDay = (bool) $e->all_day;
        $iso = fn (CarbonInterface $d) => $d->format('Y-m-d\TH:i:s');

        // FullCalendar treats an all-day end as exclusive, so send the day after the last day
        $end = $e->ends_at
            ? ($allDay ? $e->ends_at->copy()->addDay()->format('Y-m-d') : $iso($e->ends_at))
            : null;

        $color = CalendarEvent::typeColor($e->type);

        return [
            'id' => $e->id,
            'title' => $e->title,
            'start' => $allDay ? $e->starts_at->format('Y-m-d') : $iso($e->starts_at),
            'end' => $end,
            'allDay' => $allDay,
            'backgroundColor' => $color,
            'borderColor' => $color,
            'classNames' => ['cal-status-'.$e->status],
            'extendedProps' => [
                'type' => $e->type,
                'type_label' => __(CalendarEvent::typeLabel($e->type)),
                'status' => $e->status,
                'status_label' => __(CalendarEvent::STATUSES[$e->status] ?? $e->status),
                'venue' => $e->venue,
                'resource_person' => $e->resource_person,
                'description' => $e->description,
                'expected_participants' => $e->expected_participants,
                'actual_participants' => $e->actual_participants,
                'office_id' => $e->office_id,
                'office' => $e->office?->code ?: $e->office?->name,
                'ia_ids' => $e->iaProfiles->pluck('id')->all(),
                'ias' => $e->iaProfiles->pluck('ia_name')->sort()->values()->all(),
                'form_start' => $allDay ? $e->starts_at->format('Y-m-d') : $e->starts_at->format('Y-m-d\TH:i'),
                'form_end' => $e->ends_at ? ($allDay ? $e->ends_at->format('Y-m-d') : $e->ends_at->format('Y-m-d\TH:i')) : '',
                'attachments' => $e->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'name' => $a->original_name,
                    'size' => $a->size,
                    'url' => route('calendar.attachments.download', [$e, $a]),
                ])->values()->all(),
                'attendance_url' => route('calendar.attendance.index', $e),
                'attendees_total' => (int) ($e->attendees_total ?? 0),
                'attendees_present' => (int) ($e->attendees_present ?? 0),
                'update_url' => route('calendar.update', $e),
                'dates_url' => route('calendar.dates', $e),
                'delete_url' => route('calendar.destroy', $e),
            ],
        ];
    }
}
