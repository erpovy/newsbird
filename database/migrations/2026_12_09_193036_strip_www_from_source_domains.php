<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Sources added as "www.ornek.com" missed non-www article URLs and sitemap discovery; store the bare domain.
     * A domain whose bare form already exists as another source is left as is.
     */
    public function up(): void
    {
        foreach (DB::table('sources')->where('domain', 'like', 'www.%')->get(['id', 'domain']) as $source) {
            $bare = substr($source->domain, 4);

            if (! DB::table('sources')->where('domain', $bare)->exists()) {
                DB::table('sources')->where('id', $source->id)->update(['domain' => $bare]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The original "www." spelling isn't kept, and the bare domain works the same.
    }
};
