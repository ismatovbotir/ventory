<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory counts (IC-000001 per company), one location each. Starting one
 * writes a row for every device that should be there; scanning marks it or adds
 * a row for a device from elsewhere or an unknown code. Finishing fixes the
 * results (App\Services\StocktakeService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktakes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignUlid('location_id')->constrained(); // a warehouse or a branch
            $table->string('status', 10)->default('counting'); // counting | review | finished
            $table->date('date');
            $table->string('comment', 1000)->nullable();
            $table->foreignUlid('user_id')->constrained(); // who started it
            $table->timestamp('submitted_at')->nullable();
            $table->foreignUlid('finished_by')->nullable()->constrained('users');
            $table->timestamp('finished_at')->nullable();
            $table->foreignUlid('correction_id')->nullable()->constrained('stock_corrections')->nullOnDelete(); // draft write-off of the missing devices
            $table->timestamps();
            $table->unique(['holding_id', 'number']);
        });

        Schema::create('stocktake_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('stocktake_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('asset_id')->nullable()->constrained(); // null: unknown code
            $table->string('code', 100)->nullable(); // what was scanned
            $table->boolean('expected')->default(false); // was registered here when the count started
            $table->timestamp('scanned_at')->nullable();
            $table->foreignUlid('user_id')->nullable()->constrained(); // who scanned it
            $table->foreignUlid('area_id')->nullable()->constrained()->nullOnDelete(); // where in the branch it was seen
            $table->foreignUlid('spot_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 10)->nullable(); // set when finished: StocktakeItem::RESULTS
            $table->string('place')->nullable(); // where it was registered when finished
            $table->unique(['stocktake_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_items');
        Schema::dropIfExists('stocktakes');
    }
};
