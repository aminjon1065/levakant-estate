<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->string('status')->index();
            $table->string('source');
            $table->string('name', 100)->nullable();
            $table->string('phone', 16)->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit_code', 10)->nullable();
            $table->string('layout', 20)->nullable();
            $table->string('floor', 3)->nullable();
            $table->dateTime('visit_at')->nullable();
            $table->dateTime('showing_at')->nullable();
            $table->string('lost_reason')->nullable();
            $table->string('lost_note', 255)->nullable();
            $table->string('page', 255)->nullable();
            $table->string('referrer', 500)->nullable();
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $utm) {
                $table->string($utm, 100)->nullable();
            }
            $table->string('ym_uid', 40)->nullable();
            $table->string('ga_cid', 60)->nullable();
            $table->foreignId('wa_click_id')->nullable()->constrained('wa_clicks')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
