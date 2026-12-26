<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tin tức, sự kiện và thông báo rạp tự đăng; hiện ở trang chủ và trang "Tin tức & ưu đãi". */
return new class extends Migration
{
    public function up(): void
    {
        // Có máy đã tạo bảng này từ bản thử trước đó.
        if (Schema::hasTable('news_posts')) {
            return;
        }

        Schema::create('news_posts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('news');
            $table->string('title', 150);
            $table->string('summary', 300);
            $table->text('content');
            $table->string('image')->nullable();
            $table->date('event_starts_on')->nullable();
            $table->date('event_ends_on')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_visible')->default(true);
            $table->dateTime('published_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_visible', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_posts');
    }
};
