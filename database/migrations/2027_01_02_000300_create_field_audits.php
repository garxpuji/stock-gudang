<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained('field_technicians');
            $table->date('closed_through');
            $table->string('timezone');
            $table->foreignId('closed_by')->constrained('users');
            $table->dateTime('closed_at');
            $table->text('note');
            $table->unique(['technician_id', 'closed_through']);
        });

        Schema::create('field_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained('field_technicians');
            $table->foreignId('product_id')->constrained();
            $table->string('unit', 20);
            $table->decimal('book_qty', 15, 2);
            $table->decimal('physical_qty', 15, 2);
            $table->json('book_serials');
            $table->json('physical_serials');
            $table->unsignedBigInteger('last_entry_id')->nullable();
            $table->foreignId('checked_by')->constrained('users');
            $table->dateTime('checked_at');
            $table->text('evidence');
            $table->string('finding', 16)->nullable();
            $table->string('status', 16);
            $table->foreignId('field_account_id')->nullable()->constrained();
            $table->text('question')->nullable();
            $table->dateTime('asked_at')->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users');
            $table->boolean('adjust')->nullable();
            $table->foreignId('origin_period_id')->nullable()->constrained('field_periods');
            $table->index(['technician_id', 'status', 'checked_at']);
        });

        Schema::create('field_audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('field_audit_id')->constrained();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->foreignId('field_account_id')->nullable()->constrained();
            $table->string('action', 32);
            $table->text('note');
            $table->text('evidence')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_audit_events');
        Schema::dropIfExists('field_audits');
        Schema::dropIfExists('field_periods');
    }
};
