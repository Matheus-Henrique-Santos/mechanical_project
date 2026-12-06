<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Service reminders: "email" or "whatsapp" (WhatsApp needs notifica-api).
            $table->string('preferred_channel', 16)->default('email')->after('email');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("alter table customers add constraint customers_preferred_channel_check check (preferred_channel in ('email', 'whatsapp'))");
            DB::statement('alter table reminder_notifications drop constraint reminder_notifications_channel_check');
            DB::statement("alter table reminder_notifications add constraint reminder_notifications_channel_check check (channel in ('mail', 'whatsapp'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table customers drop constraint customers_preferred_channel_check');
            DB::statement('alter table reminder_notifications drop constraint reminder_notifications_channel_check');
            DB::statement("alter table reminder_notifications add constraint reminder_notifications_channel_check check (channel in ('mail'))");
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('preferred_channel');
        });
    }
};
