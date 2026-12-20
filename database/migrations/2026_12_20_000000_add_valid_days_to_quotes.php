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
            // What was promised to the customer; valid_until is worked out from it when the quote is sent.
            $table->unsignedSmallInteger('valid_days')->default(7);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Until now the days were read back from the two dates: the same arithmetic, once and for all.
        DB::statement('UPDATE quotes SET valid_days = LEAST(GREATEST(valid_until - COALESCE(sent_at, created_at)::date, 1), 3650)');
        DB::statement('ALTER TABLE quotes ALTER COLUMN valid_days DROP DEFAULT');
        DB::statement('ALTER TABLE quotes ADD CONSTRAINT quotes_valid_days_check CHECK (valid_days BETWEEN 1 AND 3650)');
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn('valid_days');
        });
    }
};
