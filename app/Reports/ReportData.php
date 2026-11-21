<?php

namespace App\Reports;

use App\Models\IaLipaEntry;
use App\Models\IaProfile;
use App\Models\Office;
use App\Models\User;
use App\Support\IaAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the database and arranges it the way the two report builders expect.
 * The office scope on the models already limits everything to what the signed-in user may see.
 */
final class ReportData
{
    /**
     * @return array{offices: list<array>}  empty 'offices' when nothing matches
     */
    public static function iaProfiles(User $me, ?int $officeId = null, ?string $status = null): array
    {
        $allowed = IaAccess::allowedOffices($me)->pluck('id')->all();
        $wanted = $officeId && in_array($officeId, $allowed, true) ? $officeId : null;

        // The IMO that covers each province. An IA that is filed under the Regional Office (or any office that is not
        // an IMO) is reported under the IMO of its province, so the sheet header always names a real IMO.
        $imos = Office::query()->where('office_type', 'imo')->get()->keyBy('id');
        $coverage = DB::table('office_provinces')->get()->groupBy('province_id')
            ->map(fn (Collection $rows) => (int) $rows->first()->office_id);

        $reportOffice = function (IaProfile $p) use ($imos, $coverage): ?int {
            if ($p->office?->office_type === 'imo') {
                return (int) $p->office_id;
            }

            $covering = $coverage[$p->province_id] ?? null;

            return $covering && $imos->has($covering) ? $covering : (int) $p->office_id;
        };

        $profiles = IaProfile::query()
            ->with(['office:id,code,name,office_type', 'province:id,name', 'district:id,code,name'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->get()
            ->groupBy($reportOffice)
            ->when($wanted, fn (Collection $groups) => $groups->only([$wanted]));

        $offices = [];

        foreach ($profiles->sortBy(fn (Collection $g, $id) => ($imos[$id] ?? $g->first()->office)?->name) as $id => $group) {
            $office = $imos[$id] ?? $group->first()->office;

            // An IA with an NIS name goes to an NIS sheet. An IA whose only system is a SPIP goes to a SPIP sheet.
            // Everything else is a CIS IA, one sheet per province.
            [$nisProfiles, $others] = $group->partition(fn (IaProfile $p) => filled($p->nis));
            [$spipProfiles, $cisProfiles] = $others->partition(fn (IaProfile $p) => blank($p->cis_name) && filled($p->spip_name));

            $offices[] = [
                'name'      => self::imoLabel($office?->name),
                'provinces' => self::provinceSheets($cisProfiles),
                'spip'      => self::provinceSheets($spipProfiles, true),
                'nis'       => $nisProfiles->groupBy(fn (IaProfile $p) => trim((string) $p->nis))
                    ->sortKeys()
                    ->map(fn (Collection $rows, string $name) => ['name' => $name, 'districts' => self::districts($rows)])
                    ->values()->all(),
            ];
        }

        return ['offices' => $offices];
    }

    /**
     * @return array{ia: array{name: string, location: string}, sectors: array<string, list<array>>}
     */
    public static function lipa(IaProfile $profile, int $year, string $season, ?string $sector = null): array
    {
        $profile->loadMissing('province:id,name');

        $entries = IaLipaEntry::query()
            ->where('ia_profile_id', $profile->id)
            ->where('crop_year', $year)
            ->where('season', $season)
            ->when($sector, fn ($q) => $q->where('sector', $sector))
            ->orderBy('no')->orderBy('id')
            ->get();

        $sectors = [];

        foreach ($entries->groupBy('sector') as $label => $rows) {
            $sectors[(string) $label] = $rows->map(fn (IaLipaEntry $e) => [
                'no'             => $e->no,
                'lot_no'         => $e->lot_no,
                'first_name'     => $e->landowner_first_name,
                'mi'             => $e->landowner_mi,
                'last_name'      => $e->landowner_last_name,
                'service_area'   => $e->service_area_ha,
                'irrigated_area' => $e->irrigated_planted_area_ha,
                'variety_inbred' => $e->variety_inbred,
                'variety_hybrid' => $e->variety_hybrid,
                'date_sown'      => $e->date_sown,
                'date_planted'   => $e->date_planted,
                'expected_harvest' => $e->expected_harvest_date,
                'rsbsa'          => $e->rsbsa_reg_no,
                'crop_insurance' => $e->crop_insurance,
                'remarks'        => $e->remarks,
            ])->values()->all();
        }

        // "Sector 2" before "Sector 10"
        uksort($sectors, fn ($a, $b) => strnatcasecmp($a, $b));

        return [
            'ia'      => ['name' => $profile->ia_name, 'location' => self::location($profile)],
            'sectors' => $sectors,
        ];
    }

    /* ------------------------------------------------------------------ */

    /** One entry per province (alphabetical), each with its districts. For SPIP sheets the SPIP name takes the CIS column. */
    private static function provinceSheets(Collection $profiles, bool $spip = false): array
    {
        return $profiles->groupBy(fn (IaProfile $p) => $p->province?->name ?? 'NO PROVINCE')
            ->sortKeys()
            ->map(fn (Collection $rows, string $name) => ['name' => mb_strtoupper($name), 'districts' => self::districts($rows, $spip)])
            ->values()->all();
    }

    /** Districts in order (I, II, III...), each with its IAs sorted by CIS name then IA name. */
    private static function districts(Collection $profiles, bool $spip = false): array
    {
        return $profiles
            ->groupBy(fn (IaProfile $p) => $p->district?->code ?? '~')
            ->sortKeys()
            ->map(fn (Collection $rows) => [
                'label' => self::districtLabel($rows->first()),
                'rows'  => $rows
                    ->sort(fn (IaProfile $a, IaProfile $b) => self::sortKey($a) <=> self::sortKey($b))
                    ->map(fn (IaProfile $p) => self::row($p, $spip))
                    ->values()->all(),
            ])
            ->values()->all();
    }

    private static function sortKey(IaProfile $p): string
    {
        // IAs without a CIS name go last; the rest in alphabetical order of CIS, then IA
        return (filled($p->cis_name ?: $p->spip_name) ? '0' : '1').'|'.mb_strtolower(trim((string) ($p->cis_name ?: $p->spip_name))).'|'.mb_strtolower($p->ia_name);
    }

    private static function row(IaProfile $p, bool $spip = false): array
    {
        return [
            'cis_name'      => $spip ? $p->spip_name : $p->cis_name,
            'ia_name'       => $p->ia_name,
            'address'       => $p->mailing_address,
            'president'     => $p->president_name,
            'contact'       => $p->contact_number,
            'date_organized' => $p->date_organized,
            'sec_date'      => $p->sec_registration_date,
            'sec_no'        => $p->sec_registration_number,
            'tin'           => $p->ia_tin,
            'service_area'  => $p->service_area_ha,
            'fusa'          => $p->fusa_ha,
            'farmers'       => $p->farmer_beneficiaries,
            'members'       => $p->actual_ia_members,
            'tsags'         => $p->tsags_count,
            'status_label'  => IaProfile::STATUSES[$p->status] ?? $p->status,
            'canal_km'      => $p->canal_length_km,
            'contract'      => $p->existing_contract,
            'contract_date' => $p->contract_effectivity_date,
            'male'          => $p->male_members,
            'female'        => $p->female_members,
        ];
    }

    /** "ALB-1" -> "I", "CAS-4" -> "IV". Falls back to the district name, or "—" when there is none. */
    private static function districtLabel(IaProfile $p): string
    {
        if (! $p->district) {
            return '—';
        }

        if (preg_match('/(\d+)\s*$/', (string) $p->district->code, $m)) {
            return self::roman((int) $m[1]);
        }

        return $p->district->name;
    }

    private static function roman(int $n): string
    {
        $map = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
        $out = '';

        foreach ($map as $roman => $value) {
            while ($n >= $value) {
                $out .= $roman;
                $n -= $value;
            }
        }

        return $out;
    }

    /** "Albay-Catanduanes Irrigation Management Office" -> "ALBAY/CATANDUANES" (the form used on the template). */
    private static function imoLabel(?string $name): string
    {
        $name = trim((string) $name);
        $name = trim(preg_replace('/\s*(Irrigation Management Office|IMO)\s*$/i', '', $name) ?? $name);

        return mb_strtoupper(str_replace('-', '/', $name !== '' ? $name : 'IMO'));
    }

    /** "Balading, Malinao" + province Albay -> "Balading, Malinao, Albay" (province not repeated if already there). */
    private static function location(IaProfile $p): string
    {
        $address = trim((string) $p->mailing_address);
        $province = $p->province?->name;

        if ($province && ! str_contains(mb_strtolower($address), mb_strtolower($province))) {
            $address = trim($address.($address !== '' ? ', ' : '').$province);
        }

        return $address;
    }
}
