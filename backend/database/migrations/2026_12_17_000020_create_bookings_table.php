<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->index();
            $table->dateTime('starts_at');
            $table->dateTime('expires_at')->index();
            $table->unsignedBigInteger('price')->nullable();
            $table->unsignedBigInteger('deposit_amount')->nullable();
            $table->date('deposit_date')->nullable();
            $table->string('deposit_method')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->dateTime('decide_notified_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('close_reason', 255)->nullable();
            // Заполняется самой базой: помещение у активной брони, иначе NULL. Уникальный индекс — одна активная бронь на помещение.
            $table->unsignedBigInteger('active_unit_id')->nullable()->storedAs("case when status = 'active' then unit_id end")->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
