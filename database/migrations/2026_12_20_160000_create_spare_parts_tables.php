<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spare parts (module 10) are catalog items of type "part" (products.type,
 * price, warranty_months, resets_counter, min_stock): their units are assets
 * like any device (receipts, corrections, labels). A part fitted in a device
 * has status "fitted" and assets.parent_id = the device. Replacements on
 * devices are recorded here (immutable). service_links.parts: the center may
 * use the chain's spare parts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_replacements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete(); // the device's company
            $table->foreignUlid('asset_id')->constrained(); // the device
            $table->foreignUlid('part_product_id')->nullable()->constrained('products');
            $table->string('part_name');
            $table->string('part_number', 100)->nullable();
            $table->foreignUlid('new_part_id')->nullable()->constrained('assets');
            $table->string('new_serial', 100)->nullable();
            $table->string('old_serial', 100)->nullable();
            $table->foreignUlid('old_part_id')->nullable()->constrained('assets');
            $table->string('removed', 12)->nullable(); // faulty | scrapped
            $table->string('reason', 12); // wear | failure | test | upgrade
            $table->foreignUlid('performer_holding_id')->nullable()->constrained('holdings'); // a service center
            $table->foreignUlid('service_request_id')->nullable()->constrained();
            $table->foreignUlid('maintenance_report_id')->nullable()->constrained();
            $table->decimal('cost', 14, 2)->nullable();
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->date('warranty_until')->nullable();
            $table->date('replaced_at');
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('created_at')->nullable();
            $table->index(['holding_id', 'warranty_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_replacements');
    }
};
