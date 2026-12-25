<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Physical units ("devices"), one row per serial number, with their
     * current status and place. History is in asset_movements.
     */
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('product_id')->constrained();
            $table->foreignUlid('parent_id')->nullable()->constrained('assets'); // the device a spare part is fitted in
            $table->string('serial')->nullable(); // optional: the system ULID identifies the unit
            $table->string('inventory_number');
            $table->string('erp_number', 100)->nullable(); // the company's ERP number, unique per company when given
            $table->string('label_token', 32)->nullable()->unique(); // QR label opens /d/{token}; a new token voids old labels
            // in_wh, faulty, installed, in_service, fitted, written_off, returned (App\Models\Asset)
            $table->string('status')->index();
            // Current place: a warehouse, a branch, or none (written off, returned, at a service center).
            $table->foreignUlid('warehouse_id')->nullable()->constrained('locations');
            $table->foreignUlid('branch_id')->nullable()->constrained('locations');
            $table->foreignUlid('area_id')->nullable()->constrained(); // area of the branch
            $table->foreignUlid('spot_id')->nullable()->constrained(); // spot inside the area

            // Installed base (module 03): only while the unit is at a branch.
            $table->foreignUlid('employee_id')->nullable()->constrained(); // responsible person at the branch
            $table->date('installed_at')->nullable();
            // Put into use: the first install date by itself, or typed on the device page. Depreciation starts the month after.
            $table->date('in_use_from')->nullable();
            $table->timestamp('verified_at')->nullable(); // last on-site check

            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_price', 15, 2)->nullable(); // UZS
            $table->date('warranty_until')->nullable();
            $table->string('supplier')->nullable();
            $table->string('supplier_inn', 14)->nullable(); // INN (STIR)
            $table->string('invoice_number')->nullable();

            $table->foreignUlid('user_id')->nullable()->constrained(); // who received it
            $table->timestamps();

            $table->unique(['holding_id', 'product_id', 'serial']);
            $table->unique(['holding_id', 'inventory_number']);
            $table->unique(['holding_id', 'erp_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
