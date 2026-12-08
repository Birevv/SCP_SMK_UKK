<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Role::firstOrCreate(
            ['name' => 'Pembimbing Industri', 'guard_name' => 'web']
        );
    }

    public function down(): void
    {
        // Biarkan role tetap ada agar tidak merusak relasi user yang sudah dibuat
    }
};
