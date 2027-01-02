<?php

namespace Tests\Feature;

use App\Enums\DamageCategory;
use App\Enums\DamagedActionTaken;
use App\Enums\QcStatus;
use App\Enums\RecipientType;
use App\Enums\SerialStatus;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ReturnTransaction;
use App\Models\StockOutTransaction;
use App\Models\StockRequest;
use App\Models\TechnicianTeam;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\InitialTransactionsSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ProductSerialSeeder;
use Database\Seeders\SupplierSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HttpControllersTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--database' => 'mariadb']);
        $this->seed([
            UserSeeder::class,
            CategorySeeder::class,
            UnitSeeder::class,
            LocationSeeder::class,
            SupplierSeeder::class,
            ProductSeeder::class,
            ProductSerialSeeder::class,
            InitialTransactionsSeeder::class,
        ]);
        $this->admin = User::where('email', 'admin@gayuhmedia.id')->firstOrFail();
    }

    public function test_dashboard_renders_successfully(): void
    {
        $response = $this->actingAs($this->admin)->get(route('dashboard'));
        $response->assertStatus(200);
        $response->assertSee('Gayuh Media Informatika');
        $response->assertSee('images/logo-gayuhnet.png');
        $response->assertSee('Dashboard Logistik & Inventaris');
        $response->assertSee('Total SKU');
        $response->assertSee('Cari laporan')->assertSee(route('export.tools', ['type' => 'excel']));
    }

    public function test_products_index_and_show_render_successfully(): void
    {
        $product = Product::where('sku', 'ONT-ZTE-F609')->firstOrFail();

        $responseIndex = $this->actingAs($this->admin)->get(route('products.index'));
        $responseIndex->assertStatus(200);
        $responseIndex->assertSee('Katalog', false);
        $responseIndex->assertSee('Cari format')->assertSee(route('export.products', ['type' => 'pdf']));
        $responseIndex->assertSee($product->sku);

        $responseShow = $this->actingAs($this->admin)->get(route('products.show', $product));
        $responseShow->assertStatus(200);
        $responseShow->assertSee($product->name);
        $responseShow->assertSee('Inventaris Serial Number', false);
    }

    #[TestWith([2, '', 'Isi 2 nomor seri'])]
    #[TestWith([2, 'UX-IN-001', 'Nomor seri yang diisi: 1'])]
    #[TestWith([1.5, 'UX-IN-001', 'harus berupa bilangan bulat'])]
    #[TestWith([2, 'UX-IN-001, UX-IN-001', 'sudah terdaftar'])]
    #[TestWith([1, 'ZTEGCA881008', 'sudah terdaftar'])]
    public function test_inbound_rolls_back_receipt_with_invalid_serials(float $qty, string $serials, string $message): void
    {
        $product = Product::where('sku', 'ONT-ZTE-F609')->firstOrFail();
        $material = Product::where('sku', 'CLP-HOOK-S')->firstOrFail();
        $initialProductStock = $product->stock;
        $initialMaterialStock = $material->stock;
        $existingSerial = $product->serials()->where('serial_number', 'ZTEGCA881008')->firstOrFail();
        $initialSerialStatus = $existingSerial->status;

        $response = $this->actingAs($this->admin)->from(route('stock-in.create'))->post(route('stock-in.store'), [
            'po_number' => 'PO-INVALID-SERIAL',
            'transaction_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $material->id, 'qty' => 1],
                ['product_id' => $product->id, 'qty' => $qty, 'serial_numbers' => $serials],
            ],
        ]);

        $response->assertRedirect(route('stock-in.create'));
        $response->assertSessionHas('error', fn (string $error): bool => str_contains($error, $message));
        $response->assertSessionHasInput('items.1.product_id', $product->id);
        $response->assertSessionHasInput('items.1.qty', $qty);
        $this->assertSame($initialProductStock, $product->refresh()->stock);
        $this->assertSame($initialMaterialStock, $material->refresh()->stock);
        $this->assertSame($initialSerialStatus, $existingSerial->refresh()->status);
        $this->assertDatabaseMissing('stock_in_transactions', ['po_number' => 'PO-INVALID-SERIAL']);
        $this->assertDatabaseMissing('stock_mutations', ['reference_ticket_no' => 'PO-INVALID-SERIAL']);
        $this->assertDatabaseMissing('product_serials', ['serial_number' => 'UX-IN-001']);
    }

    public function test_stock_out_flow_and_print_view(): void
    {
        $product = Product::where('sku', 'ONT-ZTE-F609')->firstOrFail();
        $serial = ProductSerial::where('product_id', $product->id)
            ->where('status', SerialStatus::AVAILABLE)
            ->firstOrFail();

        $staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->actingAs($staff)->get(route('stock-requests.create'))->assertOk()
            ->assertSee('Buat Permintaan Barang')->assertDontSee($serial->serial_number);

        $this->post(route('stock-requests.store'), [
            'intent' => 'submit',
            'recipient_type' => RecipientType::TEKNISI->value,
            'picked_up_by' => 'Rahmat Teknisi',
            'technician_team_id' => TechnicianTeam::factory()->create(['leader_name' => 'Rahmat Teknisi', 'name' => 'Tim Fiber 1'])->id,
            'reference_ticket_no' => 'SPK-TEST-HTTP-01',
            'purpose' => 'Pasang Baru 100Mbps',
            'transaction_date' => now()->format('Y-m-d\TH:i'),
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                ],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $order = StockRequest::sole();
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $order))->assertSessionHas('success');
        $this->actingAs($staff)->get(route('stock-requests.show', $order))->assertOk()->assertSee($serial->serial_number);
        $this->post(route('stock-requests.dispatch', $order), [
            'serials' => [$product->id => [$serial->id]],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('stock_out_transactions', [
            'picked_up_by' => 'Rahmat Teknisi',
            'reference_ticket_no' => 'SPK-TEST-HTTP-01',
        ]);

        $tx = StockOutTransaction::where('reference_ticket_no', 'SPK-TEST-HTTP-01')->firstOrFail();

        // 3. Render print view
        $responsePrint = $this->actingAs($this->admin)->get(route('stock-out.print', $tx));
        $responsePrint->assertStatus(200);
        $responsePrint->assertSee('Surat Serah Terima / Bukti Pengeluaran Barang');
        $responsePrint->assertSee('Rahmat Teknisi');
    }

    public function test_return_flow_with_qc_and_print(): void
    {
        $product = Product::where('sku', 'ONT-HW-HG8546M')->firstOrFail();

        TechnicianTeam::factory()->create(['leader_name' => 'Koordinator Uji', 'members' => 'Eko Saputra; Budi Uji']);
        TechnicianTeam::factory()->create(['leader_name' => 'Nonaktif Uji', 'is_active' => false]);
        $responseCreate = $this->actingAs($this->admin)->get(route('returns.create'));
        $responseCreate->assertSee('<select name="returned_by"', false)
            ->assertSee('Koordinator Uji')->assertSee('Eko Saputra')->assertDontSee('Nonaktif Uji');
        $this->post(route('returns.store'), ['returned_by' => 'Nonaktif Uji'])
            ->assertSessionHasErrors('returned_by');
        $responseCreate->assertStatus(200);
        $responseCreate->assertSee('Form Pengembalian Barang', false);

        // 2. Submit return with QC: DAMAGED
        $responseStore = $this->actingAs($this->admin)->post(route('returns.store'), [
            'returned_by' => 'Eko Saputra',
            'returned_by_contact' => '081234455',
            'recipient_type' => RecipientType::TEKNISI->value,
            'return_category' => 'Bongkaran Pelanggan (Dismantle Cacat)',
            'reference_ticket_no' => 'TKT-TEST-RET-02',
            'transaction_date' => now()->format('Y-m-d\TH:i'),
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                    'qc_status' => QcStatus::DAMAGED->value,
                    'serial_number' => 'SN-HW-RET-TEST',
                    'damage_category' => DamageCategory::LIGHTNING_STRIKE->value,
                    'damage_description' => 'Port LAN hangus kena petir',
                    'qc_notes' => 'Pemeriksaan port terbakar',
                ],
            ],
        ]);

        $responseStore->assertRedirect();
        $this->assertDatabaseHas('return_transactions', [
            'returned_by' => 'Eko Saputra',
            'reference_ticket_no' => 'TKT-TEST-RET-02',
        ]);

        $ret = ReturnTransaction::where('reference_ticket_no', 'TKT-TEST-RET-02')->firstOrFail();

        // 3. Render print view
        $responsePrint = $this->actingAs($this->admin)->get(route('returns.print', $ret));
        $responsePrint->assertStatus(200);
        $responsePrint->assertSee('Bukti Penerimaan Barang Kembali (Retur)');
        $responsePrint->assertSee('Eko Saputra');
    }

    public function test_serialized_return_requires_one_unit_and_rejects_a_serial_already_in_warehouse(): void
    {
        $product = Product::where('sku', 'ONT-ZTE-F609')->firstOrFail();
        $availableSerial = $product->availableSerials()->firstOrFail();
        $initialStock = $product->stock;
        TechnicianTeam::factory()->create(['leader_name' => 'Teknisi Uji']);
        $payload = [
            'returned_by' => 'Teknisi Uji',
            'recipient_type' => RecipientType::TEKNISI->value,
            'return_category' => 'Sisa Material Proyek',
            'reference_ticket_no' => 'RET-UJI-SERI',
            'transaction_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'qty' => 1, 'qc_status' => QcStatus::GOOD->value]],
        ];

        $this->actingAs($this->admin)->from(route('returns.create'))->post(route('returns.store'), $payload)
            ->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'satu nomor seri'));

        $payload['items'][0]['serial_number'] = $availableSerial->serial_number;
        $this->post(route('returns.store'), $payload)
            ->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'Tersedia di Gudang'));

        $this->assertSame($initialStock, $product->refresh()->stock);
        $this->assertDatabaseMissing('return_transactions', ['reference_ticket_no' => 'RET-UJI-SERI']);
    }

    public function test_serialized_damage_moves_an_active_serial_to_quarantine(): void
    {
        $product = Product::where('sku', 'ONT-ZTE-F609')->firstOrFail();
        $serial = $product->availableSerials()->firstOrFail();
        $initialStock = (float) $product->stock;
        $initialDamaged = (float) $product->damaged_stock;
        $payload = [
            'product_id' => $product->id,
            'qty' => 1,
            'reported_by' => 'Petugas Uji',
            'reporter_type' => RecipientType::KARYAWAN->value,
            'damage_category' => DamageCategory::PHYSICAL_DEFECT->value,
            'damage_description' => 'Ditemukan retak saat pemeriksaan rak.',
            'serial_number' => $serial->serial_number,
        ];

        $this->actingAs($this->admin)->from(route('damaged-goods.create'))->post(route('damaged-goods.store'), $payload)
            ->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'Tersedia di Gudang'));

        $this->post(route('damaged-goods.store'), $payload + ['deduct_from_active_stock' => true])
            ->assertSessionHas('success');

        $this->assertSame(SerialStatus::DAMAGED, $serial->refresh()->status);
        $this->assertEquals($initialStock - 1, (float) $product->refresh()->stock);
        $this->assertEquals($initialDamaged + 1, (float) $product->damaged_stock);
    }

    public function test_opname_rejects_stale_count_and_preserves_superseded_quarantine_report(): void
    {
        $product = Product::where('sku', 'ONT-ZTE-F609')->firstOrFail();
        $legacyReport = $product->damagedGoods()->pending()->firstOrFail();
        $legacyReport->update(['qty' => 2]);
        $stock = $product->stock;
        $activeSerial = $product->availableSerials()->firstOrFail();
        $payload = [
            'product_id' => $product->id,
            'observed_mutation_id' => 0,
            'actual_stock' => 1,
            'actual_damaged_stock' => 1,
            'active_serial_numbers' => $activeSerial->serial_number,
            'damaged_serial_numbers' => $legacyReport->serial_number,
            'person_in_charge' => 'Petugas Uji',
            'notes' => 'Hasil hitung fisik dan pencocokan unit.',
        ];

        $this->actingAs($this->admin)->from(route('opname.create'))->post(route('opname.store'), $payload)
            ->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'mutasi sejak formulir dibuka'));
        $this->assertSame($stock, $product->refresh()->stock);

        $payload['observed_mutation_id'] = $product->mutations()->reorder()->max('id');
        $this->post(route('opname.store'), $payload)->assertRedirect(route('products.show', $product));

        $this->assertSame(DamagedActionTaken::RECONCILED, $legacyReport->refresh()->action_taken);
        $this->assertDatabaseHas('damaged_goods', [
            'product_id' => $product->id,
            'serial_number' => $legacyReport->serial_number,
            'qty' => 1,
            'source' => 'STOCK_OPNAME',
            'action_taken' => DamagedActionTaken::PENDING->value,
        ]);
    }

    public function test_damaged_goods_resolve_action(): void
    {
        $dmg = DamagedGood::where('action_taken', DamagedActionTaken::PENDING)->firstOrFail();

        $response = $this->actingAs($this->admin)->post(route('damaged-goods.resolve', $dmg), [
            'action_taken' => DamagedActionTaken::RMA_VENDOR->value,
            'rma_number' => 'RMA-VENDOR-TEST-123',
            'action_notes' => 'Dikirim ke distributor Huawei',
        ]);

        $response->assertRedirect();
        $dmg->refresh();
        $this->assertEquals(DamagedActionTaken::RMA_VENDOR, $dmg->action_taken);
    }

    public function test_stock_mutations_ledger_view(): void
    {
        $response = $this->actingAs($this->admin)->get(route('mutations.index'));
        $response->assertStatus(200);
        $response->assertSee('Kartu Stok Terpadu (Unified Stock Ledger)');
    }

    public function test_login_flow(): void
    {
        $response = $this->get(route('login'));
        $response->assertStatus(200);
        $response->assertSee('Gayuh Media Informatika');
        $response->assertSee('images/logo-gayuhnet.png');
        $response->assertSee('Masuk');
        $response->assertDontSee('Sistem Informasi Inventaris & Logistik Gudang ISP');
        $response->assertDontSee('Gunakan kredensial akun staf gudang atau administrator');
        $response->assertDontSee('Akses Cepat (Demo Akun)');

        $loginPost = $this->post(route('login'), [
            'email' => 'admin@gayuhmedia.id',
            'password' => 'password',
        ]);

        $loginPost->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_role_authorization_boundaries_for_admin_gudang_and_staff_gudang(): void
    {
        $product = Product::where('sku', 'ONT-ZTE-F609')->firstOrFail();
        $dmg = DamagedGood::where('action_taken', DamagedActionTaken::PENDING)->firstOrFail();

        // admin_gudang: full access except user management
        $this->actingAs($this->admin)->get(route('users.index'))->assertStatus(403);
        $this->actingAs($this->admin)->get(route('opname.index'))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('categories.index'))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('products.create'))->assertStatus(200);

        // staff_gudang: operational routes allowed, admin/master/opname/resolve denied
        $staff = User::create([
            'name' => 'Staff Operasional',
            'email' => 'staff.ops@gayuhmedia.id',
            'role' => 'staff_gudang',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->actingAs($staff)->get(route('dashboard'))->assertStatus(200);
        $this->actingAs($staff)->get(route('products.index'))->assertStatus(200);
        $this->actingAs($staff)->get(route('stock-requests.create'))->assertStatus(200);

        $this->actingAs($staff)->get(route('users.index'))->assertStatus(403);
        $this->actingAs($staff)->get(route('products.create'))->assertStatus(403);
        $this->actingAs($staff)->delete(route('products.destroy', $product))->assertStatus(403);
        $this->actingAs($staff)->post(route('categories.store'), ['name' => 'X', 'code' => 'X'])->assertStatus(403);
        $this->actingAs($staff)->post(route('opname.store'), [
            'product_id' => $product->id,
            'actual_stock' => 10,
            'actual_damaged_stock' => 0,
            'person_in_charge' => 'Staff',
        ])->assertStatus(403);
        $this->actingAs($staff)->post(route('damaged-goods.resolve', $dmg), [
            'action_taken' => DamagedActionTaken::SCRAPPED->value,
        ])->assertStatus(403);
    }

    public function test_export_over_row_limit_redirects_with_filter_and_explanation(): void
    {
        $product = Product::firstOrFail();
        $rows = [];
        for ($index = 1; $index <= 5001; $index++) {
            $rows[] = ['sku' => 'UJI-LAPORAN-'.$index, 'name' => 'Produk Uji Laporan', 'category_id' => $product->category_id, 'unit_id' => $product->unit_id];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            Product::query()->insert($chunk);
        }

        $filters = ['search' => 'Produk Uji Laporan'];
        $this->actingAs($this->admin)->get(route('export.products', $filters + ['type' => 'pdf']))
            ->assertRedirect(route('products.index', $filters))
            ->assertSessionHas('error', fn (string $error): bool => str_contains($error, '5.000 baris'));
    }

    public function test_transaction_defaults_follow_warehouse_date_at_midnight(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 18:00:00', 'UTC'), function (): void {
            $this->actingAs($this->admin)->get(route('stock-in.create'))->assertSee('value="2026-12-11"', false);
            $this->get(route('stock-requests.index'))->assertOk();
            $this->get(route('returns.create'))->assertSee('value="2026-12-11T01:00"', false);
        });
    }

    public function test_excel_export_neutralizes_formula_injection(): void
    {
        $product = Product::where('sku', 'CBL-DC-1C-MTR')->firstOrFail();

        $staff = User::factory()->create(['role' => 'staff_gudang']);
        $this->actingAs($staff)->post(route('stock-requests.store'), [
            'intent' => 'submit',
            'recipient_type' => RecipientType::TEKNISI->value,
            'picked_up_by' => '+cmd|calc',
            'technician_team_id' => TechnicianTeam::factory()->create(['leader_name' => '+cmd|calc', 'name' => 'Tim Fiber'])->id,
            'reference_ticket_no' => '@SUM(1,1)',
            'purpose' => '=SUM(1,2)',
            'transaction_date' => now()->format('Y-m-d\TH:i'),
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 1,
                ],
            ],
        ])->assertRedirect();

        $order = StockRequest::sole();
        $this->actingAs($this->admin)->post(route('stock-requests.approve', $order))->assertSessionHas('success');
        $this->actingAs($staff)->post(route('stock-requests.dispatch', $order))->assertSessionHas('success');
        $response = $this->actingAs($this->admin)->get(route('export.stock-out', ['type' => 'excel']));
        $response->assertStatus(200);

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        file_put_contents($tmpFile, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();

            // Row 5 is the newest transaction (ordered latest first); columns D(4)=picked_up_by, H(8)=ticket, I(9)=purpose
            $pickedUpCell = $sheet->getCell('D5');
            $ticketCell = $sheet->getCell('H5');
            $purposeCell = $sheet->getCell('I5');

            $this->assertEquals(DataType::TYPE_STRING, $pickedUpCell->getDataType());
            $this->assertEquals("'+cmd|calc", $pickedUpCell->getValue());

            $this->assertEquals(DataType::TYPE_STRING, $ticketCell->getDataType());
            $this->assertEquals("'@SUM(1,1)", $ticketCell->getValue());

            $this->assertEquals(DataType::TYPE_STRING, $purposeCell->getDataType());
            $this->assertEquals("'=SUM(1,2)", $purposeCell->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }
}
