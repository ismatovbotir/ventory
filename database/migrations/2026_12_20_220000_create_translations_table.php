<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interface texts edited by the super admin. They override lang/{locale}.json
 * (App\Support\TranslationOverrides); the files stay the default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 5);
            $table->text('key'); // the English text, as in lang/*.json
            $table->char('key_hash', 40); // sha1 of the key: keeps the unique index short
            $table->text('value');
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['locale', 'key_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
