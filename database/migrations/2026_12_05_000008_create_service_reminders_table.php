<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            // Warranty on the labour, counted from the delivery: whichever runs out first.
            $table->unsignedSmallInteger('warranty_days')->nullable();
            $table->unsignedInteger('warranty_km')->nullable();
            // When the car should come back for this service again (oil every 6 months or 10.000 km).
            $table->unsignedSmallInteger('revision_months')->nullable();
            $table->unsignedInteger('revision_km')->nullable();
        });

        Schema::table('service_order_items', function (Blueprint $table) {
            // Frozen at delivery from the catalog terms of that day: later catalog changes never move them.
            $table->date('warranty_until')->nullable();
            $table->unsignedInteger('warranty_until_km')->nullable();
        });

        Schema::create('service_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('service_order_id');
            $table->unsignedBigInteger('service_id');
            $table->string('reason', 160);
            // Due on a date, at a mileage, or at whichever comes first.
            $table->date('due_on')->nullable();
            $table->unsignedInteger('due_km')->nullable();
            $table->string('status', 10)->default('pending');
            // Set by the daily run the first time the reminder is found due.
            $table->timestamp('became_due_at')->nullable();
            // "Remind me later": not due again before this day, whatever the odometer says.
            $table->date('snoozed_until')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamps();

            // Delivering the same order twice (a retry) never creates a second reminder.
            $table->unique(['service_order_id', 'service_id']);
            $table->unique(['workshop_id', 'id']);
            $table->foreign(['workshop_id', 'customer_id'])->references(['workshop_id', 'id'])->on('customers');
            $table->foreign(['workshop_id', 'vehicle_id'])->references(['workshop_id', 'id'])->on('vehicles');
            $table->foreign(['workshop_id', 'service_order_id'])->references(['workshop_id', 'id'])->on('service_orders');
            $table->foreign(['workshop_id', 'service_id'])->references(['workshop_id', 'id'])->on('services');
            $table->index(['workshop_id', 'status', 'due_on']);
            $table->index(['vehicle_id', 'service_id', 'status']);
        });

        Schema::create('reminder_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_id')->constrained();
            $table->unsignedBigInteger('service_reminder_id');
            $table->string('channel', 10);
            // The due target the message was about: snoozing moves it, so the customer hears once per target.
            $table->string('due_key', 40);
            $table->string('recipient', 160);
            $table->timestamp('sent_at');

            $table->unique(['service_reminder_id', 'channel', 'due_key']);
            $table->foreign(['workshop_id', 'service_reminder_id'])->references(['workshop_id', 'id'])->on('service_reminders')->cascadeOnDelete();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE services ADD CONSTRAINT services_aftercare_check CHECK (
            (warranty_days IS NULL OR warranty_days BETWEEN 1 AND 3650)
            AND (warranty_km IS NULL OR warranty_km BETWEEN 1 AND 500000)
            AND (revision_months IS NULL OR revision_months BETWEEN 1 AND 120)
            AND (revision_km IS NULL OR revision_km BETWEEN 1 AND 500000)
        )');
        DB::statement("ALTER TABLE service_reminders ADD CONSTRAINT service_reminders_status_check CHECK (status IN ('pending', 'done', 'dismissed'))");
        DB::statement('ALTER TABLE service_reminders ADD CONSTRAINT service_reminders_due_check CHECK (due_on IS NOT NULL OR due_km IS NOT NULL)');
        DB::statement("ALTER TABLE service_reminders ADD CONSTRAINT service_reminders_closed_check CHECK ((status = 'pending') = (closed_at IS NULL))");
        DB::statement("ALTER TABLE reminder_notifications ADD CONSTRAINT reminder_notifications_channel_check CHECK (channel IN ('mail'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_notifications');
        Schema::dropIfExists('service_reminders');

        Schema::table('service_order_items', function (Blueprint $table) {
            $table->dropColumn(['warranty_until', 'warranty_until_km']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['warranty_days', 'warranty_km', 'revision_months', 'revision_km']);
        });
    }
};
