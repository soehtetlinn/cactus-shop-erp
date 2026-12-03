<?php

namespace App\Spreadsheets;

use App\Models\ImportLog;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Excel (.xlsx) and CSV import / export, without queues: runs straight away. */
class SpreadsheetService
{
    public const MAX_ERRORS_LOGGED = 30;

    public function export(Sheet $sheet, string $format = 'xlsx', ?Builder $query = null): BinaryFileResponse
    {
        $rows = [array_keys($sheet->exportColumns())];
        ($query ?? $sheet->query())->lazy(500)->each(function ($record) use ($sheet, &$rows) {
            $rows[] = $sheet->exportRow($record);
        });

        return $this->download($rows, $sheet->entity().'-'.now()->format('Ymd-His'), $format);
    }

    public function template(Sheet $sheet, string $format = 'xlsx'): BinaryFileResponse
    {
        $rows = [$sheet->templateHeaders()];
        if ($example = $sheet->templateExample()) {
            $rows[] = $example;
        }

        return $this->download($rows, $sheet->entity().'-template', $format);
    }

    /**
     * Import a file. Every row runs in its own transaction, so one bad row is skipped
     * (and logged) without losing the others.
     */
    public function import(Sheet $sheet, string $path, ?string $originalName = null): ImportLog
    {
        $extension = strtolower(pathinfo($originalName ?: $path, PATHINFO_EXTENSION));
        $reader = $extension === 'csv' || $extension === 'txt' ? new CsvReader : new XlsxReader;

        $imported = 0;
        $skipped = 0;
        $errors = [];

        $reader->open($path);
        try {
            foreach ($reader->getSheetIterator() as $worksheet) {
                $headers = null;
                $line = 0;
                foreach ($worksheet->getRowIterator() as $row) {
                    $line++;
                    $values = array_map(fn ($v) => $v instanceof DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v, $row->toArray());

                    if ($headers === null) {
                        $headers = array_map(fn ($h) => Str::snake(Str::lower(trim((string) $h))), $values);
                        // strip a UTF-8 BOM from the first header (CSV saved by Excel)
                        $headers[0] = ltrim($headers[0] ?? '', "\u{FEFF}");

                        continue;
                    }

                    if (collect($values)->filter(fn ($v) => trim((string) $v) !== '')->isEmpty()) {
                        continue; // blank row
                    }

                    $assoc = [];
                    foreach ($headers as $i => $header) {
                        if ($header !== '') {
                            $assoc[$header] = $values[$i] ?? null;
                        }
                    }

                    try {
                        DB::transaction(fn () => $sheet->importRow($assoc));
                        $imported++;
                    } catch (\Throwable $e) {
                        $skipped++;
                        if (count($errors) < self::MAX_ERRORS_LOGGED) {
                            $errors[] = "Row {$line}: ".Str::limit($e->getMessage(), 200);
                        }
                    }
                }

                break; // first worksheet only
            }
        } finally {
            $reader->close();
        }

        $sheet->afterImport();

        return ImportLog::create([
            'entity' => $sheet->entity(),
            'file_name' => $originalName ?: basename($path),
            'source' => 'Import',
            'rows_imported' => $imported,
            'rows_skipped' => $skipped,
            'status' => $skipped === 0 ? 'OK' : ($imported > 0 ? 'Partial' : 'Error'),
            'message' => $errors ? implode("\n", $errors) : null,
            'user_id' => auth()->id(),
        ]);
    }

    private function download(array $rows, string $baseName, string $format): BinaryFileResponse
    {
        $format = $format === 'csv' ? 'csv' : 'xlsx';
        $path = storage_path('app/private/exports/'.Str::uuid().'.'.$format);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(fn ($v) => $v instanceof DateTimeInterface ? $v->format('Y-m-d H:i') : $v, $row)));
        }
        $writer->close();

        return response()->download($path, "{$baseName}.{$format}")->deleteFileAfterSend();
    }
}
