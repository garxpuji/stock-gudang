<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_sheet_settings', function (Blueprint $table) {
            $table->id();
            $table->string('spreadsheet_id', 100);
            $table->boolean('enabled')->default(false);
            $table->string('status', 20)->nullable();
            $table->string('error')->nullable();
            $table->unsignedInteger('synced_rows')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_sheet_settings');
    }
};
