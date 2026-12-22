<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ratings of suppliers by retail chains (decided 2026-12-22): one per chain and supplier, only after the chain
     * accepted a sale from it; 1–5 stars and a comment, updated later; the supplier may reply. Every company that
     * sees the supplier sees them, with the chain's name.
     */
    public function up(): void
    {
        Schema::create('supplier_reviews', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('supplier_holding_id')->constrained('holdings');
            $table->foreignUlid('holding_id')->constrained(); // the chain that rates
            $table->unsignedTinyInteger('stars'); // 1..5
            $table->text('comment')->nullable();
            $table->text('reply')->nullable(); // the supplier's answer
            $table->timestamp('replied_at')->nullable();
            $table->foreignUlid('user_id')->constrained(); // who rated (chain)
            $table->timestamps();

            $table->unique(['supplier_holding_id', 'holding_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_reviews');
    }
};
