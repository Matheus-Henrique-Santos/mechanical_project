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
            // Opening hours, in the workshop's local time; bookings must fit inside them.
            $table->time('opens_at')->default('08:00');
            $table->time('closes_at')->default('18:00');
            // ISO days of the week the shop opens (1 = Monday ... 7 = Sunday), comma separated.
            $table->string('working_days', 13)->default('1,2,3,4,5,6');
        });

        Schema::create('bays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->string('name', 60);
            $table->string('kind', 10);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['workshop_id', 'id']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedBigInteger('bay_id');
            $table->unsignedBigInteger('service_order_id')->nullable();
            $table->string('notes', 200)->nullable();
            // Half-open interval [starts_at, ends_at): a booking ending at 10:00 and one starting at 10:00 do not clash.
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->foreign(['workshop_id', 'bay_id'])->references(['workshop_id', 'id'])->on('bays');
            $table->foreign(['workshop_id', 'service_order_id'])->references(['workshop_id', 'id'])->on('service_orders')->cascadeOnDelete();
            $table->index(['workshop_id', 'starts_at']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE UNIQUE INDEX bays_workshop_name_unique ON bays (workshop_id, lower(name))');
        DB::statement("ALTER TABLE bays ADD CONSTRAINT bays_kind_check CHECK (kind IN ('box', 'lift'))");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_interval_check CHECK (ends_at > starts_at)');

        // The last word on double booking: two reservations of the same bay can never
        // overlap, whatever the application does (two people saving at the same time included).
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_no_overlap EXCLUDE USING gist (bay_id WITH =, tsrange(starts_at, ends_at, '[)') WITH &&)");
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('bays');

        Schema::table('workshops', function (Blueprint $table) {
            $table->dropColumn(['opens_at', 'closes_at', 'working_days']);
        });
    }
};
