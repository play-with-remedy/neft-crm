<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('evening_types')->where('name', 'Городская мафия')->exists()) {
            DB::table('evening_types')->insert([
                'name' => 'Городская мафия',
                'description' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Keep the type: real evenings may already reference it.
    }
};
