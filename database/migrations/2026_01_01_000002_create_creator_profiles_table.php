<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('brand_name', 100)->default('LIVEARENA');
            $table->string('brand_subtitle', 100)->default('TOURNAMENTS');
            $table->string('handle', 80)->default('@livearena');
            $table->string('display_name', 120)->default('LiveArena Creator');
            $table->boolean('verified_badge')->default(true);
            $table->text('bio_en')->nullable();
            $table->text('bio_es')->nullable();
            $table->string('avatar_path')->nullable();
            $table->json('social_links')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_profiles');
    }
};
