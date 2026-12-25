<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment models of a company's catalog ("Model catalog"), e.g.
     * "ATOL 30F": a (sub)category and brand from the system directories.
     * Physical units of a model are `assets`.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->string('name');
            $table->foreignId('category_id')->constrained();
            $table->foreignId('brand_id')->nullable()->constrained();
            $table->string('part_number')->nullable(); // manufacturer's article / SKU
            $table->string('gtin')->nullable();        // barcode of the model
            $table->string('official_name')->nullable(); // the name in accounting documents and invoices
            $table->text('description')->nullable(); // technical parameters, entered by suppliers and shown to their clients
            // The company's own codes for this item, and the codes only a supplier (company type "seller") enters.
            $table->string('erp_code', 100)->nullable();
            $table->string('accounting_code', 100)->nullable();
            $table->string('class_code', 17)->nullable(); // MXIK / IKPU, Uzbek tax system: 17 digits
            $table->string('package_code', 20)->nullable(); // package code of the MXIK

            // Spare parts (module 10) are catalog items of type "part"; their category is the
            // equipment category they fit, subcategories included.
            $table->string('type', 10)->default('equipment'); // equipment | part
            $table->decimal('price', 14, 2)->nullable(); // default cost of a replacement
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->boolean('resets_counter')->default(false); // e.g. a print head: replacing it restarts the km counter
            $table->unsignedInteger('min_stock')->nullable(); // low-stock warning for parts

            // Depreciation, % per year, for this model's devices; null = the category's rate (App\Services\Depreciation).
            $table->decimal('depreciation_rate', 5, 2)->nullable();

            $table->boolean('on_market')->default(false); // shown to other companies on the Marketplace

            $table->foreignUlid('user_id')->nullable()->constrained();
            $table->timestamps();

            $table->unique(['holding_id', 'name']);
            $table->unique(['holding_id', 'erp_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
