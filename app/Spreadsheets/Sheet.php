<?php

namespace App\Spreadsheets;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One importable / exportable spreadsheet layout (xlsx or csv).
 * Headers are matched case-insensitively; spaces become underscores.
 */
abstract class Sheet
{
    /** Short name, used for file names and the import log, e.g. "variants". */
    abstract public function entity(): string;

    /** Column header => value for one exported record. */
    abstract public function exportColumns(): array;

    /** Records to export. */
    abstract public function query(): Builder;

    /** Import one row (keys are normalised headers). Throw \RuntimeException to skip it with a message. */
    abstract public function importRow(array $row): void;

    /** Headers of the import template, in order. */
    abstract public function templateHeaders(): array;

    /** One example row for the template. */
    public function templateExample(): array
    {
        return [];
    }

    /** Called once after all rows were imported. */
    public function afterImport(): void {}

    /** @return array<int, mixed> */
    public function exportRow(Model $record): array
    {
        return array_map(fn (callable $get) => $get($record), array_values($this->exportColumns()));
    }

    protected function required(array $row, string $key): string
    {
        $value = trim((string) ($row[$key] ?? ''));
        if ($value === '') {
            throw new \RuntimeException("missing {$key}");
        }

        return $value;
    }

    protected function number(array $row, string $key, ?float $default = null): ?float
    {
        $value = trim(str_replace([',', '฿', ' '], '', (string) ($row[$key] ?? '')));
        if ($value === '') {
            return $default;
        }
        if (! is_numeric($value)) {
            throw new \RuntimeException("{$key} is not a number: {$row[$key]}");
        }

        return (float) $value;
    }

    protected function bool(array $row, string $key, bool $default = true): bool
    {
        $value = strtolower(trim((string) ($row[$key] ?? '')));

        return $value === '' ? $default : in_array($value, ['1', 'yes', 'y', 'true', 'active', 'on'], true);
    }
}
