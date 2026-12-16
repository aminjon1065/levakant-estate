<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            // Цена по прайсу введена вручную (у брони и помещения цены не было) — факт момента сделки.
            $table->boolean('manual_list_price')->default(false)->after('list_price');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('manual_list_price');
        });
    }
};
