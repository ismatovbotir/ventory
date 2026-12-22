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
        Schema::create('companies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();

            $table->string('name');
            $table->string('tax_id')->nullable(); // INN (STIR)
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->foreignId('region_id')->nullable()->constrained(); // system directory
            $table->foreignId('city_id')->nullable()->constrained();
            $table->string('district')->nullable(); // typed: the level below the city
            $table->json('location')->nullable(); // {"lat": .., "lng": ..}, read from map_url when it has them
            $table->string('map_url', 500)->nullable(); // Yandex Maps link (App\Support\MapLink)

            $table->string('brand')->nullable();
            $table->string('logo')->nullable(); // small PNG on the public disk (App\Support\Logo), shown on documents and offers
            $table->foreignUlid('user_id')->constrained();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
