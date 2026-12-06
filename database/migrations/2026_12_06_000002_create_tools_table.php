<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->string('asset_code')->unique();
            $table->string('name');
            $table->string('category');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('status')->default('IN_WAREHOUSE');
            $table->string('condition')->default('GOOD');
            $table->foreignId('current_team_id')->nullable()->constrained('technician_teams')->nullOnDelete();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_price', 15, 2)->default(0.00);
            $table->date('calibration_due_at')->nullable();
            $table->dateTime('last_audited_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('name');
            $table->index('category');
            $table->index('serial_number');
            $table->index(['status', 'condition']);
            $table->index(['current_team_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tools');
    }
};
