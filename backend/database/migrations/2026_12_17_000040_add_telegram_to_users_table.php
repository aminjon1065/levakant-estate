<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('telegram_chat_id', 32)->nullable()->after('role');
            $table->string('telegram_link_hash', 64)->nullable()->after('telegram_chat_id');
            $table->dateTime('telegram_link_expires_at')->nullable()->after('telegram_link_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telegram_chat_id', 'telegram_link_hash', 'telegram_link_expires_at']);
        });
    }
};
