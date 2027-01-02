<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_return_notices', function (Blueprint $table) {
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('field_return_notices', function (Blueprint $table) {
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });
    }
};
