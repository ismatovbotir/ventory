<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The public site (decided 2026-12-25): articles the super admin writes, the contact details shown on the
     * site, and messages guests send from the Contacts page.
     */
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('locale', 5); // uz | ru | en: an article is written in one language
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary', 500)->nullable();
            $table->text('body'); // plain text with light marks (App\Support\ArticleText), never HTML
            $table->string('cover')->nullable(); // public disk, articles/
            $table->timestamp('published_at')->nullable(); // null = draft
            $table->foreignUlid('user_id')->constrained();
            $table->timestamps();

            $table->index(['locale', 'published_at']);
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 100);
            $table->string('phone', 40);
            $table->string('email')->nullable();
            $table->text('message');
            $table->string('locale', 5);
            $table->timestamp('handled_at')->nullable();
            $table->foreignUlid('handled_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('articles');
    }
};
