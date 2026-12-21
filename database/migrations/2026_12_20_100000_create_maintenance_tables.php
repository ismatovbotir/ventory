<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Periodic maintenance tests (module 09).
 *
 * - test_tools: system directory (super admin) of instruments used in tests,
 *   e.g. a reference weight set; calibration_months says how long a
 *   calibration certificate is valid (null = no certificate needed).
 * - tool_units: a company's own instruments with their certificates.
 * - maintenance_templates: global (holding_id null, super admin) or a
 *   company's own; interval in days and/or every N units of a counter.
 * - maintenance_steps: ordered checklist of a template.
 * - maintenance_reports / maintenance_results: immutable test results with
 *   a snapshot of the steps used.
 * - counter_readings: e.g. print head km per device.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_tools', function (Blueprint $table) {
            $table->id();
            $table->string('uz');
            $table->string('ru');
            $table->string('en');
            $table->unsignedSmallInteger('calibration_months')->nullable();
            $table->timestamps();
        });

        Schema::create('tool_units', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignId('test_tool_id')->constrained();
            $table->string('serial');
            $table->string('certificate_number')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('certificate')->nullable(); // uploaded scan, public disk
            $table->timestamps();

            $table->unique(['holding_id', 'test_tool_id', 'serial']);
        });

        Schema::create('maintenance_templates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->nullable()->constrained(); // null = global (super admin)
            $table->foreignUlid('source_id')->nullable()->constrained('maintenance_templates')->nullOnDelete(); // cloned from
            $table->string('uz');
            $table->string('ru');
            $table->string('en');
            $table->unsignedSmallInteger('interval_days')->nullable();
            $table->decimal('counter_every', 10, 2)->nullable(); // e.g. every 25 (km)
            $table->string('counter_unit', 20)->nullable();
            $table->text('reference')->nullable(); // standard or manufacturer guidance
            $table->boolean('is_active')->default(true);
            $table->foreignUlid('user_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('maintenance_template_category', function (Blueprint $table) {
            $table->foreignUlid('maintenance_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->primary(['maintenance_template_id', 'category_id']);
        });

        Schema::create('maintenance_template_product', function (Blueprint $table) {
            $table->foreignUlid('maintenance_template_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['maintenance_template_id', 'product_id']);
        });

        // Global templates a company switched off (or replaced by its own clone).
        Schema::create('maintenance_template_disabled', function (Blueprint $table) {
            $table->foreignUlid('maintenance_template_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete();
            $table->primary(['maintenance_template_id', 'holding_id']);
        });

        Schema::create('maintenance_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('maintenance_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('uz')->nullable();
            $table->string('ru')->nullable();
            $table->string('en')->nullable();
            $table->string('type', 10); // check, measure, count, photo, text
            $table->string('unit', 20)->nullable();
            $table->decimal('min', 12, 3)->nullable();
            $table->decimal('max', 12, 3)->nullable();
            $table->json('help')->nullable(); // how to do the step: {"uz","ru","en"}
            $table->boolean('is_counter')->default(false); // its value is the counter reading
            $table->foreignId('test_tool_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('maintenance_reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('asset_id')->constrained();
            $table->foreignUlid('maintenance_template_id')->nullable()->constrained()->nullOnDelete();
            $table->json('template'); // snapshot: names, interval, counter, steps
            $table->boolean('passed');
            $table->decimal('counter_value', 12, 2)->nullable();
            $table->foreignUlid('branch_id')->nullable()->constrained('locations');
            $table->string('branch_responsible')->nullable();
            $table->foreignUlid('user_id')->constrained(); // performer
            $table->string('performer_name');
            $table->foreignUlid('performer_holding_id')->nullable()->constrained('holdings'); // a service center, later
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('maintenance_results', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('maintenance_report_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->json('title'); // {"uz":..,"ru":..,"en":..}
            $table->string('type', 10);
            $table->string('unit', 20)->nullable();
            $table->decimal('min', 12, 3)->nullable();
            $table->decimal('max', 12, 3)->nullable();
            $table->string('value')->nullable();
            $table->boolean('passed')->nullable(); // null for photo / text
            $table->string('photo_id')->nullable(); // Telegram file_id (App\Services\TelegramMedia)
            $table->foreignUlid('tool_unit_id')->nullable()->constrained();
        });

        Schema::create('counter_readings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('asset_id')->constrained();
            $table->decimal('value', 12, 2);
            $table->boolean('is_reset')->default(false); // part replaced (e.g. new print head), counter starts again
            $table->foreignUlid('maintenance_report_id')->nullable()->constrained();
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['counter_readings', 'maintenance_results', 'maintenance_reports', 'maintenance_steps', 'maintenance_template_disabled',
            'maintenance_template_product', 'maintenance_template_category', 'maintenance_templates', 'tool_units', 'test_tools'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
