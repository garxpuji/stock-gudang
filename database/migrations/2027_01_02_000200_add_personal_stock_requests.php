<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->foreignId('technician_id')->nullable()->constrained('field_technicians');
            $table->foreignId('field_account_id')->nullable()->constrained();
            $table->foreignId('requester_user_id')->nullable()->constrained('users');
            $table->string('technician_code')->nullable();
            $table->string('field_event_id')->nullable();
            $table->char('field_event_key', 64)->nullable()->unique();
            $table->char('field_payload_hash', 64)->nullable();
            $table->index(['technician_id', 'status']);
        });
        Schema::table('stock_request_items', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->constrained();
        });
        Schema::table('stock_request_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('field_account_id')->nullable()->constrained();
        });
    }

    public function down(): void
    {
        if (DB::table('stock_requests')->whereNotNull('technician_id')->exists()) {
            throw new RuntimeException('Permintaan pribadi sudah tercatat. Pulihkan cadangan agar identitas pemohon tidak hilang.');
        }
        Schema::table('stock_request_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('field_account_id');
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
        Schema::table('stock_request_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('unit_id'));
        Schema::table('stock_requests', function (Blueprint $table) {
            $table->dropUnique(['field_event_key']);
            $table->dropConstrainedForeignId('field_account_id');
            $table->dropConstrainedForeignId('requester_user_id');
            $table->dropForeign(['technician_id']);
            $table->dropIndex(['technician_id', 'status']);
            $table->dropColumn(['technician_id', 'technician_code', 'field_event_id', 'field_event_key', 'field_payload_hash']);
            $table->unsignedBigInteger('created_by')->nullable(false)->change();
        });
    }
};
