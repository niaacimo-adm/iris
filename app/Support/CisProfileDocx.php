<?php

namespace App\Support;

use ZipArchive;

/**
 * Builds the "Communal Irrigation System's Profile" as a Word (.docx) file, with no extra package:
 * a .docx is a zip of XML, written here directly. Input is the plain array from CisProfileData::compose().
 * Legal paper (8.5 x 13 in), Bookman Old Style 10 pt, like the NIA template.
 */
class CisProfileDocx
{
    private const FONT = 'Bookman Old Style';
    private const TEXT_WIDTH = 8640; // twips (6 in)

    /** @param array<string,mixed> $d */
    public static function build(array $d): string
    {
        $body = self::document($d);

        $path = tempnam(sys_get_temp_dir(), 'cisp');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'</Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/">'
            .'<dc:title>'.self::esc("Communal Irrigation System's Profile - ".($d['system_name'] ?? '')).'</dc:title></cp:coreProperties>');
        $zip->addFromString('word/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr>'
            .'<w:rFonts w:ascii="'.self::FONT.'" w:hAnsi="'.self::FONT.'" w:cs="'.self::FONT.'"/><w:sz w:val="20"/><w:szCs w:val="20"/><w:lang w:val="en-PH"/>'
            .'</w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style></w:styles>');
        $zip->addFromString('word/document.xml', $body);
        $zip->close();

        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /* ------------------------------------------------------------------ content */

    private static function document(array $d): string
    {
        $x = '';

        $x .= self::p(self::r("COMMUNAL IRRIGATION SYSTEM'S PROFILE", ['b' => true, 'sz' => 22]), ['align' => 'center', 'after' => 240]);

        // I. GENERAL INFORMATION
        $x .= self::heading('I.', 'GENERAL INFORMATION:');
        $x .= self::item('1.', 'Name of System:', self::u($d['system_name']));
        $x .= self::item('2.', 'Location (Barangays covered):', self::u($d['barangays']));
        $x .= self::item('', '(Municipality/ies):', self::u($d['municipalities']));
        $x .= self::item('3.', 'Water Source:', self::u($d['water_source']));
        $x .= self::item('4.', 'Water Permit Number/Date:', self::u($d['permit']));
        $x .= self::item('5.', 'Watershed Area:', self::u($d['watershed'], 12).self::r(' Square Kms.'));
        $x .= self::item('6.', 'Service Area:', self::u($d['service_area'], 8).self::r(' has.'));
        $x .= self::item('7.', 'Irrigated Area:', '');
        $x .= self::item('', 'Wet Season:', self::u($d['irrigated_wet'], 8).self::r(' has.'), 1);
        $x .= self::item('', 'Dry Season:', self::u($d['irrigated_dry'], 8).self::r(' has.'), 1);

        // II. PHYSICAL ASPECT
        $x .= self::heading('II.', 'PHYSICAL ASPECT:', 200);
        $x .= self::item('1.', 'Record of construction / rehabilitation works undertaken:', '');
        $rows = [[self::th('Works'), self::th('Fund Source'), self::th('Amount of POW (P)'), self::th('Implementation Schedule')]];
        foreach (self::rowsOrBlank($d['works'], 4) as $w) {
            $rows[] = [self::td($w['label'] ?? ''), self::td($w['fund'] ?? ''), self::td($w['amount'] ?? '', 'right'), self::td($w['schedule'] ?? '', 'center')];
        }
        $x .= self::table($rows, [2200, 1800, 1900, 2020], 360);

        $x .= self::item('2.', 'Irrigation Facilities:', '', 0, 160);
        $type = $d['irrigation_type'];
        $mark = fn (string $k) => $type === $k ? '( / )' : '(   )';
        $x .= self::p(self::r('Type of Irrigation   '.$mark('gravity').' Gravity     '.$mark('gravity_pump').' Gravity with Pump     '.$mark('pump').' Pump'), ['left' => 1080, 'after' => 100]);
        $x .= self::p(self::r('a.  Diversion works:  ').self::u($d['diversion_units'], 8).self::r(' unit/s   Pump: ').self::u($d['pump_units'], 6).self::r(' units (STW/Surface)'), ['left' => 1080, 'after' => 20]);
        $x .= self::p(self::r('Type of diversion: ').self::u($d['diversion_type'], 14).self::r('   Pump type: ').self::u($d['pump_type'], 10), ['left' => 1080, 'after' => 100]);
        $x .= self::p(self::r('b.  Canals and Structures:'), ['left' => 1080, 'after' => 60, 'keepNext' => true]);
        $rows = [[self::th('Canal'), self::th('Length (Kms)'), self::th('Canal Structures (units)'), self::th('MTO (units)'), self::th('MFD (units)'), self::th('Area Served (has.)')]];
        foreach (self::rowsOrBlank($d['canals'], 4) as $c) {
            $rows[] = [self::td($c['name'] ?? ''), self::td($c['length'] ?? '', 'right'), self::td($c['structures'] ?? '', 'right'), self::td($c['mto'] ?? '', 'right'), self::td($c['mfd'] ?? '', 'right'), self::td($c['area'] ?? '', 'right')];
        }
        $x .= self::table($rows, [1500, 1100, 1400, 1100, 1100, 1720], 340);
        $x .= self::p(self::r('c.  Drainage Facilities:  ').self::u($d['drainage'], 8).self::r(' kms.'), ['left' => 1080, 'before' => 100, 'after' => 20]);
        $x .= self::p(self::r('d.  Access Road:  ').self::u($d['access'], 8).self::r(' kms.'), ['left' => 1080, 'after' => 100]);

        // III. INSTITUTIONAL ASPECT
        $x .= self::heading('III.', 'INSTITUTIONAL ASPECT:', 200);
        $x .= self::item('1.', 'Name of IA/Coop:', self::u($d['ia_name']));
        $x .= self::item('2.', 'Address:', self::u($d['ia_address']));
        $x .= self::item('3.', 'Date Organized:', self::u($d['date_organized']));
        $x .= self::item('4.', 'Membership:', self::r('Potential ').self::u($d['potential'], 6).self::r('     Firmed-up ').self::u($d['firmed_up'], 6));
        $x .= self::item('5.', 'SEC/CDA Registration Number/Date:', self::u($d['sec']));
        $x .= self::item('6.', 'MOA Signed:', '', 0, 80);
        $rows = [[self::th('Date'), self::th('Amount of POW'), self::th('Fund Source')]];
        foreach (self::rowsOrBlank($d['moa'], 3) as $m) {
            $rows[] = [self::td($m['date'] ?? '', 'center'), self::td($m['amount'] ?? '', 'right'), self::td($m['fund'] ?? '')];
        }
        $x .= self::table($rows, [2300, 3000, 2500], 340, 720);

        $x .= self::item('7.', 'Turn-Over:', '', 0, 200, true);
        $rows = [[self::th('Works'), self::th('Date'), self::th('Chargeable Cost (P)'), self::th('Equity (P)'), self::th('Number of Years to Pay')]];
        foreach (self::rowsOrBlank($d['turnover'], 3) as $t) {
            $rows[] = [self::td($t['label'] ?? ''), self::td($t['date'] ?? '', 'center'), self::td($t['cost'] ?? '', 'right'), self::td($t['equity'] ?? '', 'right'), self::td($t['years'] ?? '', 'center')];
        }
        $x .= self::table($rows, [1900, 1200, 1800, 1500, 1520], 340);

        $x .= self::item('8.', 'Training Conducted:', '', 0, 200, true);
        $rows = [[self::th('Title'), self::th('No. of Participants'), self::th('Inclusive Date')]];
        foreach (self::rowsOrBlank($d['trainings'], 3) as $t) {
            $rows[] = [self::td($t['title'] ?? ''), self::td($t['participants'] ?? '', 'center'), self::td($t['dates'] ?? '', 'center')];
        }
        $x .= self::table($rows, [3400, 2000, 2400], 340, 720);

        $x .= self::item('9.', 'Number of BODs:', self::u($d['bods'], 6), 0, 200);
        $x .= self::p(self::r('Regular Meeting:'), ['left' => 1080, 'before' => 60]);
        $x .= self::p(self::r('General Assembly:  ').self::u($d['meet_ga'], 20), ['left' => 1620, 'after' => 20]);
        $x .= self::p(self::r('Board of Directors:  ').self::u($d['meet_board'], 20), ['left' => 1620, 'after' => 20]);
        $x .= self::p(self::r('Sectoral:  ').self::u($d['meet_sectoral'], 20), ['left' => 1620, 'after' => 100]);

        // IV. FINANCIAL ASPECT
        $x .= self::heading('IV.', 'FINANCIAL ASPECT:', 200);
        $x .= self::item('1.', 'IA Loan:', '', 0, 80, true);
        $rows = [[self::th('Works'), self::th('Chargeable Cost (P)'), self::th('Equity (P)'), self::th('Annual Amortization'), self::th('Number of years to Pay / Inclusive')]];
        foreach (self::rowsOrBlank($d['loans'], 3) as $l) {
            $rows[] = [self::td($l['label'] ?? ''), self::td($l['cost'] ?? '', 'right'), self::td($l['equity'] ?? '', 'right'), self::td($l['annual'] ?? '', 'right'), self::td($l['years'] ?? '', 'center')];
        }
        $x .= self::table($rows, [1800, 1600, 1400, 1600, 1520], 340);

        $x .= self::item('2.', 'Collection Status (as of '.($d['coll_as_of'] !== '' ? $d['coll_as_of'] : '____________').'):', '', 0, 200, true);
        $rows = [
            [self::th(''), self::th('Collectible (P)'), self::th('Actual Collection')],
            [self::td('a.  Current'), self::td($d['coll_current_c'], 'right'), self::td($d['coll_current_a'], 'right')],
            [self::td('b.  Back Accounts:', 'left', true), self::td(''), self::td('')],
            [self::td('      Principal'), self::td($d['coll_principal_c'], 'right'), self::td($d['coll_principal_a'], 'right')],
            [self::td('      Surcharge'), self::td($d['coll_surcharge_c'], 'right'), self::td($d['coll_surcharge_a'], 'right')],
            [self::td('      TOTAL', 'left', true), self::td($d['coll_total_c'], 'right', true), self::td($d['coll_total_a'], 'right', true)],
        ];
        $x .= self::table($rows, [3200, 2300, 2300], 320, 720);

        // V. OPERATION AND MAINTENANCE
        $x .= self::heading('V.', 'OPERATION AND MAINTENANCE:', 200);
        $x .= self::item('1.', 'Cropping Season:', '', 0, 60);
        $x .= self::p(self::r('Wet Season:  ').self::u($d['wet_months'], 20).self::r(' (months)'), ['left' => 1440, 'after' => 20]);
        $x .= self::p(self::r('Dry Season:  ').self::u($d['dry_months'], 20).self::r(' (months)'), ['left' => 1080, 'after' => 100]);
        $x .= self::item('2.', 'Water Distribution Scheme:', '', 0, 60);
        $x .= self::p(self::r('Wet Season:  ').self::u($d['dist_wet'], 20), ['left' => 1440, 'after' => 20]);
        $x .= self::p(self::r('Dry Season:  ').self::u($d['dist_dry'], 20), ['left' => 1080, 'after' => 100]);
        $x .= self::item('3.', 'System Maintenance (please specify):', '', 0, 60);
        $x .= self::p(self::r('Daily Maintenance:  ').self::u($d['maint_daily'], 20), ['left' => 1080, 'after' => 20]);
        $x .= self::p(self::r('Monthly Maintenance:  ').self::u($d['maint_monthly'], 20), ['left' => 1080, 'after' => 20]);
        $x .= self::p(self::r('Seasonal Maintenance:  ').self::u($d['maint_seasonal'], 20), ['left' => 1080, 'after' => 140]);

        $x .= self::p(self::r('Cropping Calendar', ['b' => true]), ['left' => 1080, 'after' => 60, 'keepNext' => true]);
        $rows = [[self::th(''), self::th('Crop Planted'), self::th('Ave. Area Planted (has.)'), self::th('Ave. Production / ha.')]];
        foreach (self::rowsOrBlank($d['cropping'], 3) as $c) {
            $rows[] = [self::td($c['label'] ?? ''), self::td($c['crop'] ?? ''), self::td($c['area'] ?? '', 'center'), self::td($c['production'] ?? '', 'center')];
        }
        $x .= self::table($rows, [1500, 2000, 2200, 2220], 340);

        $x .= self::item('4.', 'Existing O & M Policies (explain briefly):', '', 0, 200, true);
        $x .= self::textBlock($d['policies']);
        $x .= self::item('5.', 'Strategies used in resolving O & M conflicts:', '', 0, 160, true);
        $x .= self::textBlock($d['conflicts']);
        $x .= self::item('6.', 'O & M Problems:', '', 0, 160, true);
        $x .= self::textBlock($d['problems']);

        // Signatories
        $sig = array_values(array_filter($d['signatories'], fn ($s) => trim(($s['name'] ?? '').($s['position'] ?? '')) !== ''));
        if ($sig) {
            $n = count($sig);
            $w = (int) floor(self::TEXT_WIDTH / $n);
            $cells = [];
            foreach ($sig as $s) {
                $cells[] = ['xml' => self::p(self::r(mb_strtoupper($s['name'] ?? ''), ['b' => true]), ['align' => 'center']).self::p(self::r($s['position'] ?? ''), ['align' => 'center']), 'plain' => true];
            }
            $x .= self::p('', ['before' => 480]);
            $x .= self::table([$cells], array_fill(0, $n, $w), 0, 0, true);
        }

        $sect = '<w:sectPr><w:pgSz w:w="12240" w:h="18720"/><w:pgMar w:top="1080" w:right="1800" w:bottom="1440" w:left="1800" w:header="720" w:footer="720" w:gutter="0"/></w:sectPr>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$x.$sect.'</w:body></w:document>';
    }

    /* ------------------------------------------------------------------ building blocks */

    private static function esc(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** A run of text. Options: b, i, u, sz (half-points). New lines become line breaks. */
    private static function r(string $text, array $o = []): string
    {
        if ($text === '') {
            return '';
        }

        $pr = '';
        // Element order follows the Word schema: b, i, sz, szCs, u.
        if (! empty($o['b'])) { $pr .= '<w:b/>'; }
        if (! empty($o['i'])) { $pr .= '<w:i/>'; }
        if (! empty($o['sz'])) { $pr .= '<w:sz w:val="'.(int) $o['sz'].'"/><w:szCs w:val="'.(int) $o['sz'].'"/>'; }
        if (! empty($o['u'])) { $pr .= '<w:u w:val="single"/>'; }

        $parts = preg_split('/\R/u', $text);
        $out = '';
        foreach ($parts as $i => $part) {
            $out .= '<w:r>'.($pr !== '' ? '<w:rPr>'.$pr.'</w:rPr>' : '').($i > 0 ? '<w:br/>' : '')
                .'<w:t xml:space="preserve">'.self::esc($part).'</w:t></w:r>';
        }

        return $out;
    }

    /** An underlined value; an empty one stays visible as a blank line of $min characters. */
    private static function u(?string $value, int $min = 14): string
    {
        $value = trim((string) $value);

        return $value === ''
            ? self::r(str_repeat("\u{00A0}", $min), ['u' => true])
            : self::r(' '.$value.' ', ['u' => true]);
    }

    private static function p(string $runs, array $o = []): string
    {
        $pr = '';
        if (! empty($o['keepNext'])) { $pr .= '<w:keepNext/>'; }
        $pr .= '<w:spacing w:before="'.(int) ($o['before'] ?? 0).'" w:after="'.(int) ($o['after'] ?? 40).'"/>';
        if (isset($o['left']) || isset($o['hanging'])) {
            $pr .= '<w:ind w:left="'.(int) ($o['left'] ?? 0).'"'.(isset($o['hanging']) ? ' w:hanging="'.(int) $o['hanging'].'"' : '').'/>';
        }
        if (! empty($o['align'])) { $pr .= '<w:jc w:val="'.$o['align'].'"/>'; }

        return '<w:p><w:pPr>'.$pr.'</w:pPr>'.$runs.'</w:p>';
    }

    private static function heading(string $num, string $title, int $before = 0): string
    {
        return self::p(self::r($num."\t".$title, ['b' => true]), ['before' => $before, 'after' => 80, 'left' => 720, 'hanging' => 720, 'keepNext' => true]);
    }

    /** "1.  Label: value" line. $level 1 = indented one more step. */
    private static function item(string $num, string $label, string $valueRuns, int $level = 0, int $after = 40, bool $keepNext = false): string
    {
        $left = 1080 + $level * 360;
        $runs = ($num !== '' ? self::r($num."\t") : self::r("\t")).self::r($label.($valueRuns !== '' ? '  ' : '')).$valueRuns;

        return self::p($runs, ['left' => $left, 'hanging' => 360, 'after' => $after, 'keepNext' => $keepNext]);
    }

    private static function textBlock(string $text): string
    {
        $text = trim($text);
        $lines = $text === '' ? [str_repeat("\u{00A0}", 60)] : preg_split('/\R/u', $text);
        $out = '';
        foreach ($lines as $line) {
            $out .= self::p(self::r($line, ['u' => true]), ['left' => 1080, 'after' => 20]);
        }

        return $out.self::p('', ['after' => 60]);
    }

    private static function rowsOrBlank(array $rows, int $blank): array
    {
        return $rows !== [] ? $rows : array_fill(0, $blank, []);
    }

    /* tables */

    private static function th(string $t): array
    {
        return ['t' => $t, 'align' => 'center', 'b' => true, 'shade' => true];
    }

    private static function td(string $t, string $align = 'left', bool $bold = false): array
    {
        return ['t' => $t, 'align' => $align, 'b' => $bold];
    }

    /** @param array<int,array<int,array>> $rows  @param int[] $widths */
    private static function table(array $rows, array $widths, int $minHeight = 0, int $indent = 720, bool $plain = false): string
    {
        $borders = $plain ? '' : '<w:tblBorders>'.implode('', array_map(
            fn ($s) => '<w:'.$s.' w:val="single" w:sz="4" w:space="0" w:color="000000"/>',
            ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']
        )).'</w:tblBorders>';

        $x = '<w:tbl><w:tblPr><w:tblW w:w="'.array_sum($widths).'" w:type="dxa"/><w:tblInd w:w="'.$indent.'" w:type="dxa"/>'.$borders
            .'<w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="30" w:type="dxa"/><w:left w:w="80" w:type="dxa"/><w:bottom w:w="30" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr>';
        $x .= '<w:tblGrid>'.implode('', array_map(fn ($w) => '<w:gridCol w:w="'.$w.'"/>', $widths)).'</w:tblGrid>';

        foreach ($rows as $ri => $row) {
            $x .= '<w:tr><w:trPr><w:cantSplit/>'.($ri === 0 && ! $plain ? '<w:tblHeader/>' : '').($minHeight ? '<w:trHeight w:val="'.$minHeight.'" w:hRule="atLeast"/>' : '').'</w:trPr>';
            foreach ($row as $ci => $cell) {
                $x .= '<w:tc><w:tcPr><w:tcW w:w="'.($widths[$ci] ?? 1000).'" w:type="dxa"/>'
                    .(! empty($cell['shade']) ? '<w:shd w:val="clear" w:color="auto" w:fill="E7E6E6"/>' : '')
                    .'<w:vAlign w:val="center"/></w:tcPr>';
                if (isset($cell['xml'])) {
                    $x .= $cell['xml'];
                } else {
                    $x .= self::p(self::r((string) $cell['t'], ['b' => ! empty($cell['b']), 'sz' => 18]), ['align' => $cell['align'] ?? 'left', 'after' => 0]);
                }
                $x .= '</w:tc>';
            }
            $x .= '</w:tr>';
        }

        return $x.'</w:tbl>'.self::p('', ['after' => 40]);
    }
}
