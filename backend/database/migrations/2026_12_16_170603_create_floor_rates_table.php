<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('floor_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('floor_id')->constrained()->cascadeOnDelete();
            $table->string('unit_type');
            $table->unsignedInteger('rate_per_m2')->nullable();
            $table->timestamps();

            $table->unique(['floor_id', 'unit_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('floor_rates');
    }
};
