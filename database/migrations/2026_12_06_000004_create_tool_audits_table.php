<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tool_audits', function (Blueprint $table) {
            $table->id();
            $table->string('audit_code')->unique();
            $table->foreignId('technician_team_id')->constrained('technician_teams')->restrictOnDelete();
            $table->foreignId('audited_by_user_id')->constrained('users');
            $table->dateTime('audited_at');
            $table->string('audit_type');
            $table->unsignedInteger('total_tools')->default(0);
            $table->unsignedInteger('good_count')->default(0);
            $table->unsignedInteger('issue_count')->default(0);
            $table->unsignedInteger('missing_count')->default(0);
            $table->text('summary_notes')->nullable();
            $table->timestamps();

            $table->index(['technician_team_id', 'audited_at']);
            $table->index('audited_at');
        });

        Schema::create('tool_audit_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_audit_id')->constrained('tool_audits')->cascadeOnDelete();
            $table->foreignId('tool_id')->constrained('tools')->restrictOnDelete();
            $table->string('presence_status');
            $table->string('condition_status')->nullable();
            $table->string('photo_proof')->nullable();
            $table->text('technical_notes')->nullable();
            $table->string('followup_status')->default('NONE');
            $table->text('followup_notes')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tool_audit_id', 'tool_id']);
            $table->index('followup_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_audit_items');
        Schema::dropIfExists('tool_audits');
    }
};
