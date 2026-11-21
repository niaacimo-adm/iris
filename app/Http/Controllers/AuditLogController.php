<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Office;
use App\Support\IaAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Read-only viewer for the audit_logs table. Needs the audit.view permission. */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeView($request);
        $me = $request->user();
        $regionWide = IaAccess::regionWide($me);

        $logs = $this->query($request)
            ->with('user')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $logs,
            'regionWide' => $regionWide,
            'offices' => $regionWide ? Office::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'actions' => $this->distinct('action', $me, $regionWide),
            'entities' => $this->distinct('entity_type', $me, $regionWide),
            'filters' => $request->only(['q', 'action', 'entity_type', 'office_id', 'from', 'to']),
        ]);
    }

    /** CSV of the current filter (max 5,000 rows). The download is itself recorded. */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizeView($request);

        $rows = $this->query($request)->with('user')->orderByDesc('id')->limit(5000)->get();
        AuditLog::tryRecord('export', 'audit_log', null, 'Exported the audit log ('.$rows->count().' rows)');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
            fputcsv($out, ['ID', 'Date and time', 'User', 'Office ID', 'Action', 'Record', 'Record ID', 'Field', 'Old value', 'New value', 'Description', 'IP address']);
            foreach ($rows as $r) {
                fputcsv($out, array_map([$this, 'safeCell'], [
                    $r->id, $r->created_at?->format('Y-m-d H:i:s'), $r->user?->email ?? ('#'.$r->user_id), $r->office_id,
                    $r->action, $r->entity_type, $r->entity_id, $r->field_name, $r->old_value, $r->new_value, $r->description, $r->ip_address,
                ]));
            }
            fclose($out);
        }, 'audit-log-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ---------------------------------------------------------------- */

    private function authorizeView(Request $request): void
    {
        abort_unless($request->user()?->hasPermission('audit.view'), 403);
    }

    private function query(Request $request): Builder
    {
        $me = $request->user();
        $regionWide = IaAccess::regionWide($me);

        return AuditLog::query()
            // Office-scoped roles only ever see their own office.
            ->when(! $regionWide, fn (Builder $q) => $q->where('office_id', $me->office_id))
            ->when($regionWide && $request->filled('office_id'), fn (Builder $q) => $q->where('office_id', (int) $request->input('office_id')))
            ->when($request->filled('action'), fn (Builder $q) => $q->where('action', $request->string('action')))
            ->when($request->filled('entity_type'), fn (Builder $q) => $q->where('entity_type', $request->string('entity_type')))
            ->when($this->validDate($request->input('from')), fn (Builder $q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($this->validDate($request->input('to')), fn (Builder $q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->when($request->filled('q'), function (Builder $q) use ($request) {
                $term = '%'.addcslashes(trim((string) $request->input('q')), '%_\\').'%';
                $q->where(function (Builder $w) use ($term) {
                    $w->where('description', 'like', $term)
                        ->orWhere('ip_address', 'like', $term)
                        ->orWhere('field_name', 'like', $term)
                        ->orWhereIn('user_id', DB::table('users')->where('email', 'like', $term)->select('id'));
                });
            });
    }

    private function validDate(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }

    private function distinct(string $column, $me, bool $regionWide): array
    {
        return AuditLog::query()
            ->when(! $regionWide, fn (Builder $q) => $q->where('office_id', $me->office_id))
            ->distinct()->orderBy($column)->pluck($column)->all();
    }

    /** Stops spreadsheet formulas ("=...", "+...", "-...", "@...") from running when the CSV is opened. */
    private function safeCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && str_contains('=+-@', $value[0]) ? "'".$value : $value;
    }
}
