<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_settings', function (Blueprint $table) {
            $table->id();
            $table->string('address');
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('stock_out_signer_name', 100)->nullable();
            $table->string('stock_out_signer_title', 100)->nullable();
            $table->string('return_signer_name', 100)->nullable();
            $table->string('return_signer_title', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_settings');
    }
};
