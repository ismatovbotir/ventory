<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sale documents between two companies on Ventory: a seller (holding_id) and its client
     * (buyer_holding_id). Accepting one creates and posts the client's
     * receipts, which keep its id (sale_id).
     */
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the seller
            $table->unsignedInteger('number'); // SL-000001 per seller
            $table->foreignUlid('buyer_holding_id')->nullable()->constrained('holdings'); // the company with this INN; empty only in a draft
            $table->string('buyer_inn', 14)->nullable();
            $table->string('status', 10); // draft | sent | accepted | rejected
            $table->unsignedInteger('version')->default(0); // +1 each time it is sent: the client accepts exactly what they saw
            $table->date('date');
            $table->string('invoice_number')->nullable(); // empty: the document's own code
            $table->date('warranty_until')->nullable();
            $table->text('comment')->nullable();
            $table->json('lines'); // devices: product_id, serial, price
            $table->json('goods'); // consumables: consumable_id, quantity, price
            $table->json('snapshot')->nullable(); // both companies and all items as they were when sent
            $table->foreignUlid('user_id')->constrained(); // who made it (seller)
            $table->timestamp('sent_at')->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users'); // who accepted or rejected (client)
            $table->timestamp('decided_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->json('mapping')->nullable(); // seller's item id => client's item id, reused for the next sale
            $table->timestamps();

            $table->unique(['holding_id', 'number']);
            $table->index(['buyer_holding_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
