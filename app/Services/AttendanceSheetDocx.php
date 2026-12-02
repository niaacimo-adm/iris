<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Fills the NIA internal attendance sheet (Form 38) .docx template.
 * Header: Type of Meeting / Venue / Date and Time. Body: one row per attendee (extra rows are cloned).
 */
class AttendanceSheetDocx
{
    private const MIN_ROWS = 10;

    /**
     * @param  array{type: string, venue: string, when: string}  $meta
     * @param  array<int, array<string, mixed>>  $rows  name, designation, contact, sex, senior, pwd, ip, tribe
     */
    public static function build(string $template, array $meta, array $rows, string $out): void
    {
        if (! is_file($template)) {
            throw new RuntimeException('Attendance template not found: '.$template);
        }

        copy($template, $out);

        $zip = new ZipArchive;

        if ($zip->open($out) !== true) {
            throw new RuntimeException('Could not open the attendance template.');
        }

        $header = $zip->getFromName('word/header1.xml');
        $doc = $zip->getFromName('word/document.xml');

        $header = self::fillAfter($header, 'Type of Meeting:', $meta['type']);
        $header = self::fillAfter($header, 'Venue:', $meta['venue']);
        // "Date And Time:" is split into several runs, so anchor on its colon
        $header = self::fillAfter($header, '>Time<', $meta['when'], '>:<');

        $zip->addFromString('word/header1.xml', $header);
        $zip->addFromString('word/document.xml', self::fillBody($doc, $rows));
        $zip->close();
    }

    /** Put $text into the first empty (single space) run that follows $marker. */
    private static function fillAfter(string $xml, string $marker, string $text, ?string $then = null): string
    {
        $at = strpos($xml, $marker);

        if ($at === false || $text === '') {
            return $xml;
        }

        if ($then !== null) {
            $at = strpos($xml, $then, $at) ?: $at;
        }

        $blank = '<w:t xml:space="preserve"> </w:t>';
        $pos = strpos($xml, $blank, $at);

        if ($pos === false) {
            return $xml;
        }

        return substr_replace($xml, '<w:t xml:space="preserve"> '.self::esc($text).'</w:t>', $pos, strlen($blank));
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private static function fillBody(string $xml, array $rows): string
    {
        if (! preg_match_all('/<w:tr[ >].*?<\/w:tr>/s', $xml, $m, PREG_OFFSET_CAPTURE) || count($m[0]) < 1) {
            throw new RuntimeException('The attendance template has no table rows.');
        }

        $first = $m[0][0][1];
        $last = end($m[0]);
        $end = $last[1] + strlen($last[0]);
        $blankRow = $m[0][0][0];

        // clones must not repeat Word's paragraph ids
        $blankRow = preg_replace('/ w14:(paraId|textId)="[^"]*"/', '', $blankRow);

        $total = max(self::MIN_ROWS, count($rows));
        $built = '';

        for ($i = 0; $i < $total; $i++) {
            $r = $rows[$i] ?? null;
            $cells = $r === null ? array_fill(0, 11, '') : [
                (string) ($i + 1),
                $r['name'],
                $r['designation'],
                $r['contact'],
                $r['sex'] === 'M' ? '✓' : '',
                $r['sex'] === 'F' ? '✓' : '',
                $r['senior'] ? '✓' : '',
                $r['pwd'] ? '✓' : '',
                $r['ip'] ? '✓' : '',
                $r['tribe'],
                '',
            ];

            $built .= self::fillRow($blankRow, $cells);
        }

        return substr($xml, 0, $first).$built.substr($xml, $end);
    }

    /** @param  array<int, string>  $cells */
    private static function fillRow(string $row, array $cells): string
    {
        $i = -1;

        return preg_replace_callback('/<w:tc>.*?<\/w:tc>/s', function ($match) use (&$i, $cells) {
            $i++;
            $text = $cells[$i] ?? '';

            if ($text === '') {
                return $match[0];
            }

            $tick = $text === '✓';
            $rpr = '<w:rPr><w:rFonts w:ascii="'.($tick ? 'Segoe UI Symbol' : 'Cambria').'" w:hAnsi="'.($tick ? 'Segoe UI Symbol' : 'Cambria').'"/><w:sz w:val="'.($i === 0 || $tick ? 20 : 20).'"/><w:szCs w:val="20"/></w:rPr>';
            $jc = ($tick || $i === 0) ? '<w:jc w:val="center"/>' : '';
            $run = '<w:r>'.$rpr.'<w:t xml:space="preserve">'.self::esc($text).'</w:t></w:r>';

            // the empty paragraph ends with its </w:pPr>; add the run (and centering) there
            $cell = preg_replace('/<\/w:pPr><\/w:p>/', $run === '' ? '' : '</w:pPr>'.$run.'</w:p>', $match[0], 1);

            if ($jc !== '' && ! str_contains($cell, '<w:jc ')) {
                $cell = preg_replace('/<w:pPr>/', '<w:pPr>'.$jc, $cell, 1);
            }

            return $cell;
        }, $row);
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
