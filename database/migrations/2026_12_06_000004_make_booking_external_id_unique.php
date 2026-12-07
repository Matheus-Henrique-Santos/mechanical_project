<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One external booking mirrors into exactly one local booking, so a webhook that
     * names it can never reach another workshop's row. NULLs (local driver) repeat freely.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['external_id']);
            $table->unique('external_id');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->index('external_id');
        });
    }
};
