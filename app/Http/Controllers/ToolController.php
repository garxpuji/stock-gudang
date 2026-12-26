<?php

namespace App\Http\Controllers;

use App\Actions\AssignToolAction;
use App\Actions\ReturnToolAction;
use App\Enums\ToolCategory;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Http\Requests\AssignToolRequest;
use App\Http\Requests\ReturnToolRequest;
use App\Http\Requests\StoreToolRequest;
use App\Http\Requests\UpdateToolRequest;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\ToolAssignment;
use App\Services\TransactionCodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ToolController extends Controller
{
    public function index(Request $request): View
    {
        $query = Tool::with(['currentTeam']);

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->input('category'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('condition')) {
            $query->where('condition', (string) $request->input('condition'));
        }

        if ($request->filled('team_id')) {
            if ($request->input('team_id') === 'warehouse') {
                $query->whereNull('current_team_id');
            } else {
                $query->where('current_team_id', (int) $request->input('team_id'));
            }
        }

        $tools = $query->orderBy('asset_code')->paginate(15)->withQueryString();
        $teams = TechnicianTeam::active()->orderBy('name')->get();

        $summary = [
            'total' => Tool::count(),
            'assigned' => Tool::where('status', ToolStatus::ASSIGNED)->count(),
            'warehouse' => Tool::where('status', ToolStatus::IN_WAREHOUSE)->count(),
            'attention' => Tool::where(function ($q) {
                $q->whereIn('status', [ToolStatus::DAMAGED->value, ToolStatus::LOST->value, ToolStatus::MAINTENANCE->value])
                    ->orWhereIn('condition', [
                        ToolCondition::NEEDS_MAINTENANCE->value,
                        ToolCondition::MINOR_DAMAGE->value,
                        ToolCondition::BROKEN->value,
                    ]);
            })->count(),
        ];

        $categories = ToolCategory::cases();
        $statuses = ToolStatus::cases();
        $conditions = ToolCondition::cases();

        return view('tools.index', compact('tools', 'teams', 'summary', 'categories', 'statuses', 'conditions'));
    }

    public function create(): View
    {
        $teams = TechnicianTeam::active()->orderBy('name')->get();
        $categories = ToolCategory::cases();
        $conditions = ToolCondition::cases();

        return view('tools.create', compact('teams', 'categories', 'conditions'));
    }

    public function store(StoreToolRequest $request, AssignToolAction $assignAction): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 401);

        try {
            $tool = DB::transaction(function () use ($request, $assignAction, $userId): Tool {
                $data = $request->validated();
                $assetCode = ! empty($data['asset_code'])
                    ? strtoupper(trim((string) $data['asset_code']))
                    : TransactionCodeGenerator::next('TL-', 'tools', 'asset_code');

                $condition = ToolCondition::from($data['condition']);
                $initialTeamId = ! empty($data['current_team_id']) ? (int) $data['current_team_id'] : null;

                $tool = Tool::create([
                    'asset_code' => $assetCode,
                    'name' => $data['name'],
                    'category' => ToolCategory::from($data['category']),
                    'brand' => $data['brand'] ?? null,
                    'model' => $data['model'] ?? null,
                    'serial_number' => $data['serial_number'] ?? null,
                    'status' => $condition === ToolCondition::BROKEN ? ToolStatus::DAMAGED : ToolStatus::IN_WAREHOUSE,
                    'condition' => $condition,
                    'current_team_id' => null,
                    'purchase_date' => $data['purchase_date'] ?? null,
                    'purchase_price' => $data['purchase_price'] ?? 0,
                    'calibration_due_at' => $data['calibration_due_at'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);

                if ($initialTeamId !== null) {
                    $assignAction->execute($tool, [
                        'technician_team_id' => $initialTeamId,
                        'condition_at_handover' => $condition->value,
                        'recipient_name' => $data['recipient_name'] ?? null,
                        'notes' => 'Penyerahan awal saat pendaftaran peralatan.',
                    ], $userId);
                }

                return $tool->fresh();
            });

            return redirect()->route('tools.show', $tool)
                ->with('success', "Peralatan [{$tool->asset_code}] {$tool->name} berhasil didaftarkan.");
        } catch (\Throwable $e) {
            return $this->handleTransactionException($e, 'tools.store_failed');
        }
    }

    public function show(Tool $tool): View
    {
        $tool->load([
            'currentTeam',
            'assignments.team',
            'assignments.fromTeam',
            'assignments.operator',
            'auditItems.audit.team',
            'auditItems.audit.auditor',
        ]);

        $teams = TechnicianTeam::active()->orderBy('name')->get();
        $conditions = ToolCondition::cases();

        return view('tools.show', compact('tool', 'teams', 'conditions'));
    }

    public function edit(Tool $tool): View
    {
        $categories = ToolCategory::cases();
        $statuses = ToolStatus::cases();
        $conditions = ToolCondition::cases();

        $deletionBlocker = $this->deletionBlocker($tool);

        return view('tools.edit', compact('tool', 'categories', 'statuses', 'conditions', 'deletionBlocker'));
    }

    public function update(UpdateToolRequest $request, Tool $tool): RedirectResponse
    {
        $data = $request->validated();
        $nextStatus = ToolStatus::from($data['status']);

        if (in_array($nextStatus, [ToolStatus::IN_WAREHOUSE, ToolStatus::RETIRED], true)) {
            $data['current_team_id'] = null;
        }

        $tool->update($data);

        return redirect()->route('tools.show', $tool)
            ->with('success', "Data peralatan [{$tool->asset_code}] berhasil diperbarui.");
    }

    public function destroy(Tool $tool): RedirectResponse
    {
        $blocker = $this->deletionBlocker($tool);
        if ($blocker !== null) {
            return back()->with('error', $blocker);
        }

        $label = "[{$tool->asset_code}] {$tool->name}";
        $tool->delete();

        return redirect()->route('tools.index')
            ->with('success', "Peralatan {$label} berhasil dihapus.");
    }

    /** Reason the tool cannot be deleted, or null when it can. */
    private function deletionBlocker(Tool $tool): ?string
    {
        return match (true) {
            $tool->current_team_id !== null => 'Peralatan masih dipegang oleh tim. Kembalikan ke gudang terlebih dahulu.',
            $tool->auditItems()->exists() => 'Peralatan sudah tercatat di riwayat audit. Ubah status menjadi Afkir alih-alih menghapusnya.',
            default => null,
        };
    }

    public function assign(AssignToolRequest $request, Tool $tool, AssignToolAction $action): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 401);

        try {
            $assignment = $action->execute($tool, $request->validated(), $userId);

            return redirect()->route('tools.show', $tool)
                ->with('success', "Serah terima [{$assignment->assignment_code}] berhasil dicatat ke {$assignment->team?->name}.");
        } catch (\Throwable $e) {
            return $this->handleTransactionException($e, 'tools.assign_failed');
        }
    }

    public function returnToWarehouse(ReturnToolRequest $request, Tool $tool, ReturnToolAction $action): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 401);

        try {
            $assignment = $action->execute($tool, $request->validated(), $userId);

            return redirect()->route('tools.show', $tool)
                ->with('success', "Pengembalian [{$assignment->assignment_code}] ke gudang berhasil dicatat.");
        } catch (\Throwable $e) {
            return $this->handleTransactionException($e, 'tools.return_failed');
        }
    }

    public function printBast(ToolAssignment $assignment): Response
    {
        $assignment->load(['tool', 'team', 'fromTeam', 'operator']);
        $filename = 'BAST_'.$assignment->assignment_code.'.pdf';

        $pdf = Pdf::loadView('exports.pdf.tool-bast', compact('assignment'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream($filename);
    }
}
