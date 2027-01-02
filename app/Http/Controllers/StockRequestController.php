<?php

namespace App\Http\Controllers;

use App\Actions\OutboundStockAction;
use App\Actions\StockRequestWorkflow;
use App\Enums\StockRequestStatus as Status;
use App\Http\Requests\SaveStockRequest;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\TechnicianTeam;
use App\Services\PersonalRequests;
use App\Support\SqlLike;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class StockRequestController extends Controller
{
    public function __construct(private StockRequestWorkflow $workflow) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(Status::class)],
            'search' => 'nullable|string|max:255',
        ]);
        $query = StockRequest::query();

        if ($request->filled('search')) {
            $like = SqlLike::contains($filters['search']);
            $query->where(function ($q) use ($like) {
                $q->where('code', 'like', $like)->orWhere('picked_up_by', 'like', $like)
                    ->orWhere('recipient_department_or_team', 'like', $like)
                    ->orWhere('reference_ticket_no', 'like', $like)
                    ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', $like)->orWhere('sku', 'like', $like));
            });
        }
        $counts = (clone $query)->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        if ($request->filled('status')) {
            $query->where('status', $filters['status']);
        }
        $requests = $query->with(['creator', 'reviewer', 'stockOut'])->withCount('items')
            ->latest('updated_at')->latest('id')->paginate(15)->withQueryString();

        return view('stock_requests.index', compact('requests', 'counts'));
    }

    public function create(): View
    {
        return $this->form(new StockRequest);
    }

    public function edit(StockRequest $stockRequest, Request $request): View
    {
        abort_unless($stockRequest->canEdit($request->user()), 403);

        return $this->form($stockRequest);
    }

    private function form(StockRequest $stockRequest): View
    {
        $products = Product::with('unit')->orderBy('name')->get();
        $personalProducts = DB::table('field_group_products')->pluck('product_id')->flip();
        $rows = $stockRequest->exists ? $stockRequest->items->toArray() : [];
        if (! $stockRequest->exists && request()->integer('product')) {
            $rows[] = ['product_id' => request()->integer('product'), 'qty' => 1];
        }

        $teams = TechnicianTeam::active()->orderBy('name')->orderBy('code')
            ->get(['id', 'code', 'name', 'leader_name', 'members', 'phone']);

        return view('stock_requests.form', compact('products', 'stockRequest', 'rows', 'teams', 'personalProducts'));
    }

    public function save(SaveStockRequest $request, ?StockRequest $stockRequest = null): RedirectResponse
    {
        try {
            $saved = $this->workflow->saveDraft($request->user(), $request->validated(), $stockRequest);

            return to_route('stock-requests.show', $saved)->with('success', $saved->status === Status::DRAFT
                ? 'Draft disimpan.' : 'Permintaan dikirim ke admin gudang.');
        } catch (Throwable $e) {
            return $this->handleTransactionException($e, 'stock_requests.save_failed');
        }
    }

    public function show(StockRequest $stockRequest, Request $request): View
    {
        $stockRequest->load(['items.product.unit', 'creator', 'reviewer', 'logs.actor', 'stockOut']);
        if ($stockRequest->status === Status::APPROVED && $request->user()->canHandleStockRequests()) {
            $stockRequest->items->loadMissing('product.availableSerials');
        }

        $quotas = [];
        if ($stockRequest->technician_id && in_array($stockRequest->status, [Status::PENDING, Status::APPROVED], true)) {
            $products = $stockRequest->items->pluck('product_id')->all();
            $quotas = array_filter(app(PersonalRequests::class)->quota($stockRequest->technician_id),
                fn ($quota) => array_intersect($products, $quota['product_ids']));
        }

        return view('stock_requests.show', compact('stockRequest', 'quotas'));
    }

    public function submit(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        return $this->change($stockRequest, fn () => $this->workflow->submit($stockRequest, $request->user()));
    }

    public function approve(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        return $this->change($stockRequest, fn () => $this->workflow->review($stockRequest, $request->user(), true));
    }

    public function reject(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $reason = $this->reason($request);

        return $this->change($stockRequest, fn () => $this->workflow->review($stockRequest, $request->user(), false, $reason));
    }

    public function cancel(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $reason = $this->reason($request);

        return $this->change($stockRequest, fn () => $this->workflow->cancel($stockRequest, $request->user(), $reason));
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => 'required|string|max:500'], [
            'reason.required' => 'Alasan wajib diisi.',
        ])['reason'];
    }

    private function change(StockRequest $stockRequest, callable $transition): RedirectResponse
    {
        try {
            $transition();

            return to_route('stock-requests.show', $stockRequest)->with('success', 'Status permintaan diperbarui.');
        } catch (Throwable $e) {
            return $this->handleTransactionException($e, 'stock_requests.transition_failed');
        }
    }

    public function dispatchGoods(Request $request, StockRequest $stockRequest, OutboundStockAction $action): RedirectResponse
    {
        $data = $request->validate([
            'serials' => 'sometimes|array',
            'serials.*' => 'array',
            'serials.*.*' => 'integer|distinct|min:1',
            'items' => 'prohibited',
            'picked_up_by' => 'prohibited',
            'technician_id' => 'prohibited',
            'field_account_id' => 'prohibited',
            'technician_code' => [Rule::requiredIf((bool) $stockRequest->technician_id), 'nullable', 'string', 'max:255'],
        ]);
        try {
            $tx = $action->execute($stockRequest, $request->user(), $data['serials'] ?? [], $data['technician_code'] ?? null);

            return to_route('stock-out.show', $tx)->with('success', "Serah terima {$tx->transaction_code} berhasil dicatat.");
        } catch (Throwable $e) {
            return $this->handleTransactionException($e, 'stock_requests.dispatch_failed');
        }
    }
}
