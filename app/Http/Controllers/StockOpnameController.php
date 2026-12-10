<?php

namespace App\Http\Controllers;

use App\Actions\StockOpnameAction;
use App\Http\Requests\StockOpnameRequest;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class StockOpnameController extends Controller
{
    public function index(Request $request): View
    {
        $query = Product::with(['category', 'unit', 'location']);

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        $products = $query->orderBy('name')->paginate(15)->withQueryString();

        return view('opname.index', compact('products'));
    }

    public function create(Request $request): View
    {
        $products = Product::with(['category', 'unit', 'location'])->withMax('mutations', 'id')->orderBy('name')->get();
        $selectedProduct = $products->find((int) $request->old('product_id', $request->integer('product_id')));

        return view('opname.create', compact('products', 'selectedProduct'));
    }

    public function store(StockOpnameRequest $request, StockOpnameAction $action): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 401);

        try {
            $product = $action->execute($request->validated(), $userId);
            Cache::forget('nav.pending_damaged_count');

            return redirect()->route('products.show', $product)
                ->with('success', "Penyesuaian stok opname untuk '{$product->name}' berhasil disimpan.");
        } catch (\Throwable $e) {
            return $this->handleTransactionException($e, 'opname.store_failed');
        }
    }
}
