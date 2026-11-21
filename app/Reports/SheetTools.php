<?php

namespace App\Reports;

use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Small helpers shared by the two report builders. */
trait SheetTools
{
    /** Copy the look (font, borders, fill, number format...) of a template row onto a new row, cell by cell. */
    private function copyRowStyle(Worksheet $from, int $fromRow, Worksheet $to, int $toRow, int $lastColumn): void
    {
        for ($col = 1; $col <= $lastColumn; $col++) {
            $to->getCell([$col, $toRow])->setXfIndex($from->getCell([$col, $fromRow])->getXfIndex());
        }

        $height = $from->getRowDimension($fromRow)->getRowHeight();
        if ($height > 0) {
            $to->getRowDimension($toRow)->setRowHeight($height);
        }
    }

    /** Text is always written as text, so phone numbers, TINs and lot numbers keep their leading zeros and dashes. */
    private function text(Worksheet $sheet, int $col, int $row, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $sheet->getCell([$col, $row])->setValueExplicit((string) $value, DataType::TYPE_STRING);
    }

    private function number(Worksheet $sheet, int $col, int $row, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $sheet->getCell([$col, $row])->setValueExplicit((float) $value, DataType::TYPE_NUMERIC);
    }

    private function date(Worksheet $sheet, int $col, int $row, ?DateTimeInterface $value, string $format): void
    {
        if ($value === null) {
            return;
        }

        $cell = $sheet->getCell([$col, $row]);
        $cell->setValueExplicit(ExcelDate::PHPToExcel($value), DataType::TYPE_NUMERIC);
        $sheet->getStyle([$col, $row])->getNumberFormat()->setFormatCode($format);
    }

    private function formula(Worksheet $sheet, int $col, int $row, string $formula): void
    {
        $sheet->getCell([$col, $row])->setValueExplicit($formula, DataType::TYPE_FORMULA);
    }

    /** Excel sheet names: max 31 characters, none of  \ / ? * [ ] :  and unique in the workbook. */
    private function sheetTitle(Spreadsheet $book, string $wanted): string
    {
        $base = trim(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $wanted) ?? '', 0, 31)) ?: 'Sheet';
        $title = $base;
        $n = 2;

        while ($book->sheetNameExists($title)) {
            $suffix = ' ('.$n++.')';
            $title = mb_substr($base, 0, 31 - mb_strlen($suffix)).$suffix;
        }

        return $title;
    }

    /**
     * The templates carry a formatting entry for every one of the 16,384 columns. Beyond the real table they only
     * repeat the default width, yet every copy of a sheet would drag them along (about 16 MB each). Drop them.
     */
    private function pruneColumns(Worksheet $sheet, int $keepUpTo): void
    {
        try {
            // PhpSpreadsheet has no public call for this. If a future version changes the internals,
            // this simply does nothing: the report is still correct, only a little slower and bigger.
            $property = new \ReflectionProperty(Worksheet::class, 'columnDimensions');
            $kept = array_filter(
                $property->getValue($sheet),
                fn ($dimension, $letter) => Coordinate::columnIndexFromString((string) $letter) <= $keepUpTo,
                ARRAY_FILTER_USE_BOTH
            );
            $property->setValue($sheet, $kept);
        } catch (\Throwable) {
        }
    }

    /**
     * Empty a sheet from $fromRow down: merged blocks, cell contents/styles and custom row heights.
     * Much faster than Worksheet::removeRow(), which re-writes every formula reference (4 s per sheet).
     */
    private function clearFromRow(Worksheet $sheet, int $fromRow): void
    {
        $oldLast = $sheet->getHighestRow();

        foreach (array_keys($sheet->getMergeCells()) as $range) {
            if ((int) preg_replace('/^[A-Z]+/', '', explode(':', $range)[0]) >= $fromRow) {
                $sheet->unmergeCells($range);
            }
        }

        foreach ($sheet->getCoordinates() as $coordinate) {
            if ($sheet->getCell($coordinate)->getRow() >= $fromRow) {
                $sheet->getCellCollection()->delete($coordinate);
            }
        }

        foreach (array_keys($sheet->getRowDimensions()) as $row) {
            if ($row >= $fromRow && $row <= $oldLast) {
                $sheet->getRowDimension($row)->setRowHeight(-1);
            }
        }
    }
}
