<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_buyers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->unique(['deal_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_buyers');
    }
};
