<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            // When and from where the customer answered through the signed link.
            $table->timestamp('decided_at')->nullable();
            $table->string('decided_ip', 45)->nullable();
            $table->string('decided_user_agent', 255)->nullable();
        });

        Schema::table('quote_items', function (Blueprint $table) {
            // The customer's answer for this line: null until the quote is answered.
            $table->boolean('approved')->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Answered quotes always carry the moment of the answer, and only they do.
        DB::statement("ALTER TABLE quotes ADD CONSTRAINT quotes_decision_check CHECK ((status IN ('approved', 'rejected')) = (decided_at IS NOT NULL))");

        // The customer's answer is a record: once given, neither the quote nor its lines change.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION quotes_keep_answer() RETURNS trigger AS $$
            BEGIN
                IF OLD.decided_at IS NOT NULL AND (
                    NEW.status IS DISTINCT FROM OLD.status
                    OR NEW.decided_at IS DISTINCT FROM OLD.decided_at
                    OR NEW.decided_ip IS DISTINCT FROM OLD.decided_ip
                    OR NEW.decided_user_agent IS DISTINCT FROM OLD.decided_user_agent
                    OR NEW.discount IS DISTINCT FROM OLD.discount
                ) THEN
                    RAISE EXCEPTION 'quote % was already answered by the customer', OLD.id;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION quote_items_keep_answer() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM quotes WHERE id = OLD.quote_id AND decided_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'quote % was already answered by the customer', OLD.quote_id;
                END IF;

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL);

        DB::statement('CREATE TRIGGER quotes_keep_answer BEFORE UPDATE ON quotes FOR EACH ROW EXECUTE FUNCTION quotes_keep_answer()');
        DB::statement('CREATE TRIGGER quote_items_keep_answer BEFORE UPDATE OR DELETE ON quote_items FOR EACH ROW EXECUTE FUNCTION quote_items_keep_answer()');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS quote_items_keep_answer ON quote_items');
            DB::statement('DROP TRIGGER IF EXISTS quotes_keep_answer ON quotes');
            DB::statement('DROP FUNCTION IF EXISTS quote_items_keep_answer()');
            DB::statement('DROP FUNCTION IF EXISTS quotes_keep_answer()');
            DB::statement('ALTER TABLE quotes DROP CONSTRAINT IF EXISTS quotes_decision_check');
        }

        Schema::table('quote_items', function (Blueprint $table) {
            $table->dropColumn('approved');
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['decided_at', 'decided_ip', 'decided_user_agent']);
        });
    }
};
