<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('floor_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('number');
            $table->string('type');
            $table->unsignedSmallInteger('position');
            $table->string('layout_id')->nullable();
            $table->unsignedSmallInteger('zone_index')->nullable();
            $table->unsignedTinyInteger('rooms')->nullable();
            $table->decimal('area', 8, 2);
            $table->decimal('price_area', 8, 2);
            $table->decimal('terrace_area', 8, 2)->default(0);
            $table->string('side')->nullable();
            $table->string('status')->default('free')->index();
            $table->unsignedBigInteger('custom_price')->nullable();
            $table->unsignedBigInteger('price')->nullable();
            $table->string('deal_type')->nullable();
            $table->string('plan_image')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'code']);
            $table->unique(['floor_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
