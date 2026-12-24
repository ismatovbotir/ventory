<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marketplace fees the super admin recorded: each one moves holdings.market_paid_until on. Never changed. */
    public function up(): void
    {
        Schema::create('market_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->unsignedTinyInteger('months');
            $table->decimal('amount', 14, 2); // UZS
            $table->date('paid_until'); // the new end of the paid period
            $table->string('comment')->nullable();
            $table->foreignUlid('user_id')->constrained(); // the super admin
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_payments');
    }
};
