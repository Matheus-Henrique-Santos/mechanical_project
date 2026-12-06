<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // Sent again by a retried or double-clicked form: the same key returns the same booking.
            $table->string('idempotency_key', 80)->nullable();
            // Id of the booking in an external agenda (SCHEDULING_DRIVER=agenda-api); null with the local driver.
            $table->string('external_id', 64)->nullable()->index();

            $table->unique(['workshop_id', 'idempotency_key']);
        });

        Schema::table('bays', function (Blueprint $table) {
            // Id of the matching resource in the external agenda, created on first use.
            $table->string('external_resource_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['workshop_id', 'idempotency_key']);
            $table->dropIndex(['external_id']);
            $table->dropColumn(['idempotency_key', 'external_id']);
        });

        Schema::table('bays', function (Blueprint $table) {
            $table->dropColumn('external_resource_id');
        });
    }
};
