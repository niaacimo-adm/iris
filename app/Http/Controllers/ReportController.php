<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\IaLipaEntry;
use App\Models\IaProfile;
use App\Reports\IaProfileReport;
use App\Reports\LipaReport;
use App\Reports\ReportData;
use App\Support\IaAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Excel reports built on the office's own templates (resources/report-templates/):
 *   - IA Profile report   (R5_IA-PROFILE_Template.xlsx)
 *   - LIPA report         (LIPA-REPORT-TEMPLATE.xlsx)
 * Needs the ia.export permission (the LIPA report also needs ia.view, like the LIPA page). Every export is written to the history.
 */
class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $this->requirePermission('ia.export');
        $me = $request->user();

        return view('reports.index', [
            'offices'      => IaAccess::allowedOffices($me),
            'regionWide'   => IaAccess::regionWide($me),
            'statuses'     => IaProfile::STATUSES,
            'canLipa'      => $me->hasPermission('ia.view'),
            'lipaProfiles' => IaProfile::query()
                ->whereIn('id', IaLipaEntry::query()->select('ia_profile_id'))
                ->with('province:id,name')
                ->orderBy('ia_name')
                ->get(['id', 'ia_name', 'province_id']),
            'years'        => IaLipaEntry::query()->distinct()->orderByDesc('crop_year')->pluck('crop_year'),
            'seasons'      => IaLipaEntry::SEASONS,
        ]);
    }

    public function iaProfiles(Request $request): StreamedResponse|RedirectResponse|JsonResponse
    {
        $this->requirePermission('ia.export');
        $me = $request->user();

        $data = $request->validate([
            'office_id' => ['nullable', 'integer', Rule::in(IaAccess::allowedOffices($me)->pluck('id')->all())],
            'as_of'     => ['required', 'date'],
            'status'    => ['nullable', Rule::in(array_keys(IaProfile::STATUSES))],
        ], [
            'as_of.required' => __('Choose the "as of" date of the report.'),
            'office_id.in'   => __('You cannot report on that office.'),
        ]);

        $report = ReportData::iaProfiles($me, $data['office_id'] ?? null, $data['status'] ?? null);

        if ($report['offices'] === []) {
            return $this->fail($request, __('No IA profiles match your choices.'));
        }

        $this->allowHeavyWork();
        $asOf = Carbon::parse($data['as_of']);
        $book = (new IaProfileReport(resource_path('report-templates/R5_IA-PROFILE_Template.xlsx')))->build($report, $asOf);

        AuditLog::record('export', 'ia_profile', null, 'Exported IA profile report as of '.$asOf->toFormattedDateString());

        return $this->download($book, 'IA-Profile-Report_'.$asOf->format('Y-m-d').'.xlsx');
    }

    public function lipa(Request $request): StreamedResponse|RedirectResponse|JsonResponse
    {
        $this->requirePermission('ia.export');
        $this->requirePermission('ia.view');

        $data = $request->validate([
            'ia_profile_id' => ['required', 'integer'],
            'year'          => ['required', 'integer', 'between:2000,2100'],
            'season'        => ['required', Rule::in(array_keys(IaLipaEntry::SEASONS))],
            'sector'        => ['nullable', 'string', 'max:50'],
        ], [
            'ia_profile_id.required' => __('Choose an IA.'),
            'year.required'          => __('Choose the crop year.'),
            'season.required'        => __('Choose the season.'),
        ]);

        // The office scope turns another office's IA into a 404.
        $profile = IaProfile::findOrFail($data['ia_profile_id']);
        $report = ReportData::lipa($profile, (int) $data['year'], $data['season'], $data['sector'] ?? null);

        if ($report['sectors'] === []) {
            return $this->fail($request, __('No LIPA entries found for :ia, :year :season season.', [
                'ia' => $profile->ia_name, 'year' => $data['year'], 'season' => IaLipaEntry::SEASONS[$data['season']],
            ]));
        }

        $this->allowHeavyWork();
        $book = (new LipaReport(resource_path('report-templates/LIPA-REPORT-TEMPLATE.xlsx')))
            ->build($report['ia'], (int) $data['year'], $data['season'], $report['sectors']);

        AuditLog::record('export', 'ia_profile', $profile->id, "Exported LIPA report CY {$data['year']} {$data['season']} season");

        return $this->download($book, 'LIPA_'.Str::slug($profile->ia_name).'_'.$data['year'].'-'.$data['season'].'.xlsx');
    }

    /* ------------------------------------------------------------------ */

    /** The report page downloads through fetch() and wants JSON; a plain browser request gets the usual redirect with a flash message. */
    private function fail(Request $request, string $message): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : back()->withInput()->with('error', $message);
    }

    private function download(Spreadsheet $book, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Building a workbook from a template needs more memory and time than a normal page. */
    private function allowHeavyWork(): void
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);
    }

    private function requirePermission(string $code): void
    {
        abort_unless(auth()->user()?->hasPermission($code), 403);
    }
}