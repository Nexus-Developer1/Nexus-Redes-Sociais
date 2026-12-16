<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reels (16 dez): o vídeo 9:16 gerado a partir do post (PostRenderer::reel) e o id do Reel no Instagram. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('video_reel')->nullable()->after('imagem_story');
            $table->string('instagram_reel_id')->nullable()->after('instagram_story_id');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['video_reel', 'instagram_reel_id']);
        });
    }
};
