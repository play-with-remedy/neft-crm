<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (['Remedy' => '#a3e635', 'Жена' => '#facc15', 'Фиалка' => '#c026ff'] as $name => $color) {
                DB::table('users')->where('name', $name)->update(['name_color' => $color]);
            }
        });
    }

    public function down(): void
    {
        // Keep personal colors: users may have changed them after this migration.
    }
};
