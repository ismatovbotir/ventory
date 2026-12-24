<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('holdings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name')->default('My Holding');
            $table->json('types'); // one or more of: retail, service, seller (config/ventory.php)
            $table->string('status')->default('draft'); // draft, pending, active, rejected
            $table->unsignedInteger('inventory_seq')->default(0); // last auto inventory number (INV-000001…)
            $table->boolean('handover_badge')->default(false); // handovers wait for the person's badge; off = done when saved
            $table->boolean('hidden')->default(false); // other companies don't find it in the lists; existing partners still work with it
            $table->string('telegram_group_id', 32)->nullable(); // the team's Telegram group
            // Marketplace (App\Services\Marketplace): free for the first months from the first listed item, then paid per month.
            $table->date('market_from')->nullable();
            $table->date('market_paid_until')->nullable();
            $table->json('telegram_alerts')->nullable(); // message type => recipients (App\Services\CompanyAlerts); null = the owner gets all
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('holdings');
    }
};
