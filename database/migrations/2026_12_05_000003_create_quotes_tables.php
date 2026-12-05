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
            // Last quote number handed out; incremented with the workshop row locked, so numbers never repeat or skip.
            $table->unsignedInteger('last_quote_number')->default(0);
        });

        // Target of the composite foreign key from quotes.
        Schema::table('vehicles', function (Blueprint $table) {
            $table->unique(['workshop_id', 'id']);
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedInteger('number');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedInteger('mileage')->nullable();
            $table->date('valid_until');
            $table->string('status', 12)->default('draft');
            // Integer cents taken off the whole quote, after the line discounts.
            $table->bigInteger('discount')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['workshop_id', 'number']);
            $table->unique(['workshop_id', 'id']);
            $table->foreign(['workshop_id', 'customer_id'])->references(['workshop_id', 'id'])->on('customers');
            $table->foreign(['workshop_id', 'vehicle_id'])->references(['workshop_id', 'id'])->on('vehicles');
            $table->index(['workshop_id', 'status']);
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedBigInteger('quote_id');
            $table->string('kind', 10);
            $table->unsignedBigInteger('part_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            // Copied from the catalog when added: later price changes never rewrite a quote.
            $table->string('description', 160);
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price');
            $table->bigInteger('discount')->default(0);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->foreign(['workshop_id', 'quote_id'])->references(['workshop_id', 'id'])->on('quotes')->cascadeOnDelete();
            $table->foreign(['workshop_id', 'part_id'])->references(['workshop_id', 'id'])->on('parts');
            $table->foreign(['workshop_id', 'service_id'])->references(['workshop_id', 'id'])->on('services');
            $table->index(['quote_id', 'position']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_status_check CHECK (status IN ('draft', 'sent', 'approved', 'rejected'))");
            DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_discount_check CHECK (discount >= 0)');
            DB::statement("ALTER TABLE quote_items ADD CONSTRAINT quote_items_kind_check CHECK (
                (kind = 'part' AND part_id IS NOT NULL AND service_id IS NULL)
                OR (kind = 'service' AND service_id IS NOT NULL AND part_id IS NULL)
            )");
            DB::statement('ALTER TABLE quote_items ADD CONSTRAINT quote_items_amounts_check CHECK (quantity > 0 AND unit_price >= 0 AND discount >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');

        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropUnique(['workshop_id', 'id']);
        });

        Schema::table('workshops', function (Blueprint $table) {
            $table->dropColumn('last_quote_number');
        });
    }
};
