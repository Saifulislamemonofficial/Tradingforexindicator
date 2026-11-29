<?php

namespace App\Services\Sync;

/**
 * The outcome of checking one CSV row before anything is saved.
 */
final class CsvRowResult
{
    public const VALID = 'valid';

    public const DUPLICATE = 'duplicate';

    public const INVALID = 'invalid';

    /**
     * @param  list<string|null>  $cells
     * @param  array<string, mixed>|null  $data  parsed trade values (valid and duplicate rows)
     */
    public function __construct(
        public readonly int $rowNumber,
        public readonly string $status,
        public readonly array $cells,
        public readonly ?array $data = null,
        public readonly ?string $error = null,
    ) {}

    public function isValid(): bool
    {
        return $this->status === self::VALID;
    }
}
