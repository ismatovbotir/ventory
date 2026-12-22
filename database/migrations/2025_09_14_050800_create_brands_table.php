<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment brands (Zebra, CAS, Honeywell…): a system directory managed
     * by the super admin. Brand names are not translated.
     */
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('image')->nullable(); // logo, path on the "public" disk
            $table->timestamps();
        });

        // Which equipment categories a brand makes (super admin). A main category covers its subcategories.
        // A brand is offered only in its categories (decided 2026-12-22).
        Schema::create('brand_category', function (Blueprint $table) {
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->primary(['brand_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_category');
        Schema::dropIfExists('brands');
    }
};
