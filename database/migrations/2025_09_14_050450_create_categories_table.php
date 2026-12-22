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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories'); // subcategory of
            $table->string('uz');
            $table->string('ru');
            $table->string('en');
            $table->integer('rate')->nullable(); // depreciation, % per year
            $table->string('image')->nullable(); // path on the "public" disk
            $table->string('icon')->nullable(); // name from the inventory icon set (App\Support\Icons)
            // Equipment of this category uses consumables (receipt paper, labels, ribbons);
            // only these are offered in the consumable form. DirectorySeeder ticks printing devices.
            $table->boolean('uses_consumables')->default(false);
            // A consumable category (Labels, Receipt paper…): its items are this type (Consumable::TYPES), which decides
            // their size fields; a subcategory takes its parent's. Null = an equipment category.
            $table->string('consumable_type', 12)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
