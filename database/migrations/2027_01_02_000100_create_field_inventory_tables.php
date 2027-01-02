<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_technicians', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->foreignId('technician_team_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->unique()->constrained();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('field_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained('field_technicians');
            $table->string('source', 8);
            $table->string('instance');
            $table->string('external_id');
            $table->dateTime('valid_from');
            $table->dateTime('valid_until')->nullable();
            $table->string('active_key')->nullable()->unique();
            $table->timestamps();
            $table->index(['source', 'external_id']);
        });
        Schema::create('field_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->foreignId('unit_id')->constrained();
            $table->decimal('limit_qty', 15, 2);
            $table->timestamps();
        });
        Schema::create('field_group_products', function (Blueprint $table) {
            $table->foreignId('product_id')->primary()->constrained();
            $table->foreignId('group_id')->constrained('field_groups');
        });
        Schema::create('field_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action')->index();
            $table->json('details');
            $table->dateTime('created_at')->useCurrent();
        });
        Schema::create('field_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained('field_technicians');
            $table->foreignId('field_account_id')->constrained();
            $table->string('action_id');
            $table->string('reference')->index();
            $table->string('kind', 16);
            $table->string('status', 24)->index();
            $table->dateTime('occurred_at');
            $table->text('evidence');
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->json('payload');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['technician_id', 'action_id']);
        });
        Schema::create('field_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('field_reports');
            $table->foreignId('stock_out_item_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('product_serial_id')->nullable()->constrained();
            $table->decimal('qty', 15, 2);
        });
        Schema::create('field_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->constrained('field_technicians');
            $table->foreignId('product_id')->constrained();
            $table->foreignId('stock_out_item_id')->nullable()->constrained();
            $table->foreignId('product_serial_id')->nullable()->constrained();
            $table->string('kind', 16);
            $table->decimal('qty', 15, 2);
            $table->string('reference')->index();
            $table->text('evidence')->nullable();
            $table->foreignId('report_id')->nullable()->constrained('field_reports');
            $table->foreignId('return_item_id')->nullable()->constrained('return_transaction_items');
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->dateTime('created_at')->useCurrent()->index();
            $table->index(['technician_id', 'product_id', 'stock_out_item_id'], 'field_origin');
        });
        Schema::create('field_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('field_reports');
            $table->string('serial_number')->index();
            $table->string('status', 24)->default('PENDING');
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->dateTime('received_at')->nullable();
            $table->string('receipt')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['recoveries', 'entries', 'allocations', 'reports', 'logs', 'group_products', 'groups', 'accounts', 'technicians'] as $name) {
            Schema::dropIfExists('field_'.$name);
        }
    }
};
