<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consumable receipts: a delivery of consumables into a warehouse, its own document (CN-000001).
 * Draft → posted like device receipts; posting writes one "receive" movement per line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consumable_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 10)->default('draft'); // draft | posted
            $table->date('date');
            $table->foreignUlid('warehouse_id')->constrained('locations');
            $table->string('supplier_inn', 14)->nullable();
            $table->ulid('sale_id')->nullable()->index(); // the seller's document (sales.id) this receipt was made from; another company's record
            $table->string('invoice_number')->nullable();
            $table->string('comment', 1000)->nullable();
            $table->json('lines'); // consumable_id, quantity, price (per unit)
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['holding_id', 'number']);
        });

        // Added here because consumable_movements are created before consumable_receipts.
        Schema::table('consumable_movements', function (Blueprint $table) {
            $table->foreignUlid('consumable_receipt_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('consumable_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('consumable_receipt_id'));
        Schema::dropIfExists('consumable_receipts');
    }
};
