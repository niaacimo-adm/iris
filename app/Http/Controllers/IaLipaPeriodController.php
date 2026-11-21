<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\IaLipaEntry;
use App\Models\IaLipaPeriod;
use App\Models\IaProfile;
use App\Support\IaAccess;
use App\Support\IaProfileAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Yearly routine for LIPA:
 *   carry over -> copy last year's lots into the new crop year, so nobody types them again
 *   archive    -> make a finished period read-only (nothing is deleted, reports still include it)
 *   reopen     -> Super Admin / Regional Staff only
 */
class IaLipaPeriodController extends Controller
{
    public function carryOver(Request $request, IaProfile $iaProfile): JsonResponse
    {
        $this->guard($iaProfile);

        $data = $request->validate([
            'from_year' => ['required', 'integer', 'between:2000,'.((int) now()->year + 1)],
            'from_season' => ['required', Rule::in(array_keys(IaLipaEntry::SEASONS))],
            'to_year' => ['required', 'integer', 'between:2000,'.((int) now()->year + 1)],
            'to_season' => ['required', Rule::in(array_keys(IaLipaEntry::SEASONS))],
            'copy_details' => ['sometimes', 'boolean'],
            'archive_source' => ['sometimes', 'boolean'],
        ]);

        $from = ['crop_year' => (int) $data['from_year'], 'season' => $data['from_season']];
        $to = ['crop_year' => (int) $data['to_year'], 'season' => $data['to_season']];
        $fromLabel = 'CY '.$from['crop_year'].' '.IaLipaEntry::SEASONS[$from['season']];
        $toLabel = 'CY '.$to['crop_year'].' '.IaLipaEntry::SEASONS[$to['season']];

        if ($from === $to) {
            throw ValidationException::withMessages(['to_year' => __('Choose a different crop year or season to carry over to.')]);
        }

        $copied = DB::transaction(function () use ($request, $iaProfile, $data, $from, $to, $fromLabel, $toLabel) {
            // Lock the profile row so two people cannot carry over at the same moment.
            IaProfile::query()->whereKey($iaProfile->id)->lockForUpdate()->first();

            $source = $iaProfile->lipaEntries()->where($from)->orderBy('id')->get();

            if ($source->isEmpty()) {
                throw ValidationException::withMessages(['from_year' => __(':p has no LIPA records to copy.', ['p' => $fromLabel])]);
            }

            if ($iaProfile->lipaEntries()->where($to)->exists() || IaLipaPeriod::isClosed($iaProfile->id, $to['crop_year'], $to['season'])) {
                throw ValidationException::withMessages(['to_year' => __(':p already has records. Carry-over only fills an empty period, so nothing is overwritten.', ['p' => $toLabel])]);
            }

            $keepDetails = (bool) ($data['copy_details'] ?? false);
            $now = now();
            $rows = $source->map(fn (IaLipaEntry $e) => [
                'ia_profile_id' => $iaProfile->id,
                'crop_year' => $to['crop_year'],
                'season' => $to['season'],
                'sector' => $e->sector,
                'no' => $e->no,
                'lot_no' => $e->lot_no,
                'landowner_first_name' => $e->landowner_first_name,
                'landowner_mi' => $e->landowner_mi,
                'landowner_last_name' => $e->landowner_last_name,
                'rsbsa_reg_no' => $e->rsbsa_reg_no,
                'service_area_ha' => $e->service_area_ha,
                // What changes every season stays empty unless the user asked to copy it as a starting point.
                'irrigated_planted_area_ha' => $keepDetails ? $e->irrigated_planted_area_ha : 0,
                'variety_inbred' => $keepDetails ? $e->variety_inbred : null,
                'variety_hybrid' => $keepDetails ? $e->variety_hybrid : null,
                'date_sown' => $keepDetails ? $e->date_sown?->format('Y-m-d') : null,
                'date_planted' => $keepDetails ? $e->date_planted?->format('Y-m-d') : null,
                'expected_harvest_date' => $keepDetails ? $e->expected_harvest_date?->format('Y-m-d') : null,
                'crop_insurance' => $keepDetails ? $e->crop_insurance : null,
                'remarks' => $keepDetails ? $e->remarks : null,
                'source' => 'manual',
                'imported_from' => 'Carried over from '.$fromLabel,
                'created_by' => $request->user()->id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                IaLipaEntry::query()->insert($chunk);
            }

            if (! empty($data['archive_source'])) {
                IaLipaPeriod::query()->firstOrCreate([
                    'ia_profile_id' => $iaProfile->id, 'crop_year' => $from['crop_year'], 'season' => $from['season'],
                ], ['closed_by' => $request->user()->id]);
            }

            AuditLog::record('created', IaProfileAudit::ENTITY, $iaProfile->id,
                'Carried over '.count($rows)." LIPA records from {$fromLabel} to {$toLabel}"
                .($keepDetails ? ' (with planted area and crop details)' : '')
                .(! empty($data['archive_source']) ? "; {$fromLabel} archived" : ''));

            return count($rows);
        });

        return response()->json([
            'message' => __(':n LIPA records were carried over to :p. Update the planted area and crop details as the season goes.', ['n' => $copied, 'p' => $toLabel]),
        ]);
    }

    public function archive(Request $request, IaProfile $iaProfile): JsonResponse
    {
        $this->guard($iaProfile);
        [$year, $season] = $this->period($request);

        if (! $iaProfile->lipaEntries()->where(['crop_year' => $year, 'season' => $season])->exists()) {
            throw ValidationException::withMessages(['crop_year' => __('That period has no LIPA records.')]);
        }

        IaLipaPeriod::query()->firstOrCreate(
            ['ia_profile_id' => $iaProfile->id, 'crop_year' => $year, 'season' => $season],
            ['closed_by' => $request->user()->id]
        );

        AuditLog::record('updated', IaProfileAudit::ENTITY, $iaProfile->id, 'Archived LIPA '.$this->label($year, $season).' (now read-only)');

        return response()->json(['message' => __('LIPA :p is archived. It is kept and stays in the reports, but it can no longer be changed.', ['p' => $this->label($year, $season)])]);
    }

    public function reopen(Request $request, IaProfile $iaProfile): JsonResponse
    {
        $this->guard($iaProfile);
        abort_unless(IaAccess::canApproveDeletion($request->user()), 403, __('Only Super Admin or Regional Staff can reopen an archived LIPA period.'));
        [$year, $season] = $this->period($request);

        IaLipaPeriod::query()->where(['ia_profile_id' => $iaProfile->id, 'crop_year' => $year, 'season' => $season])->delete();

        AuditLog::record('updated', IaProfileAudit::ENTITY, $iaProfile->id, 'Reopened LIPA '.$this->label($year, $season).' for editing');

        return response()->json(['message' => __('LIPA :p is open for editing again.', ['p' => $this->label($year, $season)])]);
    }

    /* ------------------------------------------------------------------ */

    private function guard(IaProfile $profile): void
    {
        abort_unless(auth()->user()?->hasPermission('ia.edit') && ! $profile->trashed(), 403);
    }

    /** @return array{0:int,1:string} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'crop_year' => ['required', 'integer', 'between:2000,'.((int) now()->year + 1)],
            'season' => ['required', Rule::in(array_keys(IaLipaEntry::SEASONS))],
        ]);

        return [(int) $data['crop_year'], $data['season']];
    }

    private function label(int $year, string $season): string
    {
        return 'CY '.$year.' '.(IaLipaEntry::SEASONS[$season] ?? $season);
    }
}
