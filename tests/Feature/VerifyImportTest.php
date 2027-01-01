<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VerifyImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'mysql') {
            // Compare like with like (MySQL to MySQL) when the suite runs on MySQL.
            DB::statement('CREATE DATABASE IF NOT EXISTS app_test_source');
            config(['database.connections.verify_source' => array_merge(
                config('database.connections.mysql'),
                ['database' => 'app_test_source'],
            )]);
            Artisan::call('migrate:fresh', ['--database' => 'verify_source', '--force' => true]);
        } else {
            config(['database.connections.verify_source' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ]]);
            Artisan::call('migrate', ['--database' => 'verify_source', '--force' => true]);
        }
    }

    private function seedBoth(): void
    {
        $product = [
            'id' => 1, 'name' => 'Mage', 'price' => 5, 'isSubscription' => 0, 'annual_price' => 0,
            'stripe_product_id' => 'prod_1', 'stripe_price_id' => 'price_1', 'stripe_annual_price_id' => null,
            'architect_credits' => 1, 'study_credits' => 1,
        ];
        $user = ['id' => 1, 'name' => 'A', 'email' => 'a@example.test', 'password' => 'x', 'isAdmin' => 0];
        foreach ([null, 'verify_source'] as $connection) {
            DB::connection($connection)->table('products')->insert($product);
            DB::connection($connection)->table('users')->insert($user);
        }
    }

    public function test_matching_databases_pass(): void
    {
        $this->seedBoth();

        $this->artisan('app:verify-import', ['--source' => 'verify_source'])
            ->expectsOutputToContain('Verification passed')
            ->assertExitCode(0);
    }

    public function test_row_count_mismatch_is_detected(): void
    {
        $this->seedBoth();
        DB::table('users')->insert(['id' => 2, 'name' => 'B', 'email' => 'b@example.test', 'password' => 'x', 'isAdmin' => 0]);

        $this->artisan('app:verify-import', ['--source' => 'verify_source'])
            ->expectsOutputToContain('COUNT MISMATCH users')
            ->assertExitCode(1);
    }

    public function test_changed_stripe_id_is_detected(): void
    {
        $this->seedBoth();
        DB::table('products')->where('id', 1)->update(['stripe_price_id' => 'price_other']);

        $this->artisan('app:verify-import', ['--source' => 'verify_source'])
            ->expectsOutputToContain('STRIPE ID MISMATCH product 1')
            ->assertExitCode(1);
    }

    public function test_changed_cell_with_same_counts_is_detected(): void
    {
        $this->seedBoth();
        DB::table('users')->where('id', 1)->update(['name' => 'Changed']);

        $this->artisan('app:verify-import', ['--source' => 'verify_source'])
            ->expectsOutputToContain('CHECKSUM MISMATCH users')
            ->assertExitCode(1);
    }
}
