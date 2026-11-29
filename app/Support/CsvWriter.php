<?php

namespace App\Support;

/**
 * Writes Excel-friendly CSV: UTF-8 with BOM, comma separated, CRLF.
 * Text cells that start with = + - @ or a control character are prefixed
 * with an apostrophe so spreadsheet apps never run them as formulas
 * (CSV injection). Numbers are written as plain decimals.
 */
final class CsvWriter
{
    /** @var resource */
    private $handle;

    /**
     * @param  resource  $handle
     */
    public function __construct($handle, bool $bom = true)
    {
        $this->handle = $handle;
        if ($bom) {
            fwrite($this->handle, "\xEF\xBB\xBF");
        }
    }

    /**
     * @param  list<mixed>  $cells
     */
    public function row(array $cells): void
    {
        fputcsv($this->handle, array_map(self::cell(...), $cells), ',', '"', '', "\r\n");
    }

    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        $value = (string) $value;
        if (preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
