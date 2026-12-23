<?php

namespace App\Services\Excel;

use App\Exceptions\UserFacingException;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads both the current product-scoped recipe workbook and the former
 * single-sheet template. All callers receive the same normalised row shape.
 */
class RecipeWorkbookReader
{
    public function read(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $legacySheet = $spreadsheet->getSheetByName('Data Entry');

        if ($legacySheet) {
            return $this->readLegacySheet($legacySheet);
        }

        $rows = [];
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $headerRow = $this->findFormulaHeaderRow($sheet);
            if ($headerRow === null) {
                continue;
            }

            $rows = array_merge($rows, $this->readProductSheet($sheet, $headerRow));
        }

        if (empty($rows) && !$this->hasProductFormulaSheet($spreadsheet->getAllSheets())) {
            throw new UserFacingException(
                'Invalid recipe workbook: no product formula worksheet was found. Please download a fresh Recipes workbook.'
            );
        }

        return $rows;
    }

    private function readLegacySheet(Worksheet $sheet): array
    {
        $rawRows = $sheet->toArray(null, true, true, true);
        if (empty($rawRows)) {
            return [];
        }

        $headerRow = array_key_first($rawRows);
        $headers = $this->headersFor($rawRows[$headerRow]);
        $this->assertLegacyHeaders($headers);
        unset($rawRows[$headerRow]);

        $rows = [];
        foreach ($rawRows as $excelRow => $rawRow) {
            $row = $this->normaliseRow($rawRow, $headers);
            if ($this->hasAnyValue($row)) {
                $row['_excel_row'] = (int) $excelRow;
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function readProductSheet(Worksheet $sheet, int $headerRow): array
    {
        $rawRows = $sheet->toArray(null, true, true, true);
        $headers = $this->headersFor($rawRows[$headerRow] ?? []);
        $productName = trim((string) ($sheet->getCell('B2')->getCalculatedValue() ?? ''));
        $recipeName = trim((string) ($sheet->getCell('B3')->getCalculatedValue() ?? ''));
        // The first product-scoped workbook put action/notes beside the recipe
        // name. Keep accepting it after moving the metadata into full-width
        // rows so existing downloads remain uploadable.
        $isYieldLayout = $headerRow >= 10;
        $isCurrentLayout = $headerRow >= 9;
        $standardYield = $isYieldLayout
            ? trim((string) ($sheet->getCell('B4')->getCalculatedValue() ?? ''))
            : '';
        $action = trim((string) ($sheet->getCell($isYieldLayout ? 'B6' : ($isCurrentLayout ? 'B5' : 'D3'))->getCalculatedValue() ?? ''));
        $notes = trim((string) ($sheet->getCell($isYieldLayout ? 'B7' : ($isCurrentLayout ? 'B6' : 'B4'))->getCalculatedValue() ?? ''));

        $rows = [];
        foreach ($rawRows as $excelRow => $rawRow) {
            if ((int) $excelRow <= $headerRow) {
                continue;
            }

            $row = $this->normaliseRow($rawRow, $headers);
            if (!$this->hasLineValue($row)) {
                continue;
            }

            $row['recipe_action'] = $action;
            $row['product_name'] = $productName;
            $row['recipe_name'] = $recipeName;
            $row['recipe_notes'] = $notes;
            $row['standard_batch_yield'] = $standardYield;
            $row['_excel_row'] = (int) $excelRow;
            $row['_excel_sheet'] = $sheet->getTitle();
            $row['_excel_ref'] = $sheet->getTitle() . '!' . $excelRow;
            $rows[] = $row;
        }

        return $rows;
    }

    private function findFormulaHeaderRow(Worksheet $sheet): ?int
    {
        $highest = min(15, max(1, $sheet->getHighestDataRow()));
        for ($row = 1; $row <= $highest; $row++) {
            $range = $sheet->rangeToArray("A{$row}:K{$row}", null, true, true, true);
            $headers = array_values($this->headersFor(array_values($range)[0] ?? []));
            if (in_array('ingredient_name', $headers, true)
                && in_array('recipe_unit', $headers, true)
                && in_array('quantity', $headers, true)
                && in_array('product_internal_id', $headers, true)) {
                return $row;
            }
        }

        return null;
    }

    private function hasProductFormulaSheet(array $sheets): bool
    {
        foreach ($sheets as $sheet) {
            if ($this->findFormulaHeaderRow($sheet) !== null) {
                return true;
            }
        }

        return false;
    }

    private function headersFor(array $headerRow): array
    {
        $headers = [];
        foreach ($headerRow as $column => $heading) {
            $key = Str::slug(trim((string) $heading), '_');
            if ($key !== '') {
                $headers[$column] = $key;
            }
        }

        return $headers;
    }

    private function normaliseRow(array $rawRow, array $headers): array
    {
        $row = [];
        foreach ($headers as $column => $key) {
            $row[$key] = trim((string) ($rawRow[$column] ?? ''));
        }

        return $row;
    }

    private function hasAnyValue(array $row): bool
    {
        return collect($row)->contains(fn ($value) => $value !== '');
    }

    private function hasLineValue(array $row): bool
    {
        return trim((string) ($row['ingredient_name'] ?? '')) !== ''
            || trim((string) ($row['recipe_unit'] ?? '')) !== ''
            || trim((string) ($row['quantity'] ?? '')) !== '';
    }

    private function assertLegacyHeaders(array $headers): void
    {
        $required = ['recipe_action', 'product_name', 'recipe_name', 'ingredient_name', 'recipe_unit', 'quantity'];
        foreach ($required as $header) {
            if (!in_array($header, $headers, true)) {
                throw new UserFacingException(
                    'Invalid recipe workbook: required column ' . $header . ' was not found. Please download a fresh Recipes workbook.'
                );
            }
        }
    }
}
