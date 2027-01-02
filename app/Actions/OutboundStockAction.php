<?php

namespace App\Actions;

use App\Enums\MutationType;
use App\Enums\RecipientType;
use App\Enums\SerialStatus;
use App\Enums\StockRequestStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidSerialException;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockMutation;
use App\Models\StockOutItem;
use App\Models\StockOutItemSerial;
use App\Models\StockOutTransaction;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\FieldLedger;
use App\Services\PersonalRequests;
use App\Services\TransactionCodeGenerator;
use Illuminate\Support\Facades\DB;

class OutboundStockAction
{
    /**
     * Dispatch goods to Field Technicians or Internal Employees
     *
     * @throws InsufficientStockException
     * @throws InvalidSerialException
     */
    public function execute(StockRequest $request, User $actor, array $serialsByProduct = [], ?string $technicianCode = null): StockOutTransaction
    {
        abort_unless($actor->canHandleStockRequests(), 403);

        return DB::transaction(function () use ($request, $actor, $serialsByProduct, $technicianCode) {
            $approved = StockRequest::lockForUpdate()->findOrFail($request->id);
            if ($approved->status !== StockRequestStatus::APPROVED || ! $approved->reviewed_by
                || $approved->reviewed_by === $approved->created_by) {
                throw new \DomainException('Hanya permintaan yang sudah disetujui dan belum diserahkan yang bisa diproses.');
            }
            if ($approved->technician_id) {
                app(PersonalRequests::class)->recheck($approved, $approved->reviewed_by, $technicianCode);
            } else {
                $approved->verifyRecipient();
            }
            if (array_diff(array_keys($serialsByProduct), $approved->items->pluck('product_id')->all())) {
                throw new InvalidSerialException('Nomor seri tidak sesuai dengan barang yang disetujui.');
            }

            $userId = $actor->id;
            $data = $approved->only($approved->getFillable());
            $date = now();
            $code = TransactionCodeGenerator::next('OUT-'.$date->format('Ym').'-', 'stock_out_transactions');

            $recipientType = $approved->recipient_type;

            $transaction = StockOutTransaction::create([
                'stock_request_id' => $approved->id,
                'transaction_code' => $code,
                'recipient_type' => $recipientType,
                'picked_up_by' => trim($data['picked_up_by']),
                'recipient_department_or_team' => trim($data['recipient_department_or_team']),
                'recipient_phone' => $data['recipient_phone'] ?? null,
                'reference_ticket_no' => $data['reference_ticket_no'] ?? null,
                'purpose' => trim($data['purpose']),
                'keterangan_pengeluaran' => $data['keterangan_pengeluaran'] ?? null,
                'dispatched_by_user_id' => $userId,
                'transaction_date' => $date,
                'status' => 'COMPLETED',
                'total_items' => $approved->items->count(),
            ]);

            $mutationType = ($recipientType === RecipientType::TEKNISI)
                ? MutationType::OUTBOUND_TEKNISI
                : MutationType::OUTBOUND_KARYAWAN;

            foreach ($approved->items as $item) {
                $qty = (float) $item['qty'];

                /** @var Product $product */
                $product = Product::where('id', $item['product_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $previousStock = (float) $product->stock;

                if ($previousStock < $qty) {
                    throw new InsufficientStockException(
                        $product->name,
                        $qty,
                        $previousStock
                    );
                }

                $product->releaseReservation($qty);
                $newStock = round($previousStock - $qty, 2);
                $product->checkReservedStock($newStock);

                $serialIds = array_map('intval', $serialsByProduct[$product->id] ?? []);
                if ($product->has_serial_number) {
                    if (floor($qty) != $qty) {
                        throw new InvalidSerialException("Kuantitas keluar untuk perangkat berserial '{$product->name}' harus berupa bilangan bulat.");
                    }

                    if (count($serialIds) !== (int) $qty) {
                        throw new InvalidSerialException('Jumlah Serial Number yang dipilih ('.count($serialIds).') harus sesuai dengan kuantitas keluar ('.(int) $qty.") untuk produk '{$product->name}'.");
                    }

                    $serials = ProductSerial::whereIn('id', $serialIds)
                        ->where('product_id', $product->id)
                        ->lockForUpdate()
                        ->get();

                    if ($serials->count() !== count($serialIds)) {
                        throw new InvalidSerialException("Satu atau lebih Serial Number yang dipilih tidak valid untuk produk '{$product->name}'.");
                    }

                    foreach ($serials as $serial) {
                        if ($serial->status !== SerialStatus::AVAILABLE) {
                            throw new InvalidSerialException("Serial Number '{$serial->serial_number}' tidak berstatus AVAILABLE (Status saat ini: {$serial->status->value}).");
                        }
                    }
                } elseif (! empty($serialIds)) {
                    throw new InvalidSerialException("Produk '{$product->name}' tidak menggunakan pelacakan Serial Number.");
                }

                $product->stock = $newStock;
                $product->save();

                $outItem = StockOutItem::create([
                    'stock_out_transaction_id' => $transaction->id,
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'notes' => $item['notes'] ?? null,
                ]);

                if ($product->has_serial_number && ! empty($serialIds)) {
                    foreach ($serialIds as $serialId) {
                        ProductSerial::where('id', $serialId)
                            ->where('product_id', $product->id)
                            ->where('status', SerialStatus::AVAILABLE)
                            ->update([
                                'status' => SerialStatus::ISSUED,
                                'last_recipient' => $data['picked_up_by']." ({$data['recipient_department_or_team']})",
                                'last_ticket_no' => $data['reference_ticket_no'] ?? null,
                            ]);

                        StockOutItemSerial::create([
                            'stock_out_item_id' => $outItem->id,
                            'product_serial_id' => $serialId,
                        ]);
                    }
                }

                StockMutation::create([
                    'product_id' => $product->id,
                    'mutation_type' => $mutationType,
                    'qty' => -$qty,
                    'previous_stock' => $previousStock,
                    'current_stock' => $newStock,
                    'previous_damaged_stock' => (float) $product->damaged_stock,
                    'current_damaged_stock' => (float) $product->damaged_stock,
                    'system_operator_id' => $userId,
                    'person_in_charge' => $data['picked_up_by']." ({$data['recipient_department_or_team']})",
                    'reference_table' => 'stock_out_transactions',
                    'reference_id' => $transaction->id,
                    'reference_ticket_no' => $data['reference_ticket_no'] ?? null,
                    'remarks' => "Pengeluaran Barang [{$code}] untuk {$data['picked_up_by']} - Keperluan: {$data['purpose']}".(! empty($data['reference_ticket_no']) ? " (Ref: {$data['reference_ticket_no']})" : ''),
                ]);
            }

            if ($approved->technician_id) {
                app(FieldLedger::class)->issue($approved->technician_id, $transaction);
            }

            $approved->status = StockRequestStatus::COMPLETED;
            $approved->record($actor, $code);

            return $transaction->load(['items.product.unit', 'items.serials', 'dispatchedBy']);
        }, 3);
    }
}
