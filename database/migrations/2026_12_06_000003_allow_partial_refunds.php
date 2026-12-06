<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A payment can now be refunded in parts (several negative rows pointing at it).
     * The sum never passes the payment: the Cashier checks it while holding the
     * service order row lock, the same lock every payment write takes.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['refund_of_id']);
            $table->index('refund_of_id');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['refund_of_id']);
            $table->unique('refund_of_id');
        });
    }
};
