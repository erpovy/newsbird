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
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('payment_method', 20)->default('iyzico')->after('status');
            // Bank transfers only: prepaid months, total due (kuruş) and the code the customer writes on the transfer.
            $table->unsignedTinyInteger('months')->nullable()->after('payment_method');
            $table->unsignedInteger('amount')->nullable()->after('months');
            $table->string('bank_reference', 20)->nullable()->unique()->after('amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropUnique(['bank_reference']);
            $table->dropColumn(['payment_method', 'months', 'amount', 'bank_reference']);
        });
    }
};
