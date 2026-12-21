<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service centers and repair requests (module 05).
 *
 * - service_profiles / service_regions / service_coverage: what a service
 *   center (holding of type "service") offers: hours, regions served, and the
 *   equipment it repairs (category, optionally one brand). The super admin
 *   checks each coverage item and gives it a support level.
 * - service_links: a chain's connection with a center on Ventory (requested by
 *   the chain, accepted by the center) or an outside center the chain tracks
 *   itself. Optionally the center may run maintenance tests at chosen branches.
 * - service_requests / service_request_events: repairs and their full history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_profiles', function (Blueprint $table) {
            $table->foreignUlid('holding_id')->primary()->constrained();
            $table->string('hours')->nullable(); // "Mon–Sat 9:00–18:00"
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('service_regions', function (Blueprint $table) {
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete();
            $table->foreignId('region_id')->constrained()->cascadeOnDelete();
            $table->primary(['holding_id', 'region_id']);
        });

        Schema::create('service_coverage', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the service center
            $table->foreignId('category_id')->constrained();
            $table->foreignId('brand_id')->nullable()->constrained(); // null = every brand
            $table->string('level', 12)->default('declared'); // declared, basic, certified, authorized, rejected
            $table->text('note')->nullable(); // super admin's note
            $table->foreignUlid('checked_by')->nullable()->constrained('users');
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('service_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the chain
            $table->foreignUlid('center_holding_id')->nullable()->constrained('holdings'); // null = outside center
            $table->string('name')->nullable(); // outside center
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('status', 10); // pending, active, declined, ended
            $table->boolean('maintenance')->default(false); // center may run maintenance tests
            $table->boolean('parts')->default(false); // the center may use the chain's spare parts
            $table->foreignUlid('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('service_link_branch', function (Blueprint $table) {
            $table->foreignUlid('service_link_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->constrained('locations')->cascadeOnDelete();
            $table->primary(['service_link_id', 'branch_id']);
        });

        Schema::create('service_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the chain
            $table->unsignedInteger('number'); // per chain: SR-000001
            $table->foreignUlid('service_link_id')->constrained();
            $table->foreignUlid('center_holding_id')->nullable()->constrained('holdings');
            $table->foreignUlid('asset_id')->constrained();
            $table->text('fault');
            $table->boolean('is_warranty')->default(false);
            $table->string('status', 14)->index();
            $table->decimal('quote_amount', 15, 2)->nullable();
            $table->text('quote_note')->nullable();
            $table->string('quote_status', 10)->nullable(); // pending, approved, declined
            $table->text('repair_note')->nullable();
            $table->json('parts')->nullable(); // [{name, qty, serial}] until module 10
            // Where the device was before it left, to offer it back on return.
            $table->foreignUlid('from_warehouse_id')->nullable()->constrained('locations');
            $table->foreignUlid('from_branch_id')->nullable()->constrained('locations');
            $table->foreignUlid('from_spot_id')->nullable()->constrained('spots');
            $table->foreignUlid('from_employee_id')->nullable()->constrained('employees');
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();

            $table->unique(['holding_id', 'number']);
        });

        Schema::create('service_request_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('service_request_id')->constrained()->cascadeOnDelete();
            $table->string('type', 14); // status, quote, quote_approved, quote_declined, comment
            $table->string('status', 14)->nullable(); // status after the event
            $table->text('comment')->nullable();
            $table->json('data')->nullable();
            $table->foreignUlid('user_id')->constrained();
            $table->foreignUlid('actor_holding_id')->constrained('holdings'); // chain or center
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['service_request_events', 'service_requests', 'service_link_branch', 'service_links', 'service_coverage', 'service_regions', 'service_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
