<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenders and offers between a retail chain and its suppliers (decided 2026-12-22).
     * A chain asks several connected suppliers for prices (TN-000001); each supplier answers with
     * an offer (OF-000001 per supplier) that has two prices per line, with VAT: one if the chain
     * takes all the lines it offered, one if it takes only some. The chain picks one supplier per
     * line; each chosen offer becomes a sale, and chosen services a service agreement.
     */
    public function up(): void
    {
        Schema::create('tenders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the chain that asks
            $table->unsignedInteger('number'); // TN-000001 per chain
            $table->string('status', 10); // draft | sent | closed
            $table->date('reply_by')->nullable();
            $table->text('comment')->nullable();
            $table->json('lines'); // models: key, name, category_id, brand_id, quantity
            $table->json('goods'); // consumables: key, name, consumable_category_id, quantity
            $table->json('services'); // service agreement lines: key, product_id (own model), model, quantity (installed devices), service, maintenance_template_id, label
            $table->date('service_from')->nullable(); // the agreement period, when services are asked
            $table->date('service_to')->nullable();
            $table->json('suppliers'); // holding ids it goes to (empty when open)
            $table->boolean('open')->default(false); // open tender: every approved supplier may answer
            $table->foreignUlid('user_id')->constrained();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['holding_id', 'number']);
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained(); // the supplier that answers
            $table->unsignedInteger('number'); // OF-000001 per supplier
            $table->foreignUlid('tender_id')->constrained();
            $table->foreignUlid('buyer_holding_id')->constrained('holdings');
            $table->string('status', 12); // requested | offered | declined | accepted | not_chosen
            $table->unsignedInteger('version')->default(0); // +1 each time it is sent: the chain picks from what it saw
            $table->json('request'); // the chain's request as sent: the supplier reads only this
            $table->json('lines')->nullable(); // line key => product_id, price_all, price_part, substitute
            $table->json('goods')->nullable(); // line key => consumable_id, price_all, price_part
            $table->json('services')->nullable(); // line key => price_all, price_part (UZS per device, each time it is done)
            $table->foreignUlid('service_agreement_id')->nullable()->constrained()->nullOnDelete(); // made when its services are chosen
            $table->json('snapshot')->nullable(); // the offered items as they were when sent
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('comment')->nullable();
            $table->json('chosen')->nullable(); // accepted: "p:key"/"g:key" => price per unit that applies
            $table->foreignUlid('user_id')->nullable()->constrained(); // who answered (supplier)
            $table->timestamp('sent_at')->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users'); // who picked (chain)
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('sale_id')->nullable()->constrained()->nullOnDelete(); // the sale made from it
            $table->timestamps();

            $table->unique(['holding_id', 'number']);
            $table->index(['buyer_holding_id', 'tender_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
        Schema::dropIfExists('tenders');
    }
};
