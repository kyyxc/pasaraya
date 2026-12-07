<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->string('bank_name', 100);
            $table->text('account_number');
            $table->string('account_holder_name', 150);
            $table->string('verification_status', 30)->default('unverified');
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['seller_id', 'is_primary']);
        });

        Schema::create('seller_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('pending_balance')->default(0);
            $table->unsignedBigInteger('available_balance')->default(0);
            $table->unsignedBigInteger('total_earnings')->default(0);
            $table->unsignedBigInteger('total_withdrawn')->default(0);
            $table->timestamps();
        });

        Schema::create('seller_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payout_id')->nullable()->constrained('payout_requests')->nullOnDelete();
            $table->string('transaction_type', 40);
            $table->bigInteger('amount');
            $table->string('balance_type', 20);
            $table->string('description', 255);
            $table->string('reference_id', 180)->unique();
            $table->timestamps();
            $table->index(['seller_id', 'created_at']);
            $table->index(['seller_id', 'transaction_type', 'created_at']);
        });

        Schema::create('platform_commissions', function (Blueprint $table) {
            $table->id();
            $table->string('scope_type', 20)->default('global');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->unsignedInteger('rate_basis_points');
            $table->timestamp('effective_from')->useCurrent();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['scope_type', 'scope_id', 'effective_from']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('commission_base_amount')->default(0);
            $table->unsignedInteger('commission_rate_basis_points')->default(0);
            $table->unsignedBigInteger('platform_fee_amount')->default(0);
            $table->unsignedBigInteger('seller_amount')->default(0);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('commission_base_amount')->nullable();
            $table->unsignedInteger('commission_rate_basis_points')->nullable();
        });

        Schema::table('payout_requests', function (Blueprint $table) {
            $table->foreignId('bank_account_id')->nullable()->after('store_id')->constrained('seller_bank_accounts')->nullOnDelete();
            $table->text('account_number_snapshot')->nullable();
            $table->unsignedBigInteger('fee_amount')->default(0);
            $table->string('reference_id', 100)->nullable()->unique();
            $table->string('provider_reference', 150)->nullable();
            $table->timestamp('transferred_at')->nullable();
            $table->text('failure_reason')->nullable();
        });

        Schema::create('payout_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payout_id')->constrained('payout_requests')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('reference_id', 150)->nullable();
            $table->string('event_key', 128)->nullable()->unique();
            $table->text('message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['payout_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_logs');
        Schema::table('payout_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bank_account_id');
            $table->dropColumn(['account_number_snapshot', 'fee_amount', 'reference_id', 'provider_reference', 'transferred_at', 'failure_reason']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['commission_base_amount', 'commission_rate_basis_points']);
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['commission_base_amount', 'commission_rate_basis_points', 'platform_fee_amount', 'seller_amount']);
        });
        Schema::dropIfExists('platform_commissions');
        Schema::dropIfExists('seller_wallet_transactions');
        Schema::dropIfExists('seller_wallets');
        Schema::dropIfExists('seller_bank_accounts');
    }
};
