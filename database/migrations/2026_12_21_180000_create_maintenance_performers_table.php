<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who runs a maintenance type: outsourced under a service agreement, or in-house (App\Services\MaintenancePerformers).
 * branch_id null = the rule for every branch; a row with a branch is an exception. No agreement, or no row = in-house.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_performers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('maintenance_template_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained('locations')->cascadeOnDelete();
            $table->foreignUlid('service_agreement_id')->nullable()->constrained(); // a chosen agreement can't be deleted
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
