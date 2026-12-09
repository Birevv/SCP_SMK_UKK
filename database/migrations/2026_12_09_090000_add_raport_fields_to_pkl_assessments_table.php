<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pkl_assessments', function (Blueprint $table) {
            $table->string('instructor_name', 150)->nullable()->after('graded_by');
            $table->text('tp1_description')->nullable()->after('discipline_score');
            $table->text('tp2_description')->nullable()->after('teamwork_score');
            $table->text('tp3_description')->nullable()->after('initiative_score');
            $table->text('tp4_description')->nullable()->after('responsibility_score');
            $table->text('tp5_description')->nullable()->after('technical_score');
        });
    }

    public function down(): void
    {
        Schema::table('pkl_assessments', function (Blueprint $table) {
            $table->dropColumn([
                'instructor_name',
                'tp1_description',
                'tp2_description',
                'tp3_description',
                'tp4_description',
                'tp5_description',
            ]);
        });
    }
};
