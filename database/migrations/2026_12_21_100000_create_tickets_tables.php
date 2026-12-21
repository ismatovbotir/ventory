<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tickets: requests inside a company (a device problem, consumables, new equipment), opened by
 * staff, a QR label or the Telegram bot and handled like a CRM: status, the person responsible,
 * and an append-only history of who did what.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('type', 20);                 // device | consumables | equipment
            $table->string('status', 20)->default('new'); // new | in_progress | waiting | done | rejected
            $table->string('priority', 10)->default('normal'); // low | normal | high
            $table->foreignUlid('branch_id')->constrained('locations');
            $table->foreignUlid('warehouse_id')->nullable()->constrained('locations')->nullOnDelete(); // the branch's serving warehouse when opened
            $table->foreignUlid('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignUlid('consumable_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 12, 2)->nullable();
            $table->text('description')->nullable();
            $table->string('source', 10)->default('web'); // web | qr | telegram
            $table->string('contact_name')->nullable();   // QR / bot: who asked
            $table->string('contact_phone', 30)->nullable();
            $table->foreignUlid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('service_request_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['holding_id', 'number']);
            $table->index(['holding_id', 'status']);
        });

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // created | taken | assigned | status | comment | issued | service
            $table->string('from')->nullable();
            $table->string('to')->nullable();
            $table->text('comment')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('tickets');
    }
};
