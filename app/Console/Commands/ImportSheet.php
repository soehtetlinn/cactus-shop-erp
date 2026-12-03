<?php

namespace App\Console\Commands;

use App\Importing\SheetImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Move the old Google Sheet (File → Download → .xlsx) into the ERP. */
#[Signature('shop:import-sheet {file : Path to the .xlsx export of the Google Sheet} {--dry-run : Check everything but save nothing}')]
#[Description('Import Products, Stock In and Orders from the old Google Sheet export (safe to run again)')]
class ImportSheet extends Command
{
    public function handle(SheetImporter $importer): int
    {
        $file = $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $result = $importer->run($file, (bool) $this->option('dry-run'));

        $this->table(['What', 'Count'], collect($result['stats'])->map(fn ($v, $k) => [str_replace('_', ' ', $k), $v])->values()->all());

        if ($result['unknown']) {
            $this->warn(count($result['unknown']).' unknown SKU(s) — add them to "Products" and run again:');
            $this->table(['SKU', 'Seen in'], collect($result['unknown'])->map(fn ($where, $sku) => [$sku, implode(', ', array_slice(array_unique($where), 0, 5))])->values()->all());
        }
        foreach ($result['errors'] as $error) {
            $this->error($error);
        }

        $this->info($result['dry_run'] ? 'Dry run: nothing was saved.' : 'Import finished.');

        return $result['errors'] && ! array_sum($result['stats']) ? self::FAILURE : self::SUCCESS;
    }
}
