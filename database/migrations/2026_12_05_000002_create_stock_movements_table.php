<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only ledger: the stock balance of a part is the sum of its movements,
        // never a column someone can overwrite.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedBigInteger('part_id');
            $table->string('type', 12);
            // Signed: positive in, negative out.
            $table->decimal('quantity', 12, 3);
            // Integer cents per unit: purchase cost on entries, average cost at that moment on exits.
            $table->bigInteger('unit_cost');
            // Moving average cost of the part right after this movement.
            $table->bigInteger('average_cost');
            $table->string('reason', 200)->nullable();
            // Idempotency key of whatever caused the movement (e.g. a service order item).
            $table->string('reference', 80)->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['workshop_id', 'part_id'])->references(['workshop_id', 'id'])->on('parts');
            $table->unique(['workshop_id', 'reference']);
            $table->index(['part_id', 'id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (
            (type = 'entry' AND quantity > 0)
            OR (type = 'exit' AND quantity < 0)
            OR (type = 'adjustment' AND quantity <> 0 AND reason IS NOT NULL)
        )");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_cost_check CHECK (unit_cost >= 0 AND average_cost >= 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_movements_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'stock_movements is append-only: record a new movement instead of changing %', OLD.id;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER stock_movements_append_only
                BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION stock_movements_append_only();

            -- Last line of defence: the ledger locks the part and checks first, this catches any other writer.
            CREATE OR REPLACE FUNCTION stock_movements_non_negative() RETURNS trigger AS $$
            BEGIN
                IF NEW.quantity < 0 AND (
                    SELECT COALESCE(SUM(quantity), 0) FROM stock_movements WHERE part_id = NEW.part_id
                ) + NEW.quantity < 0 THEN
                    RAISE EXCEPTION 'stock of part % would become negative', NEW.part_id;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER stock_movements_non_negative
                BEFORE INSERT ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION stock_movements_non_negative();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS stock_movements_append_only(); DROP FUNCTION IF EXISTS stock_movements_non_negative();');
        }
    }
};
