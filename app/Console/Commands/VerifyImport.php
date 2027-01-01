<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compares a restored target database with its source (PRD #390, issue #397):
 * per-table row counts plus an order-independent md5 checksum of each table's
 * common columns. Run after the restore and BEFORE app:purge-spam-users,
 * since the purge intentionally changes the counts.
 */
class VerifyImport extends Command
{
    protected $signature = 'app:verify-import {--source=mysql_source : Source connection name} {--target= : Target connection (default connection when omitted)} {--skip=features,sessions,cache,cache_locks,jobs,failed_jobs,pulse_entries,pulse_aggregates,pulse_values : Tables compared by existence only (volatile)}';

    protected $description = 'Compare row counts and checksums between the source and target databases.';

    public function handle(): int
    {
        $source = $this->option('source');
        $target = $this->option('target') ?: config('database.default');
        $skip = array_filter(explode(',', (string) $this->option('skip')));

        $sourceTables = Schema::connection($source)->getTables();
        $targetTables = Schema::connection($target)->getTables();
        $sourceTables = $this->tableNames($source, $sourceTables);
        $targetTables = $this->tableNames($target, $targetTables);

        $failures = 0;

        foreach (array_diff($sourceTables, $targetTables) as $table) {
            $this->error("MISSING in target: {$table}");
            $failures++;
        }

        foreach (array_intersect($sourceTables, $targetTables) as $table) {
            if (in_array($table, $skip, true)) {
                $this->line("skip  {$table} (volatile, existence only)");

                continue;
            }

            $sourceCount = DB::connection($source)->table($table)->count();
            $targetCount = DB::connection($target)->table($table)->count();
            if ($sourceCount !== $targetCount) {
                $this->error("COUNT MISMATCH {$table}: source {$sourceCount}, target {$targetCount}");
                $failures++;

                continue;
            }

            $columns = array_values(array_intersect(
                Schema::connection($source)->getColumnListing($table),
                Schema::connection($target)->getColumnListing($table),
            ));
            sort($columns);

            if ($this->checksum($source, $table, $columns) !== $this->checksum($target, $table, $columns)) {
                $this->error("CHECKSUM MISMATCH {$table} ({$sourceCount} rows)");
                $failures++;

                continue;
            }

            $this->line("ok    {$table} ({$sourceCount} rows)");
        }

        if (in_array('products', $sourceTables, true) && in_array('products', $targetTables, true)) {
            $failures += $this->verifyProducts($source, $target);
        }

        if ($failures > 0) {
            $this->error("Verification FAILED: {$failures} problem(s).");

            return self::FAILURE;
        }

        $this->info('Verification passed.');

        return self::SUCCESS;
    }

    /** Explicit per-product comparison of the Stripe identifiers. */
    private function verifyProducts(string $source, string $target): int
    {
        $fetch = fn (string $connection) => DB::connection($connection)->table('products')->orderBy('id')
            ->get(['id', 'stripe_product_id', 'stripe_price_id', 'stripe_annual_price_id'])
            ->mapWithKeys(fn ($p) => [$p->id => [$p->stripe_product_id, $p->stripe_price_id, $p->stripe_annual_price_id]]);

        $sourceProducts = $fetch($source);
        $targetProducts = $fetch($target);
        $failures = 0;

        foreach ($sourceProducts as $id => $ids) {
            if (($targetProducts[$id] ?? null) !== $ids) {
                $this->error("STRIPE ID MISMATCH product {$id}");
                $failures++;
            }
        }
        if ($failures === 0) {
            $this->line("ok    products Stripe ids ({$sourceProducts->count()} products)");
        }

        return $failures;
    }

    /** Table names of the connection's own database (MySQL lists every schema on the server). */
    private function tableNames(string $connection, array $tables): array
    {
        $database = DB::connection($connection)->getDatabaseName();
        $isMysql = DB::connection($connection)->getDriverName() === 'mysql';

        return array_values(array_unique(array_column(
            array_filter($tables, fn ($t) => ! $isMysql || ($t['schema'] ?? $database) === $database),
            'name',
        )));
    }

    private function checksum(string $connection, string $table, array $columns): string
    {
        $hashes = [];
        foreach (DB::connection($connection)->table($table)->select($columns)->cursor() as $row) {
            $values = [];
            foreach ($columns as $column) {
                $value = $row->{$column};
                $values[] = $value === null ? "\0NULL" : (string) $value;
            }
            $hashes[] = md5(implode("\x1f", $values));
        }
        sort($hashes);

        return md5(implode('', $hashes));
    }
}
