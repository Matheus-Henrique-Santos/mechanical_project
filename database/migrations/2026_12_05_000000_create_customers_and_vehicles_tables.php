<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('name', 120);
            // CPF (11 digits) or CNPJ (14 characters), normalized; optional for walk-in customers.
            $table->string('document', 14)->nullable();
            $table->string('phone', 11)->nullable();
            $table->string('email', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['workshop_id', 'document']);
            // Target of the composite foreign key below: a vehicle can only point at a customer of its own workshop.
            $table->unique(['workshop_id', 'id']);
            $table->index(['workshop_id', 'name']);
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            // As typed (old or Mercosul spelling), normalized.
            $table->char('plate', 7);
            // Mercosul spelling: ABC-1234 and ABC1C34 are the same car, so this is what must be unique.
            $table->char('plate_key', 7);
            $table->string('brand', 40);
            $table->string('model', 60);
            $table->unsignedSmallInteger('model_year')->nullable();
            $table->string('color', 30)->nullable();
            $table->unsignedInteger('mileage')->nullable();
            $table->timestamp('mileage_recorded_at')->nullable();
            $table->timestamps();

            $table->unique(['workshop_id', 'plate_key']);
            $table->foreign(['workshop_id', 'customer_id'])->references(['workshop_id', 'id'])->on('customers')->restrictOnDelete();
            $table->index('customer_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_type_check CHECK (type IN ('individual', 'company'))");
            DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_document_check CHECK (document IS NULL OR (type = 'individual' AND document ~ '^[0-9]{11}$') OR (type = 'company' AND document ~ '^[0-9A-Z]{12}[0-9]{2}$'))");
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_plate_check CHECK (plate ~ '^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('customers');
    }
};
