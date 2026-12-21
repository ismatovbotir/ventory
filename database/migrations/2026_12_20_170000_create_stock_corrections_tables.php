<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Correction documents (CR-000001 per company), one type each: an opening
 * balance (the devices a company already has, at warehouses or branches) or a
 * write-off of missing devices. Draft -> posted like receipts: a draft keeps
 * its lines as JSON; posting writes the immutable lines with what changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_corrections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('type', 10); // opening | writeoff
            $table->string('status', 10)->default('draft'); // draft | posted
            $table->date('date');
            $table->string('comment', 1000)->nullable();
            $table->json('lines')->nullable(); // a draft's lines (no devices changed yet)
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['holding_id', 'number']);
        });

        Schema::create('stock_correction_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('correction_id')->constrained('stock_corrections')->cascadeOnDelete();
            $table->foreignUlid('asset_id')->constrained();
            $table->string('type', 10); // add | writeoff
            $table->json('changes')->nullable(); // field => [old, new]
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_correction_lines');
        Schema::dropIfExists('stock_corrections');
    }
};
