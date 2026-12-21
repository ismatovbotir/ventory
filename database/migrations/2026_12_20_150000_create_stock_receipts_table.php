<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Receipt documents: one per delivery, numbered per company. Each received
 * device (one line of the document) points to its receipt.
 *
 * Receipts are drafts until posted. A draft keeps its lines in `lines` (no
 * devices yet); posting creates the devices and empties it. A posted receipt
 * can't be edited; it can go back to draft while its devices are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 10)->default('draft'); // draft | posted
            $table->date('date');
            $table->foreignUlid('warehouse_id')->constrained('locations');
            $table->string('supplier_inn', 14)->nullable();
            $table->ulid('sale_id')->nullable()->index(); // the seller's document (sales.id) this receipt was made from; another company's record
            $table->string('invoice_number')->nullable();
            $table->date('warranty_until')->nullable();
            $table->string('comment', 1000)->nullable();
            $table->json('lines')->nullable(); // draft lines: product_id, id, inventory, serial, price
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['holding_id', 'number']);
        });

        // Added here because assets are created before stock_receipts.
        Schema::table('assets', function (Blueprint $table) {
            $table->foreignUlid('receipt_id')->nullable()->after('holding_id')->constrained('stock_receipts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_id');
        });
        Schema::dropIfExists('stock_receipts');
    }
};
