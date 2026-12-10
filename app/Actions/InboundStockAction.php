<?php

namespace App\Actions;

use App\Enums\MutationType;
use App\Enums\SerialStatus;
use App\Exceptions\InvalidSerialException;
use App\Models\Product;
use App\Models\StockInItem;
use App\Models\StockInTransaction;
use App\Models\StockMutation;
use App\Services\TransactionCodeGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class InboundStockAction
{
    /**
     * Process inbound stock from supplier / distributor
     */
    public function execute(array $data, int $userId): StockInTransaction
    {
        return DB::transaction(function () use ($data, $userId) {
            $date = ! empty($data['transaction_date']) ? Carbon::parse($data['transaction_date']) : Carbon::now();
            $code = TransactionCodeGenerator::next('IN-'.$date->format('Ym').'-', 'stock_in_transactions');

            $totalItems = 0;
            $totalCost = 0.00;

            $transaction = StockInTransaction::create([
                'transaction_code' => $code,
                'supplier_id' => $data['supplier_id'] ?? null,
                'supplier_name' => $data['supplier_name'] ?? null,
                'po_number' => $data['po_number'] ?? null,
                'vendor_delivery_order_no' => $data['vendor_delivery_order_no'] ?? null,
                'courier_or_driver_name' => $data['courier_or_driver_name'] ?? null,
                'transaction_date' => $date->toDateString(),
                'received_by_user_id' => $userId,
                'notes' => $data['notes'] ?? null,
                'total_items' => 0,
                'total_cost' => 0.00,
            ]);

            foreach ($data['items'] as $item) {
                $qty = (float) $item['qty'];
                $costPrice = isset($item['cost_price']) ? (float) $item['cost_price'] : 0.00;
                $subtotal = $qty * $costPrice;

                /** @var Product $product */
                $product = Product::where('id', $item['product_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $serials = $this->serialsFromItem($item);
                if ($product->has_serial_number && floor($qty) !== $qty) {
                    throw new InvalidSerialException("Jumlah masuk untuk '{$product->name}' harus berupa bilangan bulat.");
                }

                if ($product->has_serial_number && count($serials) !== (int) $qty) {
                    throw new InvalidSerialException("Isi {$qty} nomor seri untuk '{$product->name}', satu per unit. Nomor seri yang diisi: ".count($serials).'.');
                }

                foreach ($serials as $attributes) {
                    $serial = $product->serials()->lockForUpdate()->firstOrNew([
                        'serial_number' => $attributes['serial_number'],
                    ]);

                    if ($product->has_serial_number && $serial->exists) {
                        throw new InvalidSerialException("Nomor seri '{$serial->serial_number}' sudah terdaftar untuk '{$product->name}'. Periksa kembali nomor seri yang diisi.");
                    }

                    unset($attributes['serial_number']);
                    $serial->fill($attributes + [
                        'status' => SerialStatus::AVAILABLE,
                        'notes' => 'Penerimaan masuk via '.$code,
                    ])->save();
                }

                $previousStock = (float) $product->stock;
                $newStock = $previousStock + $qty;

                $product->stock = $newStock;
                if ($costPrice > 0) {
                    $product->cost_price = $costPrice;
                }
                $product->save();

                StockInItem::create([
                    'stock_in_transaction_id' => $transaction->id,
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'cost_price' => $costPrice,
                    'subtotal' => $subtotal,
                    'serial_numbers' => $serials === [] ? null : implode(', ', array_column($serials, 'serial_number')),
                    'notes' => $item['notes'] ?? null,
                ]);

                StockMutation::create([
                    'product_id' => $product->id,
                    'mutation_type' => MutationType::INBOUND,
                    'qty' => $qty,
                    'previous_stock' => $previousStock,
                    'current_stock' => $newStock,
                    'previous_damaged_stock' => (float) $product->damaged_stock,
                    'current_damaged_stock' => (float) $product->damaged_stock,
                    'system_operator_id' => $userId,
                    'person_in_charge' => $data['courier_or_driver_name'] ?? ($data['supplier_name'] ?? 'Vendor / Supplier'),
                    'reference_table' => 'stock_in_transactions',
                    'reference_id' => $transaction->id,
                    'reference_ticket_no' => $data['po_number'] ?? ($data['vendor_delivery_order_no'] ?? null),
                    'remarks' => "Barang Masuk Inbound [{$code}] dari ".($data['supplier_name'] ?? 'Vendor').(! empty($data['vendor_delivery_order_no']) ? " (SJ: {$data['vendor_delivery_order_no']})" : ''),
                ]);

                $totalItems += 1;
                $totalCost += $subtotal;
            }

            $transaction->update([
                'total_items' => $totalItems,
                'total_cost' => $totalCost,
            ]);

            return $transaction->load(['items.product', 'supplier', 'receivedBy']);
        }, 3);
    }

    /**
     * @return list<array{serial_number: string, mac_address?: string|null}>
     */
    private function serialsFromItem(array $item): array
    {
        $hasStructuredSerials = ! empty($item['serials']) && is_array($item['serials']);
        $input = $hasStructuredSerials ? $item['serials'] : ($item['serial_numbers'] ?? []);
        $values = is_array($input) ? $input : preg_split('/[\r\n,;]+/', (string) $input);
        $serials = [];

        foreach ($values as $value) {
            $number = trim((string) (is_array($value) ? ($value['serial_number'] ?? '') : $value));
            if ($number === '') {
                continue;
            }
            if (mb_strlen($number) > 255) {
                throw new InvalidSerialException('Nomor seri maksimal 255 karakter.');
            }

            $attributes = ['serial_number' => $number];
            if ($hasStructuredSerials) {
                $attributes['mac_address'] = trim((string) ($value['mac_address'] ?? '')) ?: null;
            }
            $serials[] = $attributes;
        }

        return $serials;
    }
}
