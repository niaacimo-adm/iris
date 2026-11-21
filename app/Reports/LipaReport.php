<?php

namespace App\Reports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Fills the "LIPA REPORT" Excel template (sheet 'Sector 1'): one sheet per sector of the IA,
 * for one crop year and season. Title block, Name of IA, Location and TSA Group are filled in,
 * the entries go under the column headings and a Subtotal row closes each sheet.
 *
 * @param  array{name: string, location: string}  $ia
 * @param  array<string, list<array>>  $sectors  sector label => rows (see ReportData::lipa())
 */
final class LipaReport
{
    use SheetTools;

    private const TEMPLATE_SHEET = 'Sector 1';
    private const COLUMNS = 15;          // A..O
    private const FIRST_DATA_ROW = 12;
    private const DATA_STYLE_ROW = 12;
    private const SUBTOTAL_STYLE_ROW = 13;
    private const DATE = 'mm/dd/yyyy';

    public function __construct(private string $templatePath)
    {
    }

    public function build(array $ia, int $cropYear, string $season, array $sectors): Spreadsheet
    {
        if (! is_file($this->templatePath)) {
            throw new RuntimeException('Report template not found: '.$this->templatePath);
        }

        if ($sectors === []) {
            throw new RuntimeException('There are no LIPA entries to report.');
        }

        $book = IOFactory::load($this->templatePath);
        $template = $book->getSheetByName(self::TEMPLATE_SHEET) ?? $book->getSheet(0);
        $template->setTitle('__lipa_template');   // free the name "Sector 1" for the finished sheet
        $this->pruneColumns($template, self::COLUMNS + 2);

        foreach ($sectors as $sector => $rows) {
            $sheet = $template->copy();
            $sheet->setTitle($this->sheetTitle($book, (string) $sector));
            $book->addSheet($sheet);
            $this->fill($sheet, $template, $ia, $cropYear, $season, (string) $sector, $rows);
        }

        $book->removeSheetByIndex($book->getIndex($template));
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function fill(Worksheet $sheet, Worksheet $tpl, array $ia, int $year, string $season, string $sector, array $rows): void
    {
        // The template has sample rows and a few leftover merged blocks below the headings: clear them.
        $this->clearFromRow($sheet, self::FIRST_DATA_ROW);

        $sheet->setCellValue('B2', 'CY '.$year.' '.mb_strtoupper($season).' SEASON');
        $sheet->setCellValue('D3', $ia['name']);
        $sheet->setCellValue('F5', $ia['location']);
        $sheet->setCellValue('I7', 'TSA Group:  '.mb_strtoupper($sector));

        $row = self::FIRST_DATA_ROW;
        $running = 0;

        foreach ($rows as $r) {
            $running++;
            $this->copyRowStyle($tpl, self::DATA_STYLE_ROW, $sheet, $row, self::COLUMNS);

            $this->number($sheet, 1, $row, $r['no'] ?? $running);                    // A  No.
            $this->text($sheet, 2, $row, $r['lot_no']);                              // B  Lot no.
            $this->text($sheet, 3, $row, $r['first_name']);                          // C  First name
            $this->text($sheet, 4, $row, $r['mi']);                                  // D  M.I.
            $this->text($sheet, 5, $row, $r['last_name']);                           // E  Last name
            $this->number($sheet, 6, $row, $r['service_area']);                      // F  Service area (ha)
            $this->number($sheet, 7, $row, $r['irrigated_area']);                    // G  Irrigated / planted (ha)
            $this->text($sheet, 8, $row, $r['variety_inbred']);                      // H  Variety: inbred
            $this->text($sheet, 9, $row, $r['variety_hybrid']);                      // I  Variety: hybrid
            $this->date($sheet, 10, $row, $r['date_sown'], self::DATE);              // J  Date sown
            $this->date($sheet, 11, $row, $r['date_planted'], self::DATE);           // K  Date planted
            $this->date($sheet, 12, $row, $r['expected_harvest'], self::DATE);       // L  Expected date of harvest
            $this->text($sheet, 13, $row, $r['rsbsa']);                              // M  RSBSA reg. no.
            $this->text($sheet, 14, $row, $r['crop_insurance']);                     // N  Crop insurance
            $this->text($sheet, 15, $row, $r['remarks']);                            // O  Remarks / farmer's confirmation

            $row++;
        }

        $last = $row - 1;

        $this->copyRowStyle($tpl, self::SUBTOTAL_STYLE_ROW, $sheet, $row, self::COLUMNS);
        $sheet->setCellValue([1, $row], 'Subtotal');
        $sheet->mergeCells("A{$row}:E{$row}");
        $this->formula($sheet, 6, $row, "=SUM(F".self::FIRST_DATA_ROW.":F{$last})");
        $this->formula($sheet, 7, $row, "=SUM(G".self::FIRST_DATA_ROW.":G{$last})");

        // The template prints rows 1-13 only; extend it and keep the heading rows (1-11) on every page.
        $sheet->getPageSetup()->setPrintArea("A1:O{$row}");
        $sheet->setSelectedCell('A1');
    }
}
