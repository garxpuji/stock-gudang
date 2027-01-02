<?php

namespace App\Http\Controllers;

use App\Enums\DamagedActionTaken;
use App\Enums\RecipientType;
use App\Enums\ToolStatus;
use App\Models\Category;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\ReturnTransaction;
use App\Models\StockInTransaction;
use App\Models\StockMutation;
use App\Models\StockOutTransaction;
use App\Models\StockRequest;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\ToolAudit;
use App\Models\ToolAuditItem;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->user()->canAccessWarehouse()) {
            return redirect()->route($request->user()->homeRoute());
        }

        $startOfMonth = Carbon::now()->startOfMonth();
        $requestCounts = StockRequest::whereIn('status', ['PENDING', 'APPROVED'])
            ->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');

        // KPI Counts
        $totalProducts = Product::count();
        $totalActiveStockSum = Product::sum('stock');
        $lowStockCount = Product::lowStock()->count();
        $outOfStockCount = Product::outOfStock()->count();
        $damagedStockCount = DamagedGood::pending()->count();

        // Monthly Flow Counts
        $monthlyInboundCount = StockInTransaction::where('transaction_date', '>=', $startOfMonth)->count();
        $monthlyOutboundTeknisiCount = StockOutTransaction::where('transaction_date', '>=', $startOfMonth)
            ->where('recipient_type', RecipientType::TEKNISI)
            ->count();
        $monthlyReturnsCount = ReturnTransaction::where('transaction_date', '>=', $startOfMonth)->count();

        // Urgent attention lists
        $criticalStockProducts = Product::with(['category', 'unit', 'location'])
            ->where(function ($q) {
                $q->whereColumn('stock', '<=', 'min_stock')
                    ->orWhere('stock', '<=', 0);
            })
            ->orderBy('stock', 'asc')
            ->take(6)
            ->get();

        $pendingDamagedGoods = DamagedGood::with(['product.unit'])
            ->where('action_taken', DamagedActionTaken::PENDING)
            ->latest('reported_at')
            ->take(5)
            ->get();

        $recentDispatches = StockOutTransaction::with(['items.product', 'dispatchedBy'])
            ->latest('transaction_date')
            ->take(5)
            ->get();

        $recentMutations = StockMutation::with(['product.unit', 'systemOperator'])
            ->latest('created_at')
            ->take(8)
            ->get();

        // Category breakdown (SQL aggregate to avoid N+1 / memory load)
        $categoriesBreakdown = Category::withCount('products')
            ->withSum('products as total_stock', 'stock')
            ->withSum('products as total_damaged', 'damaged_stock')
            ->get()
            ->map(function ($cat) {
                return [
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'code' => $cat->code,
                    'products_count' => $cat->products_count,
                    'total_stock' => (float) ($cat->total_stock ?? 0),
                    'total_damaged' => (float) ($cat->total_damaged ?? 0),
                ];
            });

        $totalToolsCount = Tool::count();
        $assignedToolsCount = Tool::where('status', ToolStatus::ASSIGNED)->count();
        $pendingToolAuditIssues = ToolAuditItem::pendingFollowup()->count();
        $activeTeamsCount = TechnicianTeam::active()->count();
        $auditedTeamIdsThisMonth = ToolAudit::where('audited_at', '>=', $startOfMonth)
            ->distinct()
            ->pluck('technician_team_id');
        $teamsAuditedThisMonth = $auditedTeamIdsThisMonth->count();

        $unauditedTeamsThisMonth = TechnicianTeam::active()
            ->withCount(['activeTools as held_tools_count'])
            ->whereHas('activeTools')
            ->whereNotIn('id', $auditedTeamIdsThisMonth)
            ->orderBy('name')
            ->take(5)
            ->get();

        return view('dashboard.index', compact(
            'totalProducts',
            'requestCounts',
            'totalActiveStockSum',
            'lowStockCount',
            'outOfStockCount',
            'damagedStockCount',
            'monthlyInboundCount',
            'monthlyOutboundTeknisiCount',
            'monthlyReturnsCount',
            'criticalStockProducts',
            'pendingDamagedGoods',
            'recentDispatches',
            'recentMutations',
            'categoriesBreakdown',
            'totalToolsCount',
            'assignedToolsCount',
            'pendingToolAuditIssues',
            'activeTeamsCount',
            'teamsAuditedThisMonth',
            'unauditedTeamsThisMonth'
        ));
    }
}
