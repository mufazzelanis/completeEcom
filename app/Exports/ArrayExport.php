<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** A Report Center table as an .xlsx (first row = headings; text cells formula-safe). */
class ArrayExport implements FromArray, ShouldAutoSize, WithStyles
{
    public function __construct(private array $rows) {}

    public function array(): array
    {
        return array_map(fn ($row) => array_map(fn ($v) => is_string($v) ? \App\Support\ExcelSafe::cell($v) : $v, $row), $this->rows);
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
