<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The payment methods a charging agent offers to the users who buy from him (owner 2026-11-16): a free name and a picture he uploads, in the
 * order he sets. They belong to the agent alone; the panel's list of payment methods (payment_gateways) is another thing and is not read here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('f_payment_gateways__charge_agency_payment_methods')) {
            return;
        }

        Schema::create('f_payment_gateways__charge_agency_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agency_id')->index('pg_agency_methods_agency_idx');
            $table->string('name', 80);
            $table->string('image', 255);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    /** the agents' own rows are theirs: a rollback never drops them */
    public function down(): void
    {
    }
};
