<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140)->unique();
            $table->string('title', 160);
            $table->string('game_label', 80)->default('BATTLE ROYALE');
            $table->string('mode', 20)->default('solo'); // solo, duo, trio, squad
            $table->unsignedTinyInteger('total_matches')->default(5);
            $table->unsignedTinyInteger('winning_spots')->default(3);
            $table->unsignedSmallInteger('max_slots')->nullable();
            $table->string('prize_pool', 80)->nullable();
            $table->string('banner_path')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->string('status', 30)->default('open')->index(); // open, in_progress, calculating, final
            $table->string('lobby_code', 64)->nullable();
            $table->timestamp('lobby_code_updated_at')->nullable();
            $table->string('discord_proof_url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournaments');
    }
};
