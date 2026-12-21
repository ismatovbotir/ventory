<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who runs a maintenance test at a branch: a connected service center, or the
 * company's own staff (service_link_id null). Without a row the center allowed
 * at the branch does it (App\Services\MaintenancePerformers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_performers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('maintenance_template_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignUlid('service_link_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained(); // who chose
            $table->timestamps();
            $table->unique(['holding_id', 'maintenance_template_id', 'branch_id'], 'maintenance_performers_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_performers');
    }
};
