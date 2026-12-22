<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One record from the client's request to the agreement: the client lists models and services, the
 * service center answers with prices, the client accepts. Rules: App\Services\ServiceAgreements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_agreements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the client
            $table->foreignUlid('service_link_id')->constrained();
            $table->foreignUlid('center_holding_id')->nullable()->constrained('holdings'); // null = a center outside Ventory
            $table->string('state', 10)->default('requested'); // requested, offered, accepted, declined (by the center), rejected (by the client)
            $table->unsignedInteger('version')->default(1); // grows with every step: nobody answers terms they haven't seen
            $table->string('number', 50)->nullable(); // the center's agreement number
            $table->date('starts_on'); // first what the client wishes, then what the center offers
            $table->date('ends_on'); // the last day
            $table->boolean('all_branches')->default(true);
            $table->string('comment', 1000)->nullable(); // the client's, with the request
            $table->string('note', 1000)->nullable(); // the center's, with the offer
            $table->string('reason', 1000)->nullable(); // why it was declined or rejected
            $table->timestamp('accepted_at')->nullable();
            $table->foreignUlid('replaces_id')->nullable()->constrained('service_agreements')->nullOnDelete(); // new terms for this agreement
            $table->foreignUlid('user_id')->constrained();
            $table->timestamps();

            $table->index(['holding_id', 'ends_on']);
            $table->index(['center_holding_id', 'ends_on']);
        });

        // Only when all_branches is off.
        Schema::create('service_agreement_branch', function (Blueprint $table) {
            $table->foreignUlid('service_agreement_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->constrained('locations')->cascadeOnDelete();
            $table->primary(['service_agreement_id', 'branch_id']);
        });

        Schema::create('service_agreement_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('service_agreement_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained()->nullOnDelete(); // the client's model
            $table->string('model'); // its name when requested: the center can't open the client's catalog
            $table->unsignedInteger('quantity'); // installed devices when requested
            $table->string('service', 12); // maintenance | repair
            $table->foreignUlid('maintenance_template_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('offered')->nullable(); // the center can do it; null = not answered yet
            $table->decimal('price', 14, 2)->nullable(); // UZS per device, each time the service is done
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_agreement_lines');
        Schema::dropIfExists('service_agreement_branch');
        Schema::dropIfExists('service_agreements');
    }
};
