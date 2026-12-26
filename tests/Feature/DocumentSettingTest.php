<?php

namespace Tests\Feature;

use App\Models\DocumentSetting;
use App\Models\ReturnTransaction;
use App\Models\StockOutTransaction;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentSettingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--database' => 'mariadb']);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'address' => 'Jl. Merdeka No. 1, Bandung',
            'phone' => '022-123456',
            'email' => 'gudang@example.com',
            'stock_out_signer_name' => 'Rina Keluar',
            'stock_out_signer_title' => 'Kepala Gudang',
            'return_signer_name' => 'Dedi Retur',
            'return_signer_title' => 'Kepala QC',
        ], $overrides);
    }

    private function stockOut(User $operator): StockOutTransaction
    {
        return StockOutTransaction::create([
            'transaction_code' => 'OUT-TEST-1',
            'recipient_type' => 'KARYAWAN',
            'picked_up_by' => 'Eko',
            'recipient_department_or_team' => 'NOC',
            'purpose' => 'Perbaikan',
            'dispatched_by_user_id' => $operator->id,
            'transaction_date' => now(),
            'status' => 'COMPLETED',
            'total_items' => 0,
        ]);
    }

    private function returnTransaction(User $operator): ReturnTransaction
    {
        return ReturnTransaction::create([
            'transaction_code' => 'RET-TEST-1',
            'recipient_type' => 'KARYAWAN',
            'returned_by' => 'Eko',
            'return_category' => 'Sisa pekerjaan',
            'received_by_user_id' => $operator->id,
            'transaction_date' => now(),
        ]);
    }

    public function test_saved_letterhead_and_signers_are_printed_on_their_own_document(): void
    {
        $super = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($super)->get(route('document-settings.edit'))->assertOk();
        $this->put(route('document-settings.update'), $this->payload())
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->put(route('document-settings.update'), $this->payload(['address' => 'Jl. Baru <b>2</b>']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('document_settings', 1);
        $this->get(route('stock-out.print', $this->stockOut($super)))->assertOk()
            ->assertSee('Jl. Baru <b>2</b> • Telp: 022-123456 • Email: gudang@example.com')
            ->assertSee('Rina Keluar')->assertSee('Kepala Gudang')
            ->assertDontSee('Dedi Retur')->assertDontSee('Tegar Pratama');
        $this->get(route('returns.print', $this->returnTransaction($super)))->assertOk()
            ->assertSee('Jl. Baru <b>2</b> • Telp: 022-123456')
            ->assertSee('Dedi Retur')->assertSee('Kepala QC')
            ->assertDontSee('Rina Keluar')->assertDontSee('Budi Santoso');
    }

    public function test_emptied_optional_fields_are_left_off_the_document(): void
    {
        $super = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($super)->put(route('document-settings.update'), $this->payload([
            'phone' => '', 'email' => '', 'stock_out_signer_name' => '', 'stock_out_signer_title' => '',
        ]))->assertSessionHasNoErrors();

        $this->get(route('stock-out.print', $this->stockOut($super)))->assertOk()
            ->assertSee('Jl. Merdeka No. 1, Bandung')
            ->assertDontSee('Telp:')->assertDontSee('Email:')->assertDontSee('Tegar Pratama');
    }

    #[TestWith(['admin_gudang'])]
    #[TestWith(['staff_gudang'])]
    public function test_only_superadmin_can_open_or_change_the_settings(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('document-settings.edit'))->assertForbidden();
        $this->put(route('document-settings.update'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('document_settings', 0);
    }

    public function test_missing_address_and_invalid_email_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']))
            ->put(route('document-settings.update'), $this->payload(['address' => '', 'email' => 'bukan-email']))
            ->assertSessionHasErrors([
                'address' => 'Alamat perusahaan wajib diisi.',
                'email' => 'Format email tidak sesuai.',
            ]);
        $this->assertFalse(DocumentSetting::current()->exists);
    }
}
