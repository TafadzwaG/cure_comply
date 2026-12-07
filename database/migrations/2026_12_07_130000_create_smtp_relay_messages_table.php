<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smtp_relay_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->longText('payload')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->index();
            $table->string('lease_token', 64)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smtp_relay_messages');
    }
};
