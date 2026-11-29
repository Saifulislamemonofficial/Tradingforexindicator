<?php

namespace App\Services\Sync;

/**
 * How to read a CSV statement: which row holds the headers, which column
 * feeds which trade field, and how dates and numbers are written.
 */
final readonly class CsvImportOptions
{
    public const DATE_FORMATS = [
        'auto' => 'Automatic (2026.11.20 / 2026-11-20)',
        'd.m.Y' => 'Day.Month.Year (20.11.2026)',
        'd/m/Y' => 'Day/Month/Year (20/11/2026)',
        'm/d/Y' => 'Month/Day/Year (11/20/2026)',
    ];

    /**
     * @param  array<string, int|null>  $mapping  trade field => zero-based column index
     */
    public function __construct(
        public int $headerRow,
        public array $mapping,
        public int $utcOffsetSeconds = 0,
        public string $dateFormat = 'auto',
        public bool $decimalComma = false,
    ) {}

    public function column(string $field): ?int
    {
        $col = $this->mapping[$field] ?? null;

        return $col === null ? null : (int) $col;
    }
}
