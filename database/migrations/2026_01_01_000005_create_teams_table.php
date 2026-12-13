<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coupon_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('team_name', 120);
            $table->json('player_ids');
            $table->string('session_token', 64)->unique();
            $table->boolean('is_kicked')->default(false)->index();
            $table->timestamp('kicked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
