<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Branches of a company (stores, offices, service points). A branch sits
     * in a region and city from the system directories; the region is how
     * chains group their branches ("Regions and branches").
     */
    public function up(): void
    {
        // A company's places, one table: warehouses and branches (type). App\Models\Warehouse and
        // App\Models\Branch are views of it (Location + type scope), so other tables keep
        // warehouse_id / branch_id columns that point here.
        Schema::create('locations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->string('type', 10); // warehouse | branch
            $table->string('name');
            $table->foreignId('region_id')->constrained();
            $table->foreignId('city_id')->nullable()->constrained();
            $table->string('district')->nullable(); // typed: the level below the city
            $table->string('address')->nullable();
            $table->json('location')->nullable(); // {"lat": .., "lng": ..}, read from map_url when it has them
            $table->string('map_url', 500)->nullable(); // Yandex Maps link (App\Support\MapLink)
            $table->foreignUlid('user_id')->nullable()->constrained(); // warehouses: responsible person, needs a login (tickets go to them); branches: see areas
            // Warehouses
            $table->decimal('area', 10, 2)->nullable(); // m²
            $table->boolean('is_central')->default(false); // created on approval; the default serving warehouse
            $table->foreignUlid('branch_id')->nullable()->constrained('locations')->nullOnDelete(); // a store room inside a branch
            // Branches
            $table->foreignUlid('warehouse_id')->nullable()->constrained('locations'); // the warehouse that serves it (required in the app)
            $table->timestamps();

            $table->index(['holding_id', 'type']);
            $table->unique(['holding_id', 'type', 'name']);
        });

        // The company's people. Every user has one; others (cashiers, guards) have no login.
        Schema::create('employees', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('user_id')->nullable()->unique()->constrained(); // the login, when they have one
            $table->foreignUlid('location_id')->nullable()->constrained()->nullOnDelete(); // where they work
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('badge_code', 40); // printed on the badge (QR and barcode); scanned to confirm a handover
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();

            $table->unique(['holding_id', 'badge_code']);
        });

        // Areas of a branch: "Main" is created with the branch; finance, management, security… are added.
        Schema::create('areas', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('branch_id')->constrained('locations')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('size', 10, 2)->nullable(); // m²
            $table->foreignUlid('employee_id')->nullable()->constrained(); // responsible; the main area's is the branch's
            $table->boolean('is_main')->default(false);
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
        });

        // Spots inside an area: checkout lanes, rooms, desks ("Kassa 3", "Back office").
        Schema::create('spots', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('holding_id')->constrained();
            $table->foreignUlid('branch_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignUlid('area_id')->constrained()->cascadeOnDelete(); // default: the branch's main area
            $table->string('name');
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
        });

        // Regional managers and the regions they look after.
        Schema::create('region_user', function (Blueprint $table) {
            $table->foreignId('region_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['region_id', 'user_id']);
        });

        // Branch staff and the branches they work in.
        Schema::create('branch_user', function (Blueprint $table) {
            $table->foreignUlid('branch_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['branch_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
        Schema::dropIfExists('region_user');
        Schema::dropIfExists('spots');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('locations');
    }
};
