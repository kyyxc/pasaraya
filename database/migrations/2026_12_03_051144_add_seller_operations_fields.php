<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->text('seller_reply')->nullable();
            $table->timestamp('seller_replied_at')->nullable();
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->string('carrier', 100)->nullable();
            $table->string('tracking_number', 120)->nullable();
            $table->string('tracking_url', 2048)->nullable();
            $table->timestamp('shipped_at')->nullable();
        });

        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('seller_amount')->default(0);
            $table->string('balance_type', 20)->nullable();
            $table->text('reason');
            $table->string('status', 30)->default('requested');
            $table->string('processing_mode', 20)->nullable();
            $table->string('reference_id', 100)->unique();
            $table->string('provider_reference', 150)->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status']);
            $table->index(['payment_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('refund_requests');
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn(['carrier', 'tracking_number', 'tracking_url', 'shipped_at']);
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn(['seller_reply', 'seller_replied_at']);
        });
    }
};
