<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The sellers a client chose: only they can send it sale documents. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the client
            $table->foreignUlid('seller_holding_id')->constrained('holdings');
            $table->foreignUlid('user_id')->constrained();
            $table->timestamps();
            $table->unique(['holding_id', 'seller_holding_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_links');
    }
};
