<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // Integer cents: what the labour costs the customer.
            $table->bigInteger('price');
            // Standard time, used to estimate how long a car stays in a bay.
            $table->unsignedInteger('standard_minutes');
            // Deactivated instead of deleted: quotes and service orders keep pointing at it.
            $table->boolean('active')->default(true);
            $table->timestamps();

            // Target of composite foreign keys from quote and service order items.
            $table->unique(['workshop_id', 'id']);
            $table->index(['workshop_id', 'active', 'name']);
        });

        Schema::create('parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained()->cascadeOnDelete();
            // Upper case, as printed on the box or chosen by the shop.
            $table->string('sku', 40);
            $table->string('name', 120);
            // Integer cents: what the shop pays (last purchase) and what it charges.
            $table->bigInteger('cost');
            $table->bigInteger('price');
            $table->string('unit', 2);
            $table->decimal('minimum_stock', 12, 3)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['workshop_id', 'sku']);
            $table->unique(['workshop_id', 'id']);
            $table->index(['workshop_id', 'active', 'name']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Two services with the same name only differing in case would confuse every quote.
            DB::statement('CREATE UNIQUE INDEX services_workshop_name_unique ON services (workshop_id, lower(name))');
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_price_check CHECK (price >= 0)');
            DB::statement('ALTER TABLE services ADD CONSTRAINT services_minutes_check CHECK (standard_minutes BETWEEN 1 AND 6000)');

            DB::statement("ALTER TABLE parts ADD CONSTRAINT parts_sku_check CHECK (sku ~ '^[A-Z0-9][A-Z0-9./-]*$')");
            DB::statement('ALTER TABLE parts ADD CONSTRAINT parts_money_check CHECK (cost >= 0 AND price >= 0)');
            DB::statement("ALTER TABLE parts ADD CONSTRAINT parts_unit_check CHECK (unit IN ('un', 'l', 'kg', 'm', 'jg'))");
            DB::statement("ALTER TABLE parts ADD CONSTRAINT parts_minimum_stock_check CHECK (minimum_stock >= 0 AND (unit IN ('l', 'kg', 'm') OR minimum_stock = trunc(minimum_stock)))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
        Schema::dropIfExists('services');
    }
};
