<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The charge agency tops its own balance up by a transfer the admin approves, and withdraws its balance through methods the admin sets in the
 * agency settings (owner 2026-11-18). A package may carry a discount (coins.discount_percent: the figure is the admin's, the price after it is
 * worked out when it is shown); the requests keep the figures the agent saw. Every table is new, the guards make a second run harmless, and
 * down() never drops a table that holds the agents' requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coins') && ! Schema::hasColumn('coins', 'discount_percent')) {
            Schema::table('coins', function (Blueprint $table) {
                $table->decimal('discount_percent', 5, 2)->nullable();
            });
        }

        if (! Schema::hasTable('f_payment_gateways__agency_topup_requests')) {
            Schema::create('f_payment_gateways__agency_topup_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('agency_id');
                $table->unsignedBigInteger('requester_id');
                $table->unsignedBigInteger('gateway_id');
                $table->unsignedBigInteger('coin_id');
                // what the agent saw when he asked: an edit of the package changes the next request, not this one
                $table->unsignedBigInteger('coins');
                $table->decimal('usd', 20, 4);
                $table->decimal('discount_percent', 5, 2)->nullable();
                $table->decimal('usd_due', 20, 4);
                $table->string('receipt_path', 255);
                $table->string('status', 10)->default('pending');
                $table->string('reject_reason', 255)->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->unsignedBigInteger('ledger_charge_id')->nullable();
                $table->string('idempotency_key', 80)->nullable();
                $table->timestamps();

                $table->index(['agency_id', 'status'], 'pg_topup_agency_status');
                $table->index(['status', 'id'], 'pg_topup_status_id');
                $table->unique('receipt_path', 'pg_topup_receipt_unique');
                $table->unique(['requester_id', 'idempotency_key'], 'pg_topup_requester_key');
            });
        }

        if (! Schema::hasTable('f_payment_gateways__agency_withdraw_methods')) {
            Schema::create('f_payment_gateways__agency_withdraw_methods', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->string('image', 255)->nullable();
                $table->decimal('fee_percent', 5, 2)->default(0);
                $table->decimal('min_amount', 20, 4)->default(0);
                $table->decimal('max_amount', 20, 4)->nullable();
                $table->text('instructions')->nullable();
                $table->boolean('status')->default(true);
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('f_payment_gateways__agency_withdraw_method_fields')) {
            Schema::create('f_payment_gateways__agency_withdraw_method_fields', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('method_id')->index('pg_wd_fields_method_idx');
                $table->string('name', 80);
                $table->string('type', 10)->default('text');
                $table->boolean('required')->default(true);
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('f_payment_gateways__agency_withdraw_requests')) {
            Schema::create('f_payment_gateways__agency_withdraw_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('agency_id');
                $table->unsignedBigInteger('requester_id');
                $table->unsignedBigInteger('method_id');
                $table->string('method_name', 80);
                $table->unsignedBigInteger('coins');
                $table->decimal('rate', 20, 6);
                $table->decimal('usd', 20, 4);
                $table->decimal('fee_percent', 5, 2)->default(0);
                $table->decimal('fee', 20, 4)->default(0);
                $table->decimal('net', 20, 4);
                $table->json('fields')->nullable();
                $table->string('status', 10)->default('pending');
                $table->string('reject_reason', 255)->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->string('idempotency_key', 80)->nullable();
                $table->unsignedBigInteger('legacy_request_id')->nullable();
                $table->timestamps();

                $table->index(['agency_id', 'status'], 'pg_wd_agency_status');
                $table->index(['status', 'id'], 'pg_wd_status_id');
                $table->unique(['requester_id', 'idempotency_key'], 'pg_wd_requester_key');
                $table->unique('legacy_request_id', 'pg_wd_legacy_unique');
            });
        }
    }

    /** the agents' requests and the admin's discounts are theirs: a rollback drops nothing */
    public function down(): void
    {
    }
};
