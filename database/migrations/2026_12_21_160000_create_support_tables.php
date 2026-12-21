<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Requests from company users to the platform's super admin, each with its messages. */
    public function up(): void
    {
        Schema::create('support_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->unsignedInteger('number')->unique(); // SR-000001, one sequence for the platform
            $table->foreignUlid('user_id')->constrained(); // who wrote it
            $table->string('status', 10)->index(); // new | answered | closed
            $table->string('page', 500)->nullable(); // the page it was written from
            $table->timestamp('answered_at')->nullable(); // last reply of the super admin
            $table->timestamp('read_at')->nullable(); // when the author last opened it
            $table->timestamps();

            $table->index(['holding_id', 'user_id']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('support_request_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained();
            $table->boolean('from_admin')->default(false);
            $table->text('body');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_requests');
    }
};
