<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('manager_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('kind');
            $table->string('status')->index();
            $table->date('deal_date');
            $table->unsignedBigInteger('list_price')->nullable();
            $table->decimal('area', 8, 2);
            $table->string('payment')->nullable();
            $table->unsignedTinyInteger('full_pay_discount')->nullable();
            $table->unsignedBigInteger('standard_discount')->nullable();
            $table->string('discount_type')->nullable();
            $table->unsignedBigInteger('discount_value')->nullable();
            $table->unsignedBigInteger('own_discount')->nullable();
            $table->unsignedBigInteger('final_price')->nullable();
            $table->unsignedBigInteger('deposit')->nullable();
            $table->unsignedBigInteger('down_payment')->nullable();
            $table->unsignedTinyInteger('installment_months')->nullable();
            $table->unsignedBigInteger('lease_rate')->nullable();
            $table->date('lease_from')->nullable();
            $table->date('lease_to')->nullable();
            $table->text('note')->nullable();
            $table->json('approval_reasons');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('end_reason', 255)->nullable();
            // Заполняется самой базой: помещение у сделки на согласовании или действующей, иначе NULL.
            // Уникальный индекс — одна живая сделка на помещение.
            $table->unsignedBigInteger('live_unit_id')->nullable()->storedAs("case when status in ('pending','active') then unit_id end")->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deals');
    }
};
