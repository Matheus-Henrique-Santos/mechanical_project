<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE service_orders DROP CONSTRAINT service_orders_status_check');
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT service_orders_status_check CHECK (status IN ('open', 'in_progress', 'waiting_parts', 'ready', 'delivered', 'cancelled'))");
        // A cancelled order always says when and why; no other order carries either.
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT service_orders_cancellation_check CHECK (
            (status = 'cancelled') = (cancelled_at IS NOT NULL)
            AND (status = 'cancelled') = (cancellation_reason IS NOT NULL)
        )");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE service_orders DROP CONSTRAINT service_orders_cancellation_check');
            DB::statement('ALTER TABLE service_orders DROP CONSTRAINT service_orders_status_check');
            DB::statement("ALTER TABLE service_orders ADD CONSTRAINT service_orders_status_check CHECK (status IN ('open', 'in_progress', 'waiting_parts', 'ready', 'delivered'))");
        }

        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancellation_reason']);
        });
    }
};
