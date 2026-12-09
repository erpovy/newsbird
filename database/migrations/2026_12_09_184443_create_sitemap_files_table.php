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
        Schema::create('sitemap_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->char('url_hash', 40)->unique();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->boolean('is_index')->default(false);
            $table->date('period')->nullable();
            $table->timestamp('lastmod')->nullable();
            $table->timestamp('crawled_at')->nullable()->index();
            $table->unsignedInteger('item_count')->default(0);
            $table->unsignedTinyInteger('failures')->default(0);
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sitemap_files');
    }
};
