<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\IaCisProfile;
use App\Models\IaLipaEntry;
use App\Models\IaProfile;
use App\Support\CisProfileData;
use App\Support\CisProfileDocx;
use App\Support\CisProfileHtml;
use App\Support\IaProfileAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Communal Irrigation System's Profile" of an IA.
 *   edit / save  -> ia.edit (and the profile must not be archived)
 *   Word / PDF   -> ia.export
 * The office rule comes from the profile itself: a profile you cannot see, you cannot open here either.
 */
class IaCisProfileController extends Controller
{
    public function edit(IaProfile $iaProfile): View
    {
        $this->requirePermission('ia.edit');
        abort_if($iaProfile->trashed(), 403);

        return view('ia-profiles.cis-profile', [
            'profile' => $iaProfile->loadMissing(['province:id,name']),
            'cis' => IaCisProfile::query()->where('ia_profile_id', $iaProfile->id)->first() ?? new IaCisProfile(),
            'tables' => CisProfileData::TABLES,
            'lipaHint' => $this->lipaHint($iaProfile),
            'officersCount' => $iaProfile->officers()->count(),
        ]);
    }

    public function update(Request $request, IaProfile $iaProfile): RedirectResponse
    {
        $this->requirePermission('ia.edit');
        abort_if($iaProfile->trashed(), 403);

        $text = fn (int $max) => ['nullable', 'string', 'max:'.$max];
        $dec = fn (string $max) => ['nullable', 'numeric', 'min:0', 'max:'.$max];

        $data = $request->validate([
            'barangays' => $text(1000), 'municipalities' => $text(255), 'water_source' => $text(150),
            'permit_no' => $text(60), 'permit_date' => ['nullable', 'date'],
            'watershed_km2' => $dec('999999999'), 'irrigated_wet_ha' => $dec('99999999'), 'irrigated_dry_ha' => $dec('99999999'),
            'irrigation_type' => ['nullable', Rule::in(['gravity', 'gravity_pump', 'pump'])],
            'diversion_units' => $text(30), 'diversion_type' => $text(80), 'pump_units' => $text(30), 'pump_type' => $text(80),
            'drainage' => $text(40), 'access_road' => $text(40),
            'potential_members' => ['nullable', 'integer', 'min:0', 'max:4000000'], 'bods' => ['nullable', 'integer', 'min:0', 'max:999'],
            'meet_ga' => $text(150), 'meet_board' => $text(150), 'meet_sectoral' => $text(150),
            'coll_as_of' => ['nullable', 'date'],
            'coll_current_c' => $dec('99999999999999'), 'coll_current_a' => $dec('99999999999999'),
            'coll_principal_c' => $dec('99999999999999'), 'coll_principal_a' => $dec('99999999999999'),
            'coll_surcharge_c' => $dec('99999999999999'), 'coll_surcharge_a' => $dec('99999999999999'),
            'wet_months' => $text(80), 'dry_months' => $text(80), 'dist_wet' => $text(150), 'dist_dry' => $text(150),
            'maint_daily' => $text(255), 'maint_monthly' => $text(255), 'maint_seasonal' => $text(255),
            'policies' => $text(4000), 'conflicts' => $text(4000), 'problems' => $text(4000),
            // The repeating tables are cleaned by CisProfileData::cleanRows below.
            'works' => ['nullable', 'array', 'max:'.CisProfileData::MAX_ROWS], 'canals' => ['nullable', 'array', 'max:'.CisProfileData::MAX_ROWS],
            'moa' => ['nullable', 'array', 'max:'.CisProfileData::MAX_ROWS], 'turnover' => ['nullable', 'array', 'max:'.CisProfileData::MAX_ROWS],
            'trainings' => ['nullable', 'array', 'max:'.CisProfileData::MAX_ROWS], 'loans' => ['nullable', 'array', 'max:'.CisProfileData::MAX_ROWS],
            'cropping' => ['nullable', 'array', 'max:'.CisProfileData::MAX_ROWS], 'signatories' => ['nullable', 'array', 'max:3'],
        ]);

        foreach (array_keys(CisProfileData::TABLES) as $table) {
            $data[$table] = CisProfileData::cleanRows($data[$table] ?? [], $table);
        }

        $cis = IaCisProfile::query()->firstOrNew(['ia_profile_id' => $iaProfile->id]);
        $cis->fill($data);
        $cis->forceFill(['ia_profile_id' => $iaProfile->id, 'updated_by' => $request->user()->id])->save();

        AuditLog::tryRecord('updated', IaProfileAudit::ENTITY, $iaProfile->id, 'Updated the CIS Profile form');

        return redirect()->to(route('ia-profiles.show', $iaProfile).'#cis')->with('status', __('CIS Profile saved.'));
    }

    /** Word file (.docx), built without any extra package. */
    public function docx(IaProfile $iaProfile): StreamedResponse
    {
        $this->requirePermission('ia.export');
        $bytes = CisProfileDocx::build($this->data($iaProfile));
        AuditLog::tryRecord('export', IaProfileAudit::ENTITY, $iaProfile->id, 'Exported the CIS Profile (Word)');

        return response()->streamDownload(fn () => print($bytes), $this->fileName($iaProfile).'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    /** A real PDF when dompdf is installed (composer require dompdf/dompdf); otherwise the print page, "Save as PDF". */
    public function pdf(IaProfile $iaProfile): Response|RedirectResponse|StreamedResponse
    {
        $this->requirePermission('ia.export');

        if (! class_exists(\Dompdf\Dompdf::class)) {
            return redirect()->route('ia-profiles.cis-profile.print', $iaProfile);
        }

        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
        $dompdf->setPaper([0, 0, 612, 936]); // legal, 8.5 x 13 in
        $dompdf->loadHtml(CisProfileHtml::render($this->data($iaProfile)));
        $dompdf->render();
        $bytes = $dompdf->output();
        AuditLog::tryRecord('export', IaProfileAudit::ENTITY, $iaProfile->id, 'Exported the CIS Profile (PDF)');

        return response()->streamDownload(fn () => print($bytes), $this->fileName($iaProfile).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** The print-ready page; the browser's print dialog opens by itself. */
    public function print(IaProfile $iaProfile): Response
    {
        $this->requirePermission('ia.export');
        AuditLog::tryRecord('export', IaProfileAudit::ENTITY, $iaProfile->id, 'Exported the CIS Profile (print / PDF)');

        return response(CisProfileHtml::render($this->data($iaProfile), true))->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /* ------------------------------------------------------------------ */

    private function data(IaProfile $profile): array
    {
        $profile->loadMissing(['province:id,name']);
        $cis = IaCisProfile::query()->where('ia_profile_id', $profile->id)->first();

        $data = CisProfileData::compose($profile, $cis);

        // Number of BODs: use the officers recorded on the profile when the form has none.
        if ($data['bods'] === '' && ($n = $profile->officers()->count()) > 0) {
            $data['bods'] = (string) $n;
        }

        return $data;
    }

    private function fileName(IaProfile $profile): string
    {
        return 'CIS-Profile-'.Str::slug($profile->cis_name ?: $profile->ia_name);
    }

    /** The latest wet and dry planted area totals in LIPA, offered as a one-click fill for "Irrigated area". */
    private function lipaHint(IaProfile $profile): array
    {
        $hint = [];

        foreach (IaLipaEntry::SEASONS as $season => $label) {
            $row = $profile->lipaEntries()->where('season', $season)
                ->selectRaw('crop_year, SUM(irrigated_planted_area_ha) AS planted')
                ->groupBy('crop_year')->orderByDesc('crop_year')->first();

            if ($row) {
                $hint[$season] = ['label' => $label, 'year' => (int) $row->crop_year, 'ha' => CisProfileData::num($row->planted, 4)];
            }
        }

        return $hint;
    }

    private function requirePermission(string $code): void
    {
        abort_unless(auth()->user()?->hasPermission($code), 403);
    }
}
