<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkl_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pkl_placement_id')->unique()->constrained('pkl_placements')->cascadeOnDelete();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('discipline_score')->default(0);
            $table->unsignedTinyInteger('teamwork_score')->default(0);
            $table->unsignedTinyInteger('initiative_score')->default(0);
            $table->unsignedTinyInteger('responsibility_score')->default(0);
            $table->unsignedTinyInteger('technical_score')->default(0);
            $table->decimal('final_score', 5, 2)->default(0);
            $table->string('predicate', 30)->nullable();
            $table->text('industry_notes')->nullable();
            $table->timestamp('assessed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkl_assessments');
    }
};
