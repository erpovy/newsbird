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
        Schema::table('sources', function (Blueprint $table) {
            $table->timestamp('feed_ok_at')->nullable()->after('feed_url');
            $table->unsignedInteger('feed_failures')->default(0)->after('feed_ok_at');
            $table->string('feed_error')->nullable()->after('feed_failures');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->dropColumn(['feed_ok_at', 'feed_failures', 'feed_error']);
        });
    }
};
