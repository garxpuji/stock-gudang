<?php

namespace App\Actions;

use App\Enums\StockRequestStatus as Status;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidSerialException;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\PersonalRequests;
use App\Services\TransactionCodeGenerator;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class StockRequestWorkflow
{
    public function saveDraft(User $actor, array $data, ?StockRequest $draft = null): StockRequest
    {
        abort_unless($actor->canHandleStockRequests(), 403);

        return DB::transaction(function () use ($actor, $data, $draft) {
            if ($draft) {
                $request = StockRequest::lockForUpdate()->findOrFail($draft->id);
                abort_unless($request->canEdit($actor), 403);
            } else {
                $request = new StockRequest;
                $request->code = TransactionCodeGenerator::next('REQ-'.now()->format('Ym').'-', 'stock_requests', 'code');
                $request->created_by = $actor->id;
                $request->status = Status::DRAFT;
            }

            $request->fill(Arr::except($data, ['items', 'intent']) + ['recipient_phone' => null]);
            $request->verifyRecipient(array_column($data['items'], 'product_id'));
            $request->save();
            $request->items()->delete();
            $request->items()->createMany($data['items']);
            $request->record($actor, $draft ? 'Draft diperbarui' : 'Draft dibuat');

            if (($data['intent'] ?? 'draft') === 'submit') {
                $this->sendToAdmin($request, $actor);
            }

            return $request;
        }, 3);
    }

    public function submit(StockRequest $draft, User $actor): void
    {
        DB::transaction(function () use ($draft, $actor) {
            $request = StockRequest::lockForUpdate()->findOrFail($draft->id);
            abort_unless($request->canEdit($actor), 403);
            $request->verifyRecipient();
            $this->sendToAdmin($request, $actor);
        }, 3);
    }

    private function sendToAdmin(StockRequest $request, User $actor): void
    {
        // Both the stock ledger and serial register store the full recipient in a VARCHAR(255).
        if (mb_strlen($request->picked_up_by.' ('.$request->recipient_department_or_team.')') > 255) {
            throw new DomainException('Gabungan nama pemohon dan tim terlalu panjang. Gunakan maksimal 252 karakter.');
        }
        $this->checkStock($request, reserve: false);
        $request->submitted_at = now();
        $request->status = Status::PENDING;
        $request->record($actor);
    }

    public function review(StockRequest $request, User $actor, bool $approve, ?string $reason = null): void
    {
        DB::transaction(function () use ($request, $actor, $approve, $reason) {
            $locked = StockRequest::lockForUpdate()->findOrFail($request->id);
            abort_unless($locked->canReview($actor), 403);
            if ($approve) {
                if ($locked->technician_id) {
                    app(PersonalRequests::class)->recheck($locked, $actor->id);
                } else {
                    $locked->verifyRecipient();
                }
                $this->checkStock($locked, reserve: true);
            } elseif (blank($reason)) {
                throw new DomainException('Alasan penolakan wajib diisi.');
            }

            $locked->reviewed_by = $actor->id;
            $locked->reviewed_at = now();
            $locked->status = $approve ? Status::APPROVED : Status::REJECTED;
            $locked->record($actor, $reason);
        }, 3);
    }

    private function checkStock(StockRequest $request, bool $reserve): void
    {
        // Always take product locks in product_id order, also used at handover and cancellation.
        foreach ($request->items as $item) {
            $product = Product::lockForUpdate()->findOrFail($item->product_id);
            $qty = (float) $item->qty;
            if ($qty > $product->available_stock) {
                throw new InsufficientStockException($product->name, $qty, $product->available_stock);
            }
            if ($product->has_serial_number) {
                if (floor($qty) !== $qty) {
                    throw new InvalidSerialException("Jumlah {$product->name} harus bilangan bulat.");
                }
                if ($reserve && $product->availableSerials()->lockForUpdate()->count() < (float) $product->reserved_stock + $qty) {
                    throw new InvalidSerialException("Nomor seri {$product->name} yang tersedia tidak cukup.");
                }
            }
            if ($reserve) {
                $product->reserved_stock = round((float) $product->reserved_stock + $qty, 2);
                $product->save();
            }
        }
    }

    public function cancel(StockRequest $request, User $actor, string $reason): void
    {
        DB::transaction(function () use ($request, $actor, $reason) {
            $locked = StockRequest::lockForUpdate()->findOrFail($request->id);
            abort_unless($locked->canCancel($actor), 403);
            if ($locked->status === Status::APPROVED) {
                foreach ($locked->items as $item) {
                    $product = Product::lockForUpdate()->findOrFail($item->product_id);
                    $product->releaseReservation((float) $item->qty);
                    $product->save();
                }
            }
            $locked->status = Status::CANCELLED;
            $locked->record($actor, $reason);
        }, 3);
    }
}
