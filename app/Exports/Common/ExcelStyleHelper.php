<?php

namespace App\Exports\Common;

use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ExcelStyleHelper
{
    // Primary Brand Colors (Restrained Executive Slate, Navy & Semantic Accents)
    public const COLOR_PRIMARY_NAVY = '1E293B'; // Slate 800
    public const COLOR_HEADER_BG    = '0F172A'; // Slate 900
    public const COLOR_SUBHEADER_BG = '334155'; // Slate 700
    public const COLOR_HEADER_TEXT  = 'FFFFFF';
    public const COLOR_TEXT_DARK    = '0F172A';
    public const COLOR_TEXT_MUTED   = '475569';
    public const COLOR_ACCENT_BLUE  = '2563EB'; // Blue 600
    public const COLOR_ACCENT_GREEN = '059669'; // Emerald 600
    public const COLOR_ACCENT_AMBER = 'D97706'; // Amber 600
    public const COLOR_ACCENT_RED   = 'DC2626'; // Red 600
    public const COLOR_SOFT_BLUE    = 'EFF6FF';
    public const COLOR_SOFT_GREEN   = 'ECFDF5';
    public const COLOR_WARNING_BG   = 'FEF3C7'; // Amber 100
    public const COLOR_WARNING_TEXT = '92400E'; // Amber 800
    public const COLOR_ZEBRA_BG     = 'F8FAFC'; // Slate 50
    public const COLOR_MUTED_BG     = 'F1F5F9'; // Slate 100
    public const COLOR_BORDER       = 'CBD5E1'; // Slate 300
    public const COLOR_BORDER_LIGHT = 'E2E8F0'; // Slate 200

    // Semantic Worksheet Tab Colors
    public const TAB_GUIDE     = '475569'; // Slate 600
    public const TAB_SNAPSHOT  = '2563EB'; // Blue 600
    public const TAB_ENTRY     = '059669'; // Emerald 600
    public const TAB_REFERENCE = '64748B'; // Slate 500
    public const TAB_ANALYTICS = '1E293B'; // Slate 800

    public static function applyTitleBanner(Worksheet $sheet, string $cellRange, string $title, string $subtitle = ''): void
    {
        $sheet->mergeCells($cellRange);
        $startCell = explode(':', $cellRange)[0];
        $rowNum = (int) preg_replace('/\D/', '', $startCell);

        $text = $title . ($subtitle ? "  |  " . $subtitle : '');
        $sheet->setCellValue($startCell, $text);

        $sheet->getStyle($cellRange)->applyFromArray([
            'font' => [
                'name'  => 'Calibri',
                'bold'  => true,
                'size'  => 13,
                'color' => ['rgb' => self::COLOR_HEADER_TEXT],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => self::COLOR_PRIMARY_NAVY],
            ],
            'alignment' => [
                'vertical'   => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'indent'     => 1,
            ],
        ]);
        $sheet->getRowDimension($rowNum)->setRowHeight(34);
    }

    public static function applySectionHeader(Worksheet $sheet, string $cellRange, string $title): void
    {
        $startCell = explode(':', $cellRange)[0];
        $rowNum = (int) preg_replace('/\D/', '', $startCell);

        $sheet->setCellValue($startCell, $title);
        $sheet->getStyle($cellRange)->applyFromArray([
            'font' => [
                'name'  => 'Calibri',
                'bold'  => true,
                'size'  => 11,
                'color' => ['rgb' => self::COLOR_PRIMARY_NAVY],
            ],
            'borders' => [
                'bottom' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color'       => ['rgb' => self::COLOR_BORDER],
                ],
            ],
            'alignment' => [
                'vertical'   => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_LEFT,
            ],
        ]);
        $sheet->getRowDimension($rowNum)->setRowHeight(24);
    }

    public static function applyHeaderStyle(Worksheet $sheet, string $cellRange, string $bgColor = self::COLOR_HEADER_BG, string $textColor = self::COLOR_HEADER_TEXT): void
    {
        $startCell = explode(':', $cellRange)[0];
        $rowNum = (int) preg_replace('/\D/', '', $startCell);

        $sheet->getStyle($cellRange)->applyFromArray([
            'font' => [
                'name'  => 'Calibri',
                'bold'  => true,
                'color' => ['rgb' => $textColor],
                'size'  => 10.5,
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $bgColor],
            ],
            'alignment' => [
                'vertical'   => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'wrapText'   => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => self::COLOR_BORDER],
                ],
            ],
        ]);
        $sheet->getRowDimension($rowNum)->setRowHeight(26);
    }

    public static function applyDataTableStyle(Worksheet $sheet, int $startRow, int $endRow, string $fromCol, string $toCol, bool $zebra = true): void
    {
        if ($endRow < $startRow) {
            return;
        }

        $fullRange = "{$fromCol}{$startRow}:{$toCol}{$endRow}";
        $sheet->getStyle($fullRange)->applyFromArray([
            'font' => [
                'name'  => 'Calibri',
                'size'  => 10,
                'color' => ['rgb' => self::COLOR_TEXT_DARK],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => self::COLOR_BORDER_LIGHT],
                ],
            ],
        ]);

        for ($r = $startRow; $r <= $endRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(20);
            if ($zebra && ($r % 2 === 1)) {
                $sheet->getStyle("{$fromCol}{$r}:{$toCol}{$r}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB(self::COLOR_ZEBRA_BG);
            }
        }
    }

    public static function applyKpiCard(Worksheet $sheet, string $colStart, string $colEnd, int $labelRow, int $valueRow, string $label, $value, string $accentColor = self::COLOR_TEXT_DARK): void
    {
        $sheet->mergeCells("{$colStart}{$labelRow}:{$colEnd}{$labelRow}");
        $sheet->mergeCells("{$colStart}{$valueRow}:{$colEnd}{$valueRow}");

        $sheet->setCellValue("{$colStart}{$labelRow}", strtoupper($label));
        $sheet->setCellValue("{$colStart}{$valueRow}", $value);

        $sheet->getStyle("{$colStart}{$labelRow}:{$colEnd}{$labelRow}")->applyFromArray([
            'font' => [
                'name'  => 'Calibri',
                'bold'  => true,
                'size'  => 8.5,
                'color' => ['rgb' => self::COLOR_TEXT_MUTED],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => self::COLOR_ZEBRA_BG],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_BOTTOM,
            ],
            'borders' => [
                'top'   => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER]],
                'left'  => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER]],
                'right' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER]],
            ],
        ]);

        $sheet->getStyle("{$colStart}{$valueRow}:{$colEnd}{$valueRow}")->applyFromArray([
            'font' => [
                'name'  => 'Calibri',
                'bold'  => true,
                'size'  => 14,
                'color' => ['rgb' => $accentColor],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => self::COLOR_ZEBRA_BG],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => $accentColor]],
                'left'   => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER]],
                'right'  => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER]],
            ],
        ]);

        $sheet->getRowDimension($labelRow)->setRowHeight(16);
        $sheet->getRowDimension($valueRow)->setRowHeight(26);
    }

    public static function applyNoticeBox(Worksheet $sheet, string $cellRange, string $text, string $tone = 'info'): void
    {
        $sheet->mergeCells($cellRange);
        $startCell = explode(':', $cellRange)[0];
        $rowNum = (int) preg_replace('/\D/', '', $startCell);

        $tones = [
            'info'    => ['bg' => self::COLOR_SOFT_BLUE, 'border' => self::COLOR_ACCENT_BLUE, 'text' => '1E3A8A'],
            'warning' => ['bg' => self::COLOR_WARNING_BG, 'border' => self::COLOR_ACCENT_AMBER, 'text' => self::COLOR_WARNING_TEXT],
            'success' => ['bg' => self::COLOR_SOFT_GREEN, 'border' => self::COLOR_ACCENT_GREEN, 'text' => '065F46'],
        ];
        $palette = $tones[$tone] ?? $tones['info'];

        $sheet->setCellValue($startCell, $text);
        $sheet->getStyle($cellRange)->applyFromArray([
            'font' => [
                'name'  => 'Calibri',
                'size'  => 10,
                'bold'  => true,
                'color' => ['rgb' => $palette['text']],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $palette['bg']],
            ],
            'borders' => [
                'left'   => ['borderStyle' => Border::BORDER_THICK, 'color' => ['rgb' => $palette['border']]],
                'top'    => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER_LIGHT]],
                'right'  => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER_LIGHT]],
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::COLOR_BORDER_LIGHT]],
            ],
            'alignment' => [
                'vertical'   => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'wrapText'   => true,
                'indent'     => 1,
            ],
        ]);
        $sheet->getRowDimension($rowNum)->setRowHeight(28);
    }

    public static function setTabColor(Worksheet $sheet, string $hexColor): void
    {
        $sheet->getTabColor()->setRGB($hexColor);
    }

    public static function configurePrintSetup(Worksheet $sheet, bool $landscape = true, ?int $repeatHeaderRow = null): void
    {
        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation($landscape ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(0);

        if ($repeatHeaderRow !== null) {
            $pageSetup->setRowsToRepeatAtTopByStartAndEnd($repeatHeaderRow, $repeatHeaderRow);
        }

        $margins = $sheet->getPageMargins();
        $margins->setTop(0.45);
        $margins->setBottom(0.45);
        $margins->setLeft(0.4);
        $margins->setRight(0.4);
    }

    public static function applyCurrencyFormat(Worksheet $sheet, string $cellRange): void
    {
        $sheet->getStyle($cellRange)->getNumberFormat()->setFormatCode('₦#,##0.00');
        $sheet->getStyle($cellRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    public static function applyNumberFormat(Worksheet $sheet, string $cellRange, int $decimals = 2): void
    {
        $format = $decimals > 0 ? '#,##0.' . str_repeat('0', $decimals) : '#,##0';
        $sheet->getStyle($cellRange)->getNumberFormat()->setFormatCode($format);
        $sheet->getStyle($cellRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    public static function applyInstructionBox(Worksheet $sheet, string $startCell, string $endCell, array $instructions): void
    {
        $startRow = (int) preg_replace('/\D/', '', $startCell);
        $col = preg_replace('/[0-9]/', '', $startCell);

        foreach ($instructions as $idx => $line) {
            $currentRow = $startRow + $idx;
            $sheet->setCellValue("{$col}{$currentRow}", $line);
            $sheet->getStyle("{$col}{$currentRow}")->getFont()->setName('Calibri')->setSize(10);
        }
    }

    public static function autoSizeColumns(Worksheet $sheet, string $fromCol = 'A', string $toCol = 'Z'): void
    {
        $start = ord(strtoupper($fromCol));
        $end   = ord(strtoupper($toCol));

        for ($i = $start; $i <= $end; $i++) {
            $colLetter = chr($i);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
    }
}
