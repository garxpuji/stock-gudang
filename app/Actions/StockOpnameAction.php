<?php

namespace App\Actions;

use App\Enums\DamageCategory;
use App\Enums\DamagedActionTaken;
use App\Enums\MutationType;
use App\Enums\SerialStatus;
use App\Exceptions\InvalidSerialException;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\StockMutation;
use App\Services\FieldLedger;
use App\Services\TransactionCodeGenerator;
use DomainException;
use Illuminate\Support\Facades\DB;

class StockOpnameAction
{
    /**
     * Reconcile physical warehouse stock with system inventory (Stock Opname)
     */
    public function execute(array $data, int $userId): Product
    {
        return DB::transaction(function () use ($data, $userId) {
            /** @var Product $product */
            $product = Product::where('id', $data['product_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (isset($data['observed_mutation_id']) && (int) $data['observed_mutation_id'] !== (int) $product->mutations()->reorder()->max('id')) {
                throw new DomainException('Ada mutasi sejak formulir dibuka. Cocokkan kembali hasil hitung fisik dengan saldo terbaru sebelum menyimpan.');
            }

            $prevStock = (float) $product->stock;
            $prevDamaged = (float) $product->damaged_stock;

            $actualStock = (float) $data['actual_stock'];
            $product->checkReservedStock($actualStock);
            $actualDamaged = isset($data['actual_damaged_stock'])
                ? (float) $data['actual_damaged_stock']
                : $prevDamaged;
            $personInCharge = ! empty($data['person_in_charge'])
                ? trim($data['person_in_charge'])
                : 'Auditor Gudang';

            if ($product->has_serial_number) {
                $this->reconcileSerials($product, $data, $actualStock, $actualDamaged, $personInCharge, $userId);
            }

            $diffStock = $actualStock - $prevStock;
            $diffDamaged = $actualDamaged - $prevDamaged;

            $product->stock = $actualStock;
            $product->damaged_stock = $actualDamaged;
            $product->save();

            $signStock = $diffStock >= 0 ? "+{$diffStock}" : (string) $diffStock;
            $signDamaged = $diffDamaged >= 0 ? "+{$diffDamaged}" : (string) $diffDamaged;

            StockMutation::create([
                'product_id' => $product->id,
                'mutation_type' => MutationType::OPNAME_ADJUSTMENT,
                'qty' => $diffStock,
                'previous_stock' => $prevStock,
                'current_stock' => $actualStock,
                'previous_damaged_stock' => $prevDamaged,
                'current_damaged_stock' => $actualDamaged,
                'system_operator_id' => $userId,
                'person_in_charge' => $personInCharge,
                'reference_table' => 'products',
                'reference_id' => $product->id,
                'reference_ticket_no' => $data['reference_doc_no'] ?? null,
                'remarks' => "Penyesuaian Stok Opname: Stok aktif ({$signStock}), Rusak ({$signDamaged}). Catatan: ".($data['notes'] ?? 'Pencocokan fisik berkala'),
            ]);

            return $product->load(['category', 'unit', 'location']);
        }, 3);
    }

    private function reconcileSerials(Product $product, array $data, float $actualStock, float $actualDamaged, string $auditor, int $userId): void
    {
        $activeNumbers = $this->parseSerials($data['active_serial_numbers'] ?? '');
        $damagedNumbers = $this->parseSerials($data['damaged_serial_numbers'] ?? '');

        if ((float) count($activeNumbers) !== $actualStock || (float) count($damagedNumbers) !== $actualDamaged) {
            throw new InvalidSerialException('Jumlah nomor seri aktif dan karantina harus sesuai dengan masing-masing hasil hitung fisik.');
        }

        $pending = DamagedGood::pending()->where('product_id', $product->id)->orderBy('id')->lockForUpdate()->get();
        $pendingByNumber = $pending->groupBy(fn (DamagedGood $report): string => mb_strtolower(trim($report->serial_number ?? '')));
        $seen = [];
        $keptReports = [];
        $now = now();
        $reference = $data['reference_doc_no'] ?? null;
        $note = 'Stok opname oleh '.$auditor.($reference ? " ({$reference})" : '').'.';
        $notes = trim($note.' '.($data['notes'] ?? ''));

        foreach ([SerialStatus::AVAILABLE->value => $activeNumbers, SerialStatus::DAMAGED->value => $damagedNumbers] as $status => $numbers) {
            foreach ($numbers as $number) {
                $serial = $product->serials()->lockForUpdate()->firstOrNew(['serial_number' => $number]);
                if (($serial->exists && isset($seen[$serial->id])) || in_array($serial->status, [SerialStatus::RMA, SerialStatus::SCRAPPED], true)) {
                    throw new InvalidSerialException("Periksa nomor seri '{$number}'. Nomor harus unik dan tidak berstatus RMA atau afkir.");
                }

                if (! $serial->exists || $serial->status->value !== $status) {
                    FieldLedger::assertNotTracked($serial);
                    $serial->fill(['status' => $status, 'notes' => $note])->save();
                }
                $seen[$serial->id] = true;

                if ($status === SerialStatus::DAMAGED->value) {
                    $report = $pendingByNumber->get(mb_strtolower($serial->serial_number))?->first(fn (DamagedGood $entry): bool => (float) $entry->qty === 1.0);
                    if ($report) {
                        $keptReports[$report->id] = true;
                    } else {
                        DamagedGood::create([
                            'code' => TransactionCodeGenerator::next('DMG-'.$now->format('Ym').'-', 'damaged_goods', 'code'),
                            'product_id' => $product->id,
                            'serial_number' => $serial->serial_number,
                            'mac_address' => $serial->mac_address,
                            'qty' => 1,
                            'reported_at' => $now,
                            'reported_by' => $auditor,
                            'damage_category' => DamageCategory::PHYSICAL_DEFECT,
                            'damage_description' => $notes,
                            'source' => 'STOCK_OPNAME',
                            'action_taken' => DamagedActionTaken::PENDING,
                        ]);
                    }
                }
            }
        }

        $product->serials()->whereIn('status', [SerialStatus::AVAILABLE, SerialStatus::DAMAGED])
            ->whereIntegerNotInRaw('id', array_keys($seen))
            ->update(['status' => SerialStatus::MISSING, 'notes' => $note]);

        foreach ($pending as $report) {
            if (! isset($keptReports[$report->id])) {
                $report->update([
                    'action_taken' => DamagedActionTaken::RECONCILED,
                    'action_date' => $now,
                    'action_notes' => $notes,
                    'resolved_by_user_id' => $userId,
                ]);
            }
        }
    }

    /** @return list<string> */
    private function parseSerials(string $input): array
    {
        $numbers = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $input)), fn (string $number): bool => $number !== ''));

        foreach ($numbers as $number) {
            if (mb_strlen($number) > 255) {
                throw new InvalidSerialException('Nomor seri maksimal 255 karakter.');
            }
        }

        return $numbers;
    }
}
