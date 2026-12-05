<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workshops', function (Blueprint $table) {
            // Last service order number handed out; incremented with the workshop row locked.
            $table->unsignedInteger('last_service_order_number')->default(0);
        });

        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedInteger('number');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('vehicle_id');
            // The approved quote it came from; walk-in orders have none. One order per quote.
            $table->unsignedBigInteger('quote_id')->nullable()->unique();
            $table->foreignId('mechanic_id')->nullable()->constrained('users');
            $table->string('status', 16)->default('open');
            $table->unsignedInteger('mileage')->nullable();
            // What the customer reported at the counter.
            $table->text('complaint')->nullable();
            // Integer cents off the whole order: the share of the quote discount the approved lines carry.
            $table->bigInteger('discount')->default(0);
            $table->foreignId('opened_by')->nullable()->constrained('users');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['workshop_id', 'number']);
            $table->unique(['workshop_id', 'id']);
            $table->foreign(['workshop_id', 'customer_id'])->references(['workshop_id', 'id'])->on('customers');
            $table->foreign(['workshop_id', 'vehicle_id'])->references(['workshop_id', 'id'])->on('vehicles');
            $table->foreign(['workshop_id', 'quote_id'])->references(['workshop_id', 'id'])->on('quotes');
            $table->index(['workshop_id', 'status']);
            $table->index(['workshop_id', 'mechanic_id']);
        });

        Schema::create('service_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedBigInteger('service_order_id');
            $table->foreignId('quote_item_id')->nullable()->constrained();
            $table->string('kind', 10);
            $table->unsignedBigInteger('part_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            // Copied from the quote (or the catalog, on walk-in orders): what the customer agreed to pay.
            $table->string('description', 160);
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price');
            $table->bigInteger('discount')->default(0);
            $table->unsignedSmallInteger('position');
            // The stock exit of this line, once the parts left the shelf (see StockLedger::issue).
            $table->foreignId('stock_movement_id')->nullable()->unique()->constrained();
            $table->timestamps();

            $table->foreign(['workshop_id', 'service_order_id'])->references(['workshop_id', 'id'])->on('service_orders')->cascadeOnDelete();
            $table->foreign(['workshop_id', 'part_id'])->references(['workshop_id', 'id'])->on('parts');
            $table->foreign(['workshop_id', 'service_id'])->references(['workshop_id', 'id'])->on('services');
            $table->index(['service_order_id', 'position']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT service_orders_status_check CHECK (status IN ('open', 'in_progress', 'waiting_parts', 'ready', 'delivered'))");
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT service_orders_delivery_check CHECK ((status = 'delivered') = (delivered_at IS NOT NULL))");
        DB::statement('ALTER TABLE service_orders ADD CONSTRAINT service_orders_discount_check CHECK (discount >= 0)');
        DB::statement("ALTER TABLE service_order_items ADD CONSTRAINT service_order_items_kind_check CHECK (
            (kind = 'part' AND part_id IS NOT NULL AND service_id IS NULL)
            OR (kind = 'service' AND service_id IS NOT NULL AND part_id IS NULL AND stock_movement_id IS NULL)
        )");
        DB::statement('ALTER TABLE service_order_items ADD CONSTRAINT service_order_items_amounts_check CHECK (quantity > 0 AND unit_price >= 0 AND discount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_items');
        Schema::dropIfExists('service_orders');

        Schema::table('workshops', function (Blueprint $table) {
            $table->dropColumn('last_service_order_number');
        });
    }
};
