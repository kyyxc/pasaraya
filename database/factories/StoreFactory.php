<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company().' '.Str::upper(Str::random(4));

        return [
            'owner_id' => User::factory()->seller(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'description' => fake()->sentence(),
            'logo' => null,
            'phone' => fake()->phoneNumber(),
            'address' => fake()->address(),
            'latitude' => null,
            'longitude' => null,
            'status' => Store::STATUS_ACTIVE,
        ];
    }
}
