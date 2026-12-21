<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only history of every unit ("Movement log"): receive, transfer,
     * issue, return, write-off, back to supplier. Never updated or deleted.
     */
    public function up(): void
    {
        Schema::create('asset_movements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('asset_id')->constrained();
            $table->string('type')->index(); // App\Models\AssetMovement::TYPES
            $table->string('reason')->nullable(); // returns: working / faulty
            $table->foreignUlid('from_warehouse_id')->nullable()->constrained('locations');
            $table->foreignUlid('from_branch_id')->nullable()->constrained('locations');
            $table->foreignUlid('to_warehouse_id')->nullable()->constrained('locations');
            $table->foreignUlid('to_branch_id')->nullable()->constrained('locations');
            $table->foreignUlid('to_area_id')->nullable()->constrained('areas');
            $table->foreignUlid('to_spot_id')->nullable()->constrained('spots');
            $table->foreignUlid('to_employee_id')->nullable()->constrained('employees'); // responsible person after it
            $table->string('status_after');
            $table->text('comment')->nullable();
            $table->foreignUlid('user_id')->nullable()->constrained();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_movements');
    }
};
