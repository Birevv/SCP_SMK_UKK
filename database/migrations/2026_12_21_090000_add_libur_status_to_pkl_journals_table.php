<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pkl_journals')) {
            return;
        }

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `pkl_journals` MODIFY COLUMN `status` ENUM('Hadir', 'Sakit', 'Izin', 'Libur') NOT NULL DEFAULT 'Hadir'");
            DB::statement('ALTER TABLE `pkl_journals` MODIFY COLUMN `activity_description` TEXT NULL');

            return;
        }

        Schema::table('pkl_journals', function (Blueprint $table) {
            $table->enum('status', ['Hadir', 'Sakit', 'Izin', 'Libur'])->default('Hadir')->change();
            $table->text('activity_description')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pkl_journals')) {
            return;
        }

        DB::table('pkl_journals')->where('status', 'Libur')->update(['status' => 'Izin']);
        DB::table('pkl_journals')->whereNull('activity_description')->update(['activity_description' => '']);

        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `pkl_journals` MODIFY COLUMN `status` ENUM('Hadir', 'Sakit', 'Izin') NOT NULL DEFAULT 'Hadir'");
            DB::statement('ALTER TABLE `pkl_journals` MODIFY COLUMN `activity_description` TEXT NOT NULL');

            return;
        }

        Schema::table('pkl_journals', function (Blueprint $table) {
            $table->enum('status', ['Hadir', 'Sakit', 'Izin'])->default('Hadir')->change();
            $table->text('activity_description')->nullable(false)->change();
        });
    }
};
