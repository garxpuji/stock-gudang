<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_account_id')->constrained();
            $table->foreignId('technician_id')->constrained('field_technicians');
            $table->string('action_id', 128);
            $table->string('reference');
            $table->dateTime('occurred_at');
            $table->foreignId('report_id')->nullable()->constrained('field_reports');
            $table->timestamps();
            $table->unique(['field_account_id', 'action_id']);
            $table->index(['technician_id', 'occurred_at']);
        });
        Schema::create('field_return_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_account_id')->constrained();
            $table->string('event_id', 128);
            $table->foreignId('stock_out_item_id')->constrained();
            $table->foreignId('product_serial_id')->nullable()->constrained();
            $table->decimal('qty', 15, 2);
            $table->string('condition', 16);
            $table->foreignId('entry_id')->nullable()->unique()->constrained('field_entries');
            $table->unsignedBigInteger('after_entry_id');
            $table->timestamps();
            $table->unique(['field_account_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_return_notices');
        Schema::dropIfExists('field_jobs');
    }
};
