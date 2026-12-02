<?php

namespace App\Support;

use App\Models\IaCisProfile;
use App\Models\IaProfile;

/**
 * Turns an IA profile + its CIS Profile form into the plain, ready-to-print array that
 * CisProfileDocx and CisProfileHtml draw. Also the one place that lists the repeating tables.
 */
class CisProfileData
{
    /** Repeating tables of the form: key => [column => label]. Values are free text (amounts can say "none" or "NO DATA"). */
    public const TABLES = [
        'works' => ['label' => 'Works', 'fund' => 'Fund source', 'amount' => 'Amount of POW (P)', 'schedule' => 'Implementation schedule'],
        'canals' => ['name' => 'Canal', 'length' => 'Length (kms)', 'structures' => 'Canal structures (units)', 'mto' => 'MTO (units)', 'mfd' => 'MFD (units)', 'area' => 'Area served (has.)'],
        'moa' => ['date' => 'Date', 'amount' => 'Amount of POW', 'fund' => 'Fund source'],
        'turnover' => ['label' => 'Works', 'date' => 'Date', 'cost' => 'Chargeable cost (P)', 'equity' => 'Equity (P)', 'years' => 'Years to pay'],
        'trainings' => ['title' => 'Title', 'participants' => 'No. of participants', 'dates' => 'Inclusive date'],
        'loans' => ['label' => 'Works', 'cost' => 'Chargeable cost (P)', 'equity' => 'Equity (P)', 'annual' => 'Annual amortization', 'years' => 'Years to pay / inclusive'],
        'cropping' => ['label' => 'Season', 'crop' => 'Crop planted', 'area' => 'Ave. area planted (has.)', 'production' => 'Ave. production / ha.'],
        'signatories' => ['name' => 'Name', 'position' => 'Position'],
    ];

    public const MAX_ROWS = 30;

    /** Clean the submitted rows: trim, cut to length, drop empty rows, renumber. */
    public static function cleanRows(mixed $rows, string $table): array
    {
        $columns = array_keys(self::TABLES[$table]);
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $clean = [];
            foreach ($columns as $c) {
                $clean[$c] = mb_substr(trim((string) ($row[$c] ?? '')), 0, 120);
            }

            if (implode('', $clean) !== '') {
                $out[] = $clean;
            }

            if (count($out) >= self::MAX_ROWS) {
                break;
            }
        }

        return $out;
    }

    /** @return array<string,mixed> */
    public static function compose(IaProfile $p, ?IaCisProfile $c): array
    {
        $c ??= new IaCisProfile();
        $date = fn ($v) => $v ? $v->format('F j, Y') : '';
        $join = fn (array $parts, string $glue = ' – ') => implode($glue, array_filter($parts, fn ($x) => $x !== null && $x !== ''));

        $sum = fn ($a, $b) => ($a === null && $b === null) ? '' : self::money((float) $a + (float) $b);

        return [
            'system_name' => $p->cis_name ?: $p->ia_name,
            'barangays' => (string) $c->barangays,
            'municipalities' => $c->municipalities ?: (string) $p->province?->name,
            'water_source' => (string) $c->water_source,
            'permit' => $join([$c->permit_no, $date($c->permit_date)]),
            'watershed' => self::num($c->watershed_km2, 3),
            'service_area' => self::num($p->service_area_ha),
            'irrigated_wet' => self::num($c->irrigated_wet_ha),
            'irrigated_dry' => self::num($c->irrigated_dry_ha),
            'works' => self::fmt($c->works, 'works'),
            'irrigation_type' => $c->irrigation_type,
            'diversion_units' => (string) $c->diversion_units,
            'diversion_type' => (string) $c->diversion_type,
            'pump_units' => (string) $c->pump_units,
            'pump_type' => (string) $c->pump_type,
            'canals' => self::fmt($c->canals, 'canals'),
            'drainage' => (string) $c->drainage,
            'access' => (string) $c->access_road,
            'ia_name' => (string) $p->ia_name,
            'ia_address' => (string) $p->mailing_address,
            'date_organized' => $date($p->date_organized),
            'potential' => $c->potential_members !== null ? number_format((int) $c->potential_members) : '',
            'firmed_up' => $p->actual_ia_members !== null ? number_format((int) $p->actual_ia_members) : '',
            'sec' => $join([$p->sec_registration_number, $date($p->sec_registration_date)]),
            'moa' => self::fmt($c->moa, 'moa'),
            'turnover' => self::fmt($c->turnover, 'turnover'),
            'trainings' => self::fmt($c->trainings, 'trainings'),
            'bods' => $c->bods !== null ? (string) $c->bods : '',
            'meet_ga' => (string) $c->meet_ga,
            'meet_board' => (string) $c->meet_board,
            'meet_sectoral' => (string) $c->meet_sectoral,
            'loans' => self::fmt($c->loans, 'loans'),
            'coll_as_of' => $date($c->coll_as_of),
            'coll_current_c' => self::money($c->coll_current_c),
            'coll_current_a' => self::money($c->coll_current_a),
            'coll_principal_c' => self::money($c->coll_principal_c),
            'coll_principal_a' => self::money($c->coll_principal_a),
            'coll_surcharge_c' => self::money($c->coll_surcharge_c),
            'coll_surcharge_a' => self::money($c->coll_surcharge_a),
            // Total of the back accounts (principal + surcharge), like the form.
            'coll_total_c' => $sum($c->coll_principal_c, $c->coll_surcharge_c),
            'coll_total_a' => $sum($c->coll_principal_a, $c->coll_surcharge_a),
            'wet_months' => (string) $c->wet_months,
            'dry_months' => (string) $c->dry_months,
            'dist_wet' => (string) $c->dist_wet,
            'dist_dry' => (string) $c->dist_dry,
            'maint_daily' => (string) $c->maint_daily,
            'maint_monthly' => (string) $c->maint_monthly,
            'maint_seasonal' => (string) $c->maint_seasonal,
            'cropping' => self::fmt($c->cropping, 'cropping'),
            'policies' => (string) $c->policies,
            'conflicts' => (string) $c->conflicts,
            'problems' => (string) $c->problems,
            'signatories' => self::fmt($c->signatories, 'signatories'),
        ];
    }

    /** Which parts of the form already have something in them (for the checklist on the profile page). */
    public static function sections(?IaCisProfile $c): array
    {
        if (! $c || ! $c->exists) {
            return array_fill_keys(['General', 'Physical', 'Institutional', 'Financial', 'Operation & maintenance'], false);
        }

        $any = fn (array $keys) => collect($keys)->contains(fn ($k) => filled($c->{$k}));

        return [
            'General' => $any(['water_source', 'permit_no', 'barangays', 'irrigated_wet_ha', 'irrigated_dry_ha']),
            'Physical' => $any(['works', 'canals', 'irrigation_type', 'diversion_units', 'drainage', 'access_road']),
            'Institutional' => $any(['moa', 'turnover', 'trainings', 'bods', 'potential_members', 'meet_ga']),
            'Financial' => $any(['loans', 'coll_principal_c', 'coll_surcharge_c', 'coll_current_c']),
            'Operation & maintenance' => $any(['wet_months', 'dist_wet', 'maint_daily', 'cropping', 'policies', 'conflicts', 'problems']),
        ];
    }

    /** Items of the form that count towards "how complete is it", per section. */
    public const PROGRESS = [
        'General' => ['barangays', 'municipalities', 'water_source', 'permit_no', 'permit_date', 'watershed_km2', 'irrigated_wet_ha', 'irrigated_dry_ha'],
        'Physical' => ['works', 'irrigation_type', 'diversion_units', 'canals', 'drainage', 'access_road'],
        'Institutional' => ['potential_members', 'bods', 'moa', 'turnover', 'trainings', 'meet_ga', 'meet_board', 'meet_sectoral'],
        'Financial' => ['loans', 'coll_as_of', 'coll_current_c', 'coll_principal_c', 'coll_surcharge_c'],
        'Operation & maintenance' => ['wet_months', 'dry_months', 'dist_wet', 'dist_dry', 'maint_daily', 'maint_monthly', 'maint_seasonal', 'cropping', 'policies', 'conflicts', 'problems'],
    ];

    /**
     * Per section: how many of its items are filled. A section is complete when all are.
     *
     * @return array{sections: array<string,array{filled:int,total:int}>, complete:int, percent:int}
     */
    public static function progress(?IaCisProfile $c): array
    {
        $sections = [];
        $filled = 0;
        $total = 0;
        $complete = 0;

        foreach (self::PROGRESS as $label => $fields) {
            $n = $c && $c->exists ? collect($fields)->filter(fn ($f) => filled($c->{$f}))->count() : 0;
            $sections[$label] = ['filled' => $n, 'total' => count($fields)];
            $filled += $n;
            $total += count($fields);
            $complete += $n === count($fields) ? 1 : 0;
        }

        return ['sections' => $sections, 'complete' => $complete, 'percent' => $total ? (int) round($filled / $total * 100) : 0];
    }

    /** 12345.6 -> "12,345.60". Anything that is not a number is returned as typed. */
    public static function money(mixed $v): string
    {
        return self::numeric($v, 2);
    }

    /** 825.0000 -> "825", 89.5500 -> "89.55" */
    public static function num(mixed $v, int $max = 4): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        $s = number_format((float) $v, $max);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function numeric(mixed $v, int $dec): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        $plain = str_replace(',', '', trim((string) $v));

        return is_numeric($plain) ? number_format((float) $plain, $dec) : trim((string) $v);
    }

    /** Money-looking columns of the repeating tables are shown with thousands separators when they are plain numbers. */
    private static function fmt(?array $rows, string $table): array
    {
        $money = ['amount', 'cost', 'equity', 'annual'];

        return array_map(function (array $row) use ($money) {
            foreach ($row as $k => $v) {
                if (in_array($k, $money, true)) {
                    $row[$k] = self::numeric($v, 2);
                }
            }

            return $row;
        }, array_values($rows ?? []));
    }
}
