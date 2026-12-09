<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each team member picks which shared trackers email them, so the single
     * email_notifications flag becomes a list of recipients.
     */
    public function up(): void
    {
        Schema::create('tracker_recipients', function (Blueprint $table) {
            $table->foreignId('tracker_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['tracker_id', 'user_id']);
        });

        DB::table('tracker_recipients')->insertUsing(
            ['tracker_id', 'user_id'],
            DB::table('trackers')->where('email_notifications', true)->select('id', 'user_id'),
        );

        Schema::table('trackers', function (Blueprint $table) {
            $table->dropColumn('email_notifications');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trackers', function (Blueprint $table) {
            $table->boolean('email_notifications')->default(true);
        });

        DB::table('trackers')
            ->whereNotIn('id', DB::table('tracker_recipients')->whereColumn('tracker_recipients.user_id', 'trackers.user_id')->select('tracker_id'))
            ->update(['email_notifications' => false]);

        Schema::dropIfExists('tracker_recipients');
    }
};
