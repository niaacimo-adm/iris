<?php

namespace App\Support;

/**
 * The same CIS Profile as CisProfileDocx, as print-ready HTML (legal paper).
 * Used for the PDF: with dompdf installed it becomes a real PDF download; without it,
 * the browser's "Print -> Save as PDF" gives the same result.
 */
class CisProfileHtml
{
    /** @param array<string,mixed> $d */
    public static function render(array $d, bool $autoPrint = false): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $u = function ($v, int $min = 10) use ($e) {
            $v = trim((string) $v);

            return '<span class="u" style="min-width:'.$min.'ex">'.($v === '' ? '&nbsp;' : $e($v)).'</span>';
        };
        $nl = fn ($v) => nl2br($e($v));
        $rows = fn (array $r, int $blank) => $r !== [] ? $r : array_fill(0, $blank, []);
        $cell = fn ($v, string $al = 'left') => '<td class="'.$al.'">'.($v === '' || $v === null ? '&nbsp;' : $e($v)).'</td>';
        $th = fn (string $t) => '<th>'.$e($t).'</th>';

        $type = $d['irrigation_type'];
        $mark = fn (string $k) => $type === $k ? '( / )' : '(&nbsp;&nbsp;&nbsp;)';

        $h = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>'.$e("CIS Profile - ".($d['system_name'] ?? '')).'</title><style>'
            .'@page{size:8.5in 13in;margin:0.75in 1.25in 1in 1.25in}'
            .'*{box-sizing:border-box}body{font-family:"Bookman Old Style","Book Antiqua",Georgia,"DejaVu Serif",serif;font-size:10pt;color:#000;margin:0;line-height:1.35}'
            .'h1{font-size:11pt;text-align:center;margin:0 0 14pt}h2{font-size:10pt;margin:14pt 0 5pt;page-break-after:avoid}'
            .'.u{display:inline-block;border-bottom:1px solid #000;padding:0 3px}.row{margin:2pt 0 2pt 0}.i1{margin-left:0.5in}.i2{margin-left:1in}'
            .'table{border-collapse:collapse;margin:4pt 0 8pt 0.5in;width:calc(100% - 0.5in);page-break-inside:auto}tr{page-break-inside:avoid}'
            .'th,td{border:1px solid #000;padding:2pt 4pt;font-size:9pt;vertical-align:middle}th{background:#e7e6e6;text-align:center}'
            .'td.right{text-align:right}td.center{text-align:center}.plain,.plain td{border:0}.sig{width:100%;margin:36pt 0 0 0}.sig td{border:0;text-align:center;font-size:10pt}'
            .'.block{margin:3pt 0 8pt 0.5in}.keep{page-break-after:avoid}'
            .'@media screen{body{max-width:6in;margin:0.5in auto}}'
            .'</style></head><body>';

        $h .= '<h1>COMMUNAL IRRIGATION SYSTEM\'S PROFILE</h1>';

        $h .= '<h2>I.&nbsp;&nbsp;GENERAL INFORMATION:</h2>';
        $h .= '<div class="row i1">1. Name of System: '.$u($d['system_name'], 30).'</div>';
        $h .= '<div class="row i1">2. Location (Barangays covered): '.$u($d['barangays'], 30).'</div>';
        $h .= '<div class="row i1" style="margin-left:0.75in">(Municipality/ies): '.$u($d['municipalities'], 30).'</div>';
        $h .= '<div class="row i1">3. Water Source: '.$u($d['water_source'], 25).'</div>';
        $h .= '<div class="row i1">4. Water Permit Number/Date: '.$u($d['permit'], 25).'</div>';
        $h .= '<div class="row i1">5. Watershed Area: '.$u($d['watershed'], 12).' Square Kms.</div>';
        $h .= '<div class="row i1">6. Service Area: '.$u($d['service_area'], 8).' has.</div>';
        $h .= '<div class="row i1">7. Irrigated Area:</div>';
        $h .= '<div class="row i2">Wet Season: '.$u($d['irrigated_wet'], 8).' has.</div>';
        $h .= '<div class="row i2">Dry Season: '.$u($d['irrigated_dry'], 8).' has.</div>';

        $h .= '<h2>II.&nbsp;&nbsp;PHYSICAL ASPECT:</h2>';
        $h .= '<div class="row i1 keep">1. Record of construction / rehabilitation works undertaken:</div><table><tr>'.$th('Works').$th('Fund Source').$th('Amount of POW (P)').$th('Implementation Schedule').'</tr>';
        foreach ($rows($d['works'], 4) as $w) {
            $h .= '<tr>'.$cell($w['label'] ?? '').$cell($w['fund'] ?? '').$cell($w['amount'] ?? '', 'right').$cell($w['schedule'] ?? '', 'center').'</tr>';
        }
        $h .= '</table>';
        $h .= '<div class="row i1">2. Irrigation Facilities:</div>';
        $h .= '<div class="row i1">Type of Irrigation &nbsp;'.$mark('gravity').' Gravity &nbsp;&nbsp;'.$mark('gravity_pump').' Gravity with Pump &nbsp;&nbsp;'.$mark('pump').' Pump</div>';
        $h .= '<div class="row i1">a. Diversion works: '.$u($d['diversion_units'], 6).' unit/s &nbsp; Pump: '.$u($d['pump_units'], 5).' units (STW/Surface)</div>';
        $h .= '<div class="row i1">&nbsp;&nbsp;&nbsp;&nbsp;Type of diversion: '.$u($d['diversion_type'], 12).' &nbsp; Pump type: '.$u($d['pump_type'], 10).'</div>';
        $h .= '<div class="row i1 keep">b. Canals and Structures:</div><table><tr>'.$th('Canal').$th('Length (Kms)').$th('Canal Structures (units)').$th('MTO (units)').$th('MFD (units)').$th('Area Served (has.)').'</tr>';
        foreach ($rows($d['canals'], 4) as $c) {
            $h .= '<tr>'.$cell($c['name'] ?? '').$cell($c['length'] ?? '', 'right').$cell($c['structures'] ?? '', 'right').$cell($c['mto'] ?? '', 'right').$cell($c['mfd'] ?? '', 'right').$cell($c['area'] ?? '', 'right').'</tr>';
        }
        $h .= '</table>';
        $h .= '<div class="row i1">c. Drainage Facilities: '.$u($d['drainage'], 8).' kms.</div>';
        $h .= '<div class="row i1">d. Access Road: '.$u($d['access'], 8).' kms.</div>';

        $h .= '<h2>III.&nbsp;&nbsp;INSTITUTIONAL ASPECT:</h2>';
        $h .= '<div class="row i1">1. Name of IA/Coop: '.$u($d['ia_name'], 30).'</div>';
        $h .= '<div class="row i1">2. Address: '.$u($d['ia_address'], 30).'</div>';
        $h .= '<div class="row i1">3. Date Organized: '.$u($d['date_organized'], 16).'</div>';
        $h .= '<div class="row i1">4. Membership: Potential '.$u($d['potential'], 6).' &nbsp; Firmed-up '.$u($d['firmed_up'], 6).'</div>';
        $h .= '<div class="row i1">5. SEC/CDA Registration Number/Date: '.$u($d['sec'], 22).'</div>';
        $h .= '<div class="row i1 keep">6. MOA Signed:</div><table><tr>'.$th('Date').$th('Amount of POW').$th('Fund Source').'</tr>';
        foreach ($rows($d['moa'], 3) as $m) {
            $h .= '<tr>'.$cell($m['date'] ?? '', 'center').$cell($m['amount'] ?? '', 'right').$cell($m['fund'] ?? '').'</tr>';
        }
        $h .= '</table><div class="row i1 keep">7. Turn-Over:</div><table><tr>'.$th('Works').$th('Date').$th('Chargeable Cost (P)').$th('Equity (P)').$th('Number of Years to Pay').'</tr>';
        foreach ($rows($d['turnover'], 3) as $t) {
            $h .= '<tr>'.$cell($t['label'] ?? '').$cell($t['date'] ?? '', 'center').$cell($t['cost'] ?? '', 'right').$cell($t['equity'] ?? '', 'right').$cell($t['years'] ?? '', 'center').'</tr>';
        }
        $h .= '</table><div class="row i1 keep">8. Training Conducted:</div><table><tr>'.$th('Title').$th('No. of Participants').$th('Inclusive Date').'</tr>';
        foreach ($rows($d['trainings'], 3) as $t) {
            $h .= '<tr>'.$cell($t['title'] ?? '').$cell($t['participants'] ?? '', 'center').$cell($t['dates'] ?? '', 'center').'</tr>';
        }
        $h .= '</table><div class="row i1">9. Number of BODs: '.$u($d['bods'], 5).'</div>';
        $h .= '<div class="row i1">Regular Meeting:</div>';
        $h .= '<div class="row i2">General Assembly: '.$u($d['meet_ga'], 20).'</div>';
        $h .= '<div class="row i2">Board of Directors: '.$u($d['meet_board'], 20).'</div>';
        $h .= '<div class="row i2">Sectoral: '.$u($d['meet_sectoral'], 20).'</div>';

        $h .= '<h2>IV.&nbsp;&nbsp;FINANCIAL ASPECT:</h2><div class="row i1 keep">1. IA Loan:</div><table><tr>'.$th('Works').$th('Chargeable Cost (P)').$th('Equity (P)').$th('Annual Amortization').$th('Number of years to Pay / Inclusive').'</tr>';
        foreach ($rows($d['loans'], 3) as $l) {
            $h .= '<tr>'.$cell($l['label'] ?? '').$cell($l['cost'] ?? '', 'right').$cell($l['equity'] ?? '', 'right').$cell($l['annual'] ?? '', 'right').$cell($l['years'] ?? '', 'center').'</tr>';
        }
        $h .= '</table><div class="row i1 keep">2. Collection Status (as of '.($d['coll_as_of'] !== '' ? $e($d['coll_as_of']) : '____________').'):</div><table><tr><th></th>'.$th('Collectible (P)').$th('Actual Collection').'</tr>'
            .'<tr><td>a. Current</td>'.$cell($d['coll_current_c'], 'right').$cell($d['coll_current_a'], 'right').'</tr>'
            .'<tr><td><b>b. Back Accounts:</b></td><td>&nbsp;</td><td>&nbsp;</td></tr>'
            .'<tr><td>&nbsp;&nbsp;&nbsp;&nbsp;Principal</td>'.$cell($d['coll_principal_c'], 'right').$cell($d['coll_principal_a'], 'right').'</tr>'
            .'<tr><td>&nbsp;&nbsp;&nbsp;&nbsp;Surcharge</td>'.$cell($d['coll_surcharge_c'], 'right').$cell($d['coll_surcharge_a'], 'right').'</tr>'
            .'<tr><td><b>&nbsp;&nbsp;&nbsp;&nbsp;TOTAL</b></td><td class="right"><b>'.$e($d['coll_total_c']).'</b></td><td class="right"><b>'.$e($d['coll_total_a']).'</b></td></tr></table>';

        $h .= '<h2>V.&nbsp;&nbsp;OPERATION AND MAINTENANCE:</h2>';
        $h .= '<div class="row i1">1. Cropping Season:</div><div class="row i2">Wet Season: '.$u($d['wet_months'], 20).' (months)</div><div class="row i2">Dry Season: '.$u($d['dry_months'], 20).' (months)</div>';
        $h .= '<div class="row i1">2. Water Distribution Scheme:</div><div class="row i2">Wet Season: '.$u($d['dist_wet'], 20).'</div><div class="row i2">Dry Season: '.$u($d['dist_dry'], 20).'</div>';
        $h .= '<div class="row i1">3. System Maintenance (please specify):</div><div class="row i2">Daily Maintenance: '.$u($d['maint_daily'], 20).'</div><div class="row i2">Monthly Maintenance: '.$u($d['maint_monthly'], 20).'</div><div class="row i2">Seasonal Maintenance: '.$u($d['maint_seasonal'], 20).'</div>';
        $h .= '<div class="row i1 keep" style="margin-top:8pt"><b>Cropping Calendar</b></div><table><tr><th></th>'.$th('Crop Planted').$th('Ave. Area Planted (has.)').$th('Ave. Production / ha.').'</tr>';
        foreach ($rows($d['cropping'], 3) as $c) {
            $h .= '<tr>'.$cell($c['label'] ?? '').$cell($c['crop'] ?? '').$cell($c['area'] ?? '', 'center').$cell($c['production'] ?? '', 'center').'</tr>';
        }
        $h .= '</table>';
        foreach ([['4. Existing O &amp; M Policies (explain briefly):', 'policies'], ['5. Strategies used in resolving O &amp; M conflicts:', 'conflicts'], ['6. O &amp; M Problems:', 'problems']] as [$label, $key]) {
            $h .= '<div class="row i1 keep">'.$label.'</div><div class="block"><span class="u" style="display:block">'.(trim((string) $d[$key]) === '' ? '&nbsp;' : $nl($d[$key])).'</span></div>';
        }

        $sig = array_values(array_filter($d['signatories'], fn ($s) => trim(($s['name'] ?? '').($s['position'] ?? '')) !== ''));
        if ($sig) {
            $h .= '<table class="sig plain"><tr>';
            foreach ($sig as $s) {
                $h .= '<td><b>'.$e(mb_strtoupper($s['name'] ?? '')).'</b><br>'.$e($s['position'] ?? '').'</td>';
            }
            $h .= '</tr></table>';
        }

        if ($autoPrint) {
            $h .= '<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},300)})</script>';
        }

        return $h.'</body></html>';
    }
}
