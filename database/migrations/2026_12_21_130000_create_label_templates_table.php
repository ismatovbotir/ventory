<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Label sizes (super admin directory): for printing device labels and for the sizes to pick in Consumables (labels, price tags, receipt paper). The per-device QR token is assets.label_token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 12)->default('label'); // label | price_tag | receipt | ribbon (Consumable types)
            $table->unsignedSmallInteger('width_mm');
            $table->unsignedSmallInteger('height_mm')->nullable(); // label, price tag
            $table->unsignedSmallInteger('length_m')->nullable(); // receipt paper, ribbon
            $table->unsignedTinyInteger('columns')->default(1); // labels side by side without a gap; width_mm is the whole row
            $table->string('mark', 12)->nullable(); // price tags: LabelTemplate::MARKS
            $table->unsignedTinyInteger('mark_mm')->nullable(); // width of the notch
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_templates');
    }
};
