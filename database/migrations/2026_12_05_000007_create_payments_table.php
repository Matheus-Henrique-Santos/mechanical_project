<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only: money received is never edited. A mistake is undone by a refund,
        // a negative row pointing at the payment it reverses.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedBigInteger('service_order_id');
            $table->string('method', 10);
            // Signed integer cents: positive when received, negative on a refund.
            $table->bigInteger('amount');
            $table->unsignedSmallInteger('installments')->default(1);
            // The payment this row reverses; unique, so a payment is refunded at most once.
            $table->foreignId('refund_of_id')->nullable()->unique()->constrained('payments');
            $table->string('reason', 200)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->timestamp('received_at');

            $table->foreign(['workshop_id', 'service_order_id'])->references(['workshop_id', 'id'])->on('service_orders');
            $table->index(['service_order_id', 'id']);
            $table->index(['workshop_id', 'received_at']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash', 'pix', 'debit', 'credit', 'boleto'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_installments_check CHECK (installments BETWEEN 1 AND 12 AND (method = 'credit' OR installments = 1))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refund_check CHECK (
            (refund_of_id IS NULL AND amount > 0)
            OR (refund_of_id IS NOT NULL AND amount < 0 AND reason IS NOT NULL)
        )');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION payments_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'payments is append-only: record a refund instead of changing %', OLD.id;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payments_append_only
                BEFORE UPDATE OR DELETE ON payments
                FOR EACH ROW EXECUTE FUNCTION payments_append_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS payments_append_only();');
        }
    }
};
