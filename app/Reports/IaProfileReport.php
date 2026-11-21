<?php

namespace App\Reports;

use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Fills the R5 "IA PROFILE" Excel template:
 *   - sheet 'ALBAY'        (CIS IA profile)  -> one copy per province of each IMO
 *   - sheet 'CSJ-MNOH-SQ'  (NIS IA profile)  -> one copy per NIS
 * Row looks are copied from the template's own rows, so fonts, borders and the yellow area columns match.
 *
 * $data is built by ReportData::iaProfiles():
 *   ['offices' => [['name' => 'ALBAY/CATANDUANES',
 *                   'provinces' => [['name' => 'ALBAY', 'districts' => [['label' => 'I', 'rows' => [row, ...]], ...]], ...],
 *                   'nis'       => [['name' => 'NIS NAME',  'districts' => [...]], ...]], ...]]
 * and every row is an array (see self::ROW_KEYS).
 */
final class IaProfileReport
{
    use SheetTools;

    private const CIS_TEMPLATE = 'ALBAY';
    private const NIS_TEMPLATE = 'CSJ-MNOH-SQ';
    private const CIS_COLUMNS = 30;   // A..AD
    private const NIS_COLUMNS = 20;   // A..T

    // Template rows used as the "look" for each kind of row. Chosen because they are clean: only the usual yellow
    // key-number columns (N-R), none of the one-off red/yellow marks the author left on other rows.
    private const CIS_DISTRICT_ROW = 51;
    private const CIS_DATA_ROW = 98;
    private const CIS_SUBTOTAL_ROW = 96;
    private const CIS_TOTAL_ROW = 144;
    private const NIS_DISTRICT_ROW = 7;
    private const NIS_DATA_ROW = 8;
    private const NIS_SUBTOTAL_ROW = 9;

    private const DATE = 'm/d/yyyy;@';

    public function __construct(private string $templatePath)
    {
    }

    public function build(array $data, DateTimeInterface $asOf): Spreadsheet
    {
        if (! is_file($this->templatePath)) {
            throw new RuntimeException('Report template not found: '.$this->templatePath);
        }

        $book = IOFactory::load($this->templatePath);
        $cisTemplate = $book->getSheetByName(self::CIS_TEMPLATE) ?? throw new RuntimeException('Template sheet "'.self::CIS_TEMPLATE.'" is missing.');
        $nisTemplate = $book->getSheetByName(self::NIS_TEMPLATE) ?? throw new RuntimeException('Template sheet "'.self::NIS_TEMPLATE.'" is missing.');

        // Free the template sheets' names so the finished sheets can use them (e.g. "ALBAY").
        $cisTemplate->setTitle('__cis_template');
        $nisTemplate->setTitle('__nis_template');
        $this->pruneColumns($cisTemplate, self::CIS_COLUMNS + 2);
        $this->pruneColumns($nisTemplate, self::NIS_COLUMNS + 2);

        $made = 0;

        foreach (array_values($data['offices']) as $imoIndex => $office) {
            foreach (array_values($office['provinces']) as $provinceIndex => $province) {
                $sheet = $this->newSheet($book, $cisTemplate, $province['name']);
                $this->fillCis($sheet, $cisTemplate, $province, $office['name'], $imoIndex + 1, $provinceIndex + 1, $asOf);
                $made++;
            }

            // IAs whose only system is a solar power irrigation pump: same layout as the CIS sheet, headed "SPIP".
            foreach (array_values($office['spip'] ?? []) as $spipIndex => $province) {
                $sheet = $this->newSheet($book, $cisTemplate, $province['name'].' SPIP');
                $this->fillCis($sheet, $cisTemplate, $province, $office['name'], $imoIndex + 1, $spipIndex + 1, $asOf, 'SPIP');
                $made++;
            }

            foreach (array_values($office['nis']) as $nisIndex => $nis) {
                $sheet = $this->newSheet($book, $nisTemplate, $nis['name']);
                $this->fillNis($sheet, $nisTemplate, $nis, $office['name'], $nisIndex + 1, $asOf);
                $made++;
            }
        }

        if ($made === 0) {
            throw new RuntimeException('There is nothing to report.');
        }

        // The two template sheets were only patterns.
        $book->removeSheetByIndex($book->getIndex($cisTemplate));
        $book->removeSheetByIndex($book->getIndex($nisTemplate));
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /* ------------------------------------------------------------------ CIS sheet (ALBAY) */

    private function fillCis(Worksheet $sheet, Worksheet $tpl, array $province, string $imo, int $imoNo, int $provinceNo, DateTimeInterface $asOf, string $system = 'CIS'): void
    {
        $this->clearFromRow($sheet, 7);

        $sheet->setCellValue('A1', $system.' IA PROFILE as of : '.mb_strtoupper($asOf->format('F j, Y')));
        if ($system !== 'CIS') {
            $sheet->setCellValue('A5', 'Name of '.$system);           // the heading over the system-name column
        }
        $sheet->setCellValue('G2', null);                       // a stray "=900*12" in the template
        $sheet->setCellValue('A3', "IMO {$imoNo}: {$imo}");
        $sheet->setCellValue('A4', "PROVINCE {$provinceNo}: {$province['name']}");

        $row = 7;
        $subtotalRows = [];

        foreach (array_values($province['districts']) as $districtIndex => $district) {
            $number = $districtIndex + 1;

            // --- district heading
            $this->copyRowStyle($tpl, self::CIS_DISTRICT_ROW, $sheet, $row, self::CIS_COLUMNS);
            $sheet->setCellValue([1, $row], "Congressional District:   {$district['label']}");
            $sheet->mergeCells("A{$row}:E{$row}");
            $row++;

            // --- the IAs; consecutive IAs of the same CIS share one merged "No." and "Name of CIS" cell
            $first = $row;
            $iaNo = 0;
            $cisStart = null;     // first row of the current CIS group
            $prevCisStart = null; // first row of the previous CIS group (for the running number)
            $groups = $this->groupByCis($district['rows']);

            foreach ($groups as $group) {
                $start = $row;

                foreach ($group['rows'] as $r) {
                    $this->copyRowStyle($tpl, self::CIS_DATA_ROW, $sheet, $row, self::CIS_COLUMNS);
                    $this->cisRow($sheet, $row, $r);

                    $iaNo++;
                    $iaNo === 1
                        ? $sheet->setCellValue([3, $row], 1)
                        : $this->formula($sheet, 3, $row, '=C'.($row - 1).'+1');

                    $row++;
                }

                $end = $row - 1;

                $prevCisStart === null
                    ? $sheet->setCellValue([1, $start], 1)
                    : $this->formula($sheet, 1, $start, '=A'.$prevCisStart.'+1');
                $this->text($sheet, 2, $start, $group['cis']);

                if ($end > $start) {
                    $sheet->mergeCells("A{$start}:A{$end}");
                    $sheet->mergeCells("B{$start}:B{$end}");
                    $sheet->getStyle("A{$start}:B{$end}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                }

                $prevCisStart = $start;
            }

            $last = $row - 1;

            // --- sub-total of the district
            $this->copyRowStyle($tpl, self::CIS_SUBTOTAL_ROW, $sheet, $row, self::CIS_COLUMNS);
            $this->formula($sheet, 1, $row, "=COUNT(A{$first}:A{$last})");
            $sheet->setCellValue([2, $row], "Sub-total D {$number}");
            $this->formula($sheet, 3, $row, "=COUNT(C{$first}:C{$last})");

            foreach ([14, 15, 16, 17, 18, 23, 24, 25, 29, 30] as $col) {          // N O P Q R  W X Y  AC AD
                $letter = $this->letter($col);
                $this->formula($sheet, $col, $row, "=SUM({$letter}{$first}:{$letter}{$last})");
            }

            $subtotalRows[] = $row;
            $row++;
        }

        // --- grand total of the province
        $this->copyRowStyle($tpl, self::CIS_TOTAL_ROW, $sheet, $row, self::CIS_COLUMNS);
        $sheet->setCellValue([2, $row], 'Grand Total');

        foreach ([1, 3, 14, 15, 16, 17, 18, 23, 24, 25, 29, 30] as $col) {
            $letter = $this->letter($col);
            $this->formula($sheet, $col, $row, '='.implode('+', array_map(fn ($r) => $letter.$r, $subtotalRows)));
        }

        $this->finishSheet($sheet, self::CIS_COLUMNS, $row, 7, '5:6');
    }

    /** Writes one IA into a data row of the CIS sheet. Columns follow the template header exactly. */
    private function cisRow(Worksheet $sheet, int $row, array $r): void
    {
        $this->text($sheet, 4, $row, $r['ia_name']);                          // D  Irrigators' Association Name
        $this->text($sheet, 5, $row, $r['address']);                          // E  Mailing Address
        $this->text($sheet, 6, $row, $r['president']);                        // F  Name of President
        $this->text($sheet, 7, $row, $r['contact']);                          // G  Contact Number
        $this->date($sheet, 8, $row, $r['date_organized'], self::DATE);       // H  Date Organized
        $this->text($sheet, 9, $row, $r['tin']);                              // I  TIN No.
        $this->date($sheet, 10, $row, $r['sec_date'], self::DATE);            // J  Date of SEC Registration
        $this->text($sheet, 11, $row, $r['sec_no']);                          // K  SEC Registration Number
        //                                                                       L,M  Water permit: not recorded in IRIS
        $this->number($sheet, 14, $row, $r['service_area']);                  // N  Service Area (ha)
        $this->number($sheet, 15, $row, $r['fusa']);                          // O  FUSA (ha)
        $this->number($sheet, 16, $row, $r['farmers']);                       // P  Farmer - Beneficiaries
        $this->number($sheet, 17, $row, $r['members']);                       // Q  Actual IA Members
        $this->number($sheet, 18, $row, $r['tsags']);                         // R  No. of Sectors (= TSAGs)
        //                                                                       S,T  Turnover dates, U loan status: not recorded in IRIS
        $this->text($sheet, 22, $row, $r['status_label']);                    // V  Operational or Non-operational
        $this->number($sheet, 25, $row, $r['canal_km']);                      // Y  Length of canal, total (lined/unlined split is not recorded)
        $this->text($sheet, 26, $row, $r['contract'] ? 'with IMT contract' : 'without IMT contract');   // Z
        $this->number($sheet, 29, $row, $r['male']);                          // AC Gender M
        $this->number($sheet, 30, $row, $r['female']);                        // AD Gender F
    }

    /* ------------------------------------------------------------------ NIS sheet (CSJ-MNOH-SQ) */

    private function fillNis(Worksheet $sheet, Worksheet $tpl, array $nis, string $imo, int $nisNo, DateTimeInterface $asOf): void
    {
        $this->clearFromRow($sheet, 7);

        $sheet->setCellValue('A1', 'NIS IA PROFILE as of : '.mb_strtoupper($asOf->format('F Y')));
        $sheet->setCellValue('A3', "IMO: {$imo}");
        $sheet->setCellValue('A4', "NIS: {$nis['name']}");

        $row = 7;
        $subtotalRows = [];

        foreach (array_values($nis['districts']) as $district) {
            $this->copyRowStyle($tpl, self::NIS_DISTRICT_ROW, $sheet, $row, self::NIS_COLUMNS);
            $sheet->setCellValue([1, $row], "Congressional District: {$district['label']}");
            $sheet->mergeCells("A{$row}:T{$row}");
            $row++;

            $first = $row;

            foreach ($district['rows'] as $r) {
                $this->copyRowStyle($tpl, self::NIS_DATA_ROW, $sheet, $row, self::NIS_COLUMNS);
                $this->text($sheet, 1, $row, $r['ia_name']);                          // A:B Name of IA
                $sheet->mergeCells("A{$row}:B{$row}");
                $sheet->getStyle("A{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
                $this->text($sheet, 3, $row, $r['address']);                          // C
                $this->text($sheet, 4, $row, $r['president']);                        // D
                $this->text($sheet, 5, $row, $r['contact']);                          // E
                $this->date($sheet, 6, $row, $r['date_organized'], self::DATE);       // F
                $this->date($sheet, 7, $row, $r['sec_date'], self::DATE);             // G
                $this->text($sheet, 8, $row, $r['sec_no']);                           // H
                $this->text($sheet, 9, $row, $r['tin']);                              // I
                $this->number($sheet, 10, $row, $r['service_area']);                  // J
                $this->number($sheet, 11, $row, $r['fusa']);                          // K
                $this->number($sheet, 12, $row, $r['farmers']);                       // L
                $this->number($sheet, 13, $row, $r['members']);                       // M
                $this->number($sheet, 14, $row, $r['tsags']);                         // N
                $this->text($sheet, 15, $row, $r['contract']);                        // O  Existing O&M or IMT contract
                $this->date($sheet, 16, $row, $r['contract_date'], self::DATE);       // P  Latest effectivity of contract
                $this->number($sheet, 17, $row, $r['canal_km']);                      // Q
                $this->number($sheet, 19, $row, $r['male']);                          // S  Gender M
                $this->number($sheet, 20, $row, $r['female']);                        // T  Gender F
                $row++;
            }

            $last = $row - 1;

            $this->copyRowStyle($tpl, self::NIS_SUBTOTAL_ROW, $sheet, $row, self::NIS_COLUMNS);
            $sheet->setCellValue([2, $row], "Sub-total NIS{$nisNo}");

            foreach ([10, 11, 12, 13, 14, 17, 19, 20] as $col) {                       // J K L M N  Q  S T
                $letter = $this->letter($col);
                $this->formula($sheet, $col, $row, "=SUM({$letter}{$first}:{$letter}{$last})");
            }
            $this->formula($sheet, 15, $row, "=COUNTA(O{$first}:O{$last})");           // number of contracts

            $subtotalRows[] = $row;
            $row++;
        }

        if (count($subtotalRows) > 1) {
            $this->copyRowStyle($tpl, self::NIS_SUBTOTAL_ROW, $sheet, $row, self::NIS_COLUMNS);
            $sheet->setCellValue([2, $row], "Total NIS{$nisNo}");

            foreach ([10, 11, 12, 13, 14, 15, 17, 19, 20] as $col) {
                $letter = $this->letter($col);
                $this->formula($sheet, $col, $row, '='.implode('+', array_map(fn ($r) => $letter.$r, $subtotalRows)));
            }
        }

        $this->finishSheet($sheet, self::NIS_COLUMNS, $row, 7, '5:6');
    }

    /* ------------------------------------------------------------------ helpers */

    private function newSheet(Spreadsheet $book, Worksheet $template, string $title): Worksheet
    {
        $sheet = $template->copy();
        $sheet->setTitle($this->sheetTitle($book, $title));
        $book->addSheet($sheet);

        return $sheet;
    }

    /** Make the printout usable: landscape, one page wide, header rows repeated, frozen headings. */
    private function finishSheet(Worksheet $sheet, int $columns, int $lastRow, int $freezeRow, string $repeatRows): void
    {
        $last = $this->letter($columns);

        $sheet->setSelectedCell('A1');
        $sheet->freezePane($columns > 20 ? 'E'.$freezeRow : 'C'.$freezeRow);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setPrintArea("A1:{$last}{$lastRow}");
        [$from, $to] = array_map('intval', explode(':', $repeatRows));
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($from, $to);
    }

    /**
     * Rows of one district -> groups of consecutive IAs that belong to the same CIS.
     * An IA without a CIS name is its own group.
     *
     * @return list<array{cis: ?string, rows: list<array>}>
     */
    private function groupByCis(array $rows): array
    {
        $groups = [];

        foreach ($rows as $r) {
            $cis = $r['cis_name'] !== null && trim((string) $r['cis_name']) !== '' ? trim((string) $r['cis_name']) : null;
            $lastIndex = array_key_last($groups);

            if ($cis !== null && $lastIndex !== null && $groups[$lastIndex]['cis'] === $cis) {
                $groups[$lastIndex]['rows'][] = $r;
            } else {
                $groups[] = ['cis' => $cis, 'rows' => [$r]];
            }
        }

        return $groups;
    }

    private function letter(int $col): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
    }
}
