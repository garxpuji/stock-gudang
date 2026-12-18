<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('status', 20)->index();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('recipient_type');
            $table->string('picked_up_by');
            $table->string('recipient_department_or_team');
            $table->string('recipient_phone')->nullable();
            $table->string('reference_ticket_no')->nullable();
            $table->string('purpose');
            $table->text('keterangan_pengeluaran')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty', 12, 2);
            $table->string('notes')->nullable();
            $table->unique(['stock_request_id', 'product_id']);
        });

        Schema::create('stock_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_request_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('reserved_stock', 12, 2)->default(0);
        });

        Schema::table('stock_out_transactions', function (Blueprint $table) {
            // Historical transactions predate the approval workflow.
            $table->foreignId('stock_request_id')->nullable()->unique()->constrained();
        });
    }

    public function down(): void
    {
        Schema::table('stock_out_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_request_id');
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('reserved_stock'));
        Schema::dropIfExists('stock_request_logs');
        Schema::dropIfExists('stock_request_items');
        Schema::dropIfExists('stock_requests');
    }
};
