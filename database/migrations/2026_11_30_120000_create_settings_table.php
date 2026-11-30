<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        DB::table('settings')->insert([
            ['key' => 'marketplace_name', 'value' => 'Pasaraya', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'marketplace_email', 'value' => 'hello@pasaraya.id', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'marketplace_phone', 'value' => '+62 812-3456-7890', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'marketplace_logo', 'value' => '', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'commission_rate', 'value' => '5', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'umkm_commission_rate', 'value' => '3', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'tax_rate', 'value' => '0', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'currency', 'value' => 'IDR', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'payment_methods', 'value' => 'Transfer Bank, E-Wallet, COD', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'delivery_methods', 'value' => 'Delivery & Pickup', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'session_lifetime', 'value' => '30', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'two_factor', 'value' => '1', 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'role_permission', 'value' => 'buyer, seller, admin', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
