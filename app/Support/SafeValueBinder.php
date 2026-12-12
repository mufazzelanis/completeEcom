<?php

namespace App\Support;

use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * Excel exports (reports) write customer-typed text — names, addresses, product names. The
 * default binder turns any text starting with "=" into a live formula, so a customer named
 * "=HYPERLINK(…)" would become a clickable/running formula in the admin's spreadsheet. Text
 * that starts like a formula is written as plain text instead; real numbers are untouched.
 */
class SafeValueBinder extends DefaultValueBinder
{
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value) && $value !== '' && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
