<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminder_notifications', function (Blueprint $table) {
            // Set when the message was given up on; the daily run may then send it again.
            $table->timestamp('failed_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('reminder_notifications', function (Blueprint $table) {
            $table->dropColumn(['failed_at', 'attempts']);
        });
    }
};
