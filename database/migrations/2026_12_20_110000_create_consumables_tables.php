<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consumables (module 04): thermal paper, ribbons, label rolls…, counted in
 * quantities, not serials.
 *
 * - units: system directory of units of measure (super admin).
 * - consumables: a company's items, with a type and size, a unit, minimum stock and the
 *   equipment category they fit (subcategories included).
 * - consumable_movements: append-only log; stock per warehouse is counted from it.
 *   Issuing to a branch (optionally for one device) counts as used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('uz');
            $table->string('ru');
            $table->string('en');
            $table->timestamps();
        });

        Schema::create('consumables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->string('name');
            // Type (Consumable::TYPES) and size: labels and price tags have width × height in mm and
            // pieces per roll; receipt paper and ribbons have width in mm and length in metres.
            $table->string('type', 12)->default('receipt');
            // Its category in the master list (a consumable category); the type follows it. Filled from the type when not given.
            $table->foreignId('consumable_category_id')->nullable()->constrained('categories');
            $table->decimal('width_mm', 6, 1)->nullable();
            $table->decimal('height_mm', 6, 1)->nullable(); // label, price tag
            $table->unsignedTinyInteger('columns')->default(1); // label: columns side by side without a gap (80 × 40 = 4 of 20 × 40)
            $table->string('mark', 12)->nullable(); // price tag: LabelTemplate::MARKS
            $table->unsignedTinyInteger('mark_mm')->nullable(); // price tag: width of the notch
            $table->unsignedInteger('per_roll')->nullable(); // label, price tag
            $table->decimal('length_m', 7, 1)->nullable(); // receipt paper, ribbon
            $table->foreignId('category_id')->nullable()->constrained(); // fits this equipment category; null = any device
            $table->foreignId('unit_id')->constrained();
            $table->string('sku')->nullable();
            $table->boolean('on_market')->default(false); // shown to other companies on the Marketplace
            $table->string('official_name')->nullable(); // the name in accounting documents and invoices
            // The company's own codes for this item, and the codes only a supplier (company type "seller") enters.
            $table->string('erp_code', 100)->nullable();
            $table->string('accounting_code', 100)->nullable();
            $table->string('class_code', 17)->nullable(); // MXIK / IKPU, Uzbek tax system: 17 digits
            $table->string('package_code', 20)->nullable(); // package code of the MXIK
            $table->decimal('min_stock', 12, 3)->nullable(); // low-stock alert below this total
            $table->foreignUlid('user_id')->nullable()->constrained();
            $table->timestamps();

            $table->unique(['holding_id', 'name']);
            $table->unique(['holding_id', 'erp_code']);
        });

        Schema::create('consumable_movements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('consumable_id')->constrained();
            $table->string('type', 12); // receive, transfer, issue, writeoff
            $table->decimal('quantity', 12, 3);
            $table->foreignUlid('from_warehouse_id')->nullable()->constrained('locations');
            $table->foreignUlid('to_warehouse_id')->nullable()->constrained('locations');
            $table->foreignUlid('branch_id')->nullable()->constrained('locations');
            $table->foreignUlid('asset_id')->nullable()->constrained(); // issued for this device
            $table->string('supplier')->nullable();
            $table->string('supplier_inn', 14)->nullable(); // INN (STIR)
            $table->string('invoice_number')->nullable();
            $table->text('comment')->nullable();
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumable_movements');
        Schema::dropIfExists('consumables');
        Schema::dropIfExists('units');
    }
};
