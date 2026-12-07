<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo seeders must not be run in production.');
        }

        DB::transaction(function (): void {
            $this->call([
                UserSeeder::class,
                MarketplaceSeeder::class,
                OrderWorkflowSeeder::class,
                SellerPayoutSeeder::class,
            ]);
        });
    }
}
