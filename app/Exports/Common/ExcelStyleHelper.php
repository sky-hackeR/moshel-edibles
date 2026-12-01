<?php

namespace App\Exports\Common;

use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ExcelStyleHelper
{
    // Primary Brand Colors (Deep Navy & Forest Green / Slate)
    public const COLOR_PRIMARY_NAVY = '1E293B'; // Slate 800
    public const COLOR_HEADER_BG    = '0F172A'; // Slate 900
    public const COLOR_HEADER_TEXT  = 'FFFFFF';
    public const COLOR_ACCENT_BLUE  = '2563EB'; // Blue 600
    public const COLOR_ACCENT_GREEN = '059669'; // Emerald 600
    public const COLOR_WARNING_BG   = 'FEF3C7'; // Amber 100
    public const COLOR_WARNING_TEXT = '92400E'; // Amber 800
    public const COLOR_MUTED_BG     = 'F1F5F9'; // Slate 100
    public const COLOR_BORDER       = 'CBD5E1'; // Slate 300

    public static function applyHeaderStyle(Worksheet $sheet, string $cellRange, string $bgColor = self::COLOR_HEADER_BG, string $textColor = self::COLOR_HEADER_TEXT): void
    {
        $sheet->getStyle($cellRange)->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => $textColor],
                'size'  => 11,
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
    }

    public static function applyTitleBanner(Worksheet $sheet, string $cellRange, string $title, string $subtitle = ''): void
    {
        $sheet->mergeCells($cellRange);
        $startCell = explode(':', $cellRange)[0];
        
        $text = $title . ($subtitle ? " — " . $subtitle : '');
        $sheet->setCellValue($startCell, $text);

        $sheet->getStyle($cellRange)->applyFromArray([
            'font' => [
                'bold'  => true,
                'size'  => 14,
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
        $sheet->getRowDimension((int) preg_replace('/\D/', '', $startCell))->setRowHeight(32);
    }

    public static function applyInstructionBox(Worksheet $sheet, string $startCell, string $endCell, array $instructions): void
    {
        $startRow = (int) preg_replace('/\D/', '', $startCell);
        $col = preg_replace('/[0-9]/', '', $startCell);

        foreach ($instructions as $idx => $line) {
            $currentRow = $startRow + $idx;
            $sheet->setCellValue("{$col}{$currentRow}", $line);
            $sheet->getStyle("{$col}{$currentRow}")->getFont()->setSize(10);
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
