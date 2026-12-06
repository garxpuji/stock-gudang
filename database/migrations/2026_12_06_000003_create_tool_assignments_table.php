<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tool_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('assignment_code')->unique();
            $table->foreignId('tool_id')->constrained('tools')->cascadeOnDelete();
            $table->foreignId('technician_team_id')->nullable()->constrained('technician_teams')->nullOnDelete();
            $table->foreignId('from_team_id')->nullable()->constrained('technician_teams')->nullOnDelete();
            $table->string('action_type');
            $table->string('condition_at_handover');
            $table->dateTime('assigned_at');
            $table->foreignId('operated_by_user_id')->constrained('users');
            $table->string('recipient_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tool_id', 'assigned_at']);
            $table->index('technician_team_id');
            $table->index('action_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_assignments');
    }
};
