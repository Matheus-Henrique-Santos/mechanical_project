<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            // First time the customer opened the signed link of the quote as sent; cleared when it is withdrawn.
            $table->timestamp('customer_viewed_at')->nullable();
            // Sent and taken back to draft by the shop: its link tells the customer it is being reviewed.
            $table->timestamp('withdrawn_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['customer_viewed_at', 'withdrawn_at']);
        });
    }
};
