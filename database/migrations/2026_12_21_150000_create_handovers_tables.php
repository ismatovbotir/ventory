<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Handover documents: devices given to a person at a branch, taken back to a warehouse, or
     * passed to another person. The devices move when it is saved or, if the company wants a badge
     * (holdings.handover_badge), when the person scans it; until then they are reserved.
     */
    public function up(): void
    {
        Schema::create('handovers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->unsignedInteger('number'); // HO-000001 per company
            $table->string('type', 10); // give | assign | return
            $table->string('status', 10); // waiting | confirmed | cancelled
            $table->boolean('badge')->default(false); // the company asked for a badge when this was made
            $table->foreignUlid('employee_id')->constrained(); // the receiver, or the person giving back
            $table->foreignUlid('warehouse_id')->nullable()->constrained('locations'); // give: from; return: to
            $table->foreignUlid('branch_id')->nullable()->constrained('locations');
            $table->foreignUlid('area_id')->nullable()->constrained(); // give, assign: where the devices will be
            $table->foreignUlid('spot_id')->nullable()->constrained();
            $table->text('comment')->nullable();
            $table->foreignUlid('user_id')->constrained(); // who made it
            $table->foreignUlid('confirmed_by')->nullable()->constrained('users'); // who saved it, or on whose screen the badge was scanned
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignUlid('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['holding_id', 'number']);
            $table->index(['holding_id', 'status']);
        });

        Schema::create('handover_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('handover_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('asset_id')->constrained();
            $table->foreignUlid('from_employee_id')->nullable()->constrained('employees'); // responsible before
            $table->boolean('faulty')->default(false); // return: goes to the warehouse as faulty

            $table->unique(['handover_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handover_items');
        Schema::dropIfExists('handovers');
    }
};
