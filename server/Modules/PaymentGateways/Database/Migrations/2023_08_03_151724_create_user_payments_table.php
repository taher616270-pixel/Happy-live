<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('user_coin_payments', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id')->unsigned()->index();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->unsignedInteger('coin_id')->unsigned()->index();
            $table->foreign('coin_id')->references('id')->on('coins')->onDelete('cascade')->onUpdate('cascade');
            $table->string('reference_id')->nullable();
            $table->string('order_no')->nullable();
            // #208/#56: 'initial' inlined from Modules\Payment\Enums\UserPaymentStatus::INITIAL —
            // --migrate-first ships this module's Database/Migrations directory but not its
            // Enums, and a column default is a VALUE, not a reason to reach for the class.
            $table->string('status')->default('initial');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_coin_payments');
    }
};
