<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('match_number');
            $table->unsignedSmallInteger('kills')->default(0);
            $table->unsignedTinyInteger('placement');
            $table->decimal('multiplier', 3, 1);
            $table->decimal('points', 8, 2);
            $table->timestamps();

            $table->unique(['team_id', 'match_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_results');
    }
};
