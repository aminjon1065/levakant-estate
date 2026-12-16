<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedTinyInteger('booking_days')->default(7);
            $table->unsignedTinyInteger('booking_max_days')->default(14);
            $table->unsignedTinyInteger('manager_discount_limit')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['booking_days', 'booking_max_days', 'manager_discount_limit']);
        });
    }
};
