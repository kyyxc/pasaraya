<?php

namespace Database\Seeders;

use App\Models\User;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo seeders must not be run in production.');
        }

        $faker = Factory::create('id_ID');
        $faker->seed(20261207);
        $password = Hash::make('password123');
        $joinedAt = now()->subMonths(5);

        $accounts = [
            [
                'email' => 'admin@pasaraya.local',
                'first_name' => 'Admin',
                'last_name' => 'Pasaraya',
                'phone' => '081200000001',
                'role' => User::ROLE_ADMIN,
                'is_staff' => true,
            ],
            [
                'email' => 'buyer@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000101',
                'role' => User::ROLE_BUYER,
                'is_staff' => false,
            ],
            [
                'email' => 'buyer2@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000102',
                'role' => User::ROLE_BUYER,
                'is_staff' => false,
            ],
            [
                'email' => 'buyer3@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000103',
                'role' => User::ROLE_BUYER,
                'is_staff' => false,
            ],
            [
                'email' => 'buyer4@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000104',
                'role' => User::ROLE_BUYER,
                'is_staff' => false,
            ],
            [
                'email' => 'seller@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000201',
                'role' => User::ROLE_SELLER,
                'is_staff' => false,
            ],
            [
                'email' => 'seller.batik@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000202',
                'role' => User::ROLE_SELLER,
                'is_staff' => false,
            ],
            [
                'email' => 'seller.kopi@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000203',
                'role' => User::ROLE_SELLER,
                'is_staff' => false,
            ],
            [
                'email' => 'seller.pending@pasaraya.local',
                'first_name' => $faker->firstName(),
                'last_name' => $faker->lastName(),
                'phone' => '081200000204',
                'role' => User::ROLE_SELLER,
                'is_staff' => false,
            ],
        ];

        DB::transaction(function () use ($accounts, $password, $joinedAt): void {
            foreach ($accounts as $account) {
                User::query()->firstOrCreate(
                    ['email' => $account['email']],
                    [
                        ...$account,
                        'password' => $password,
                        'is_active' => true,
                        'date_joined' => $joinedAt,
                        'updated_at' => $joinedAt,
                    ],
                );
            }
        });
    }
}
