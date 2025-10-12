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
        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('holding_id');
            $table->foreignId('category_id')->constrained();
            $table->string('uz');
            $table->string('ru')->nullable();
            $table->string('en')->nullable();
            $table->integer('rate')->nullable();

            $table->string('part_number')->nullable();
            $table->string('gtin')->nullable();
            $table->string('mark')->nullable();
            $table->foreignUuid('user_id')->constrained();


            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
