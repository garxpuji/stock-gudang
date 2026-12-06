<?php

namespace App\Http\Controllers;

use App\Actions\RecordToolAuditAction;
use App\Actions\ResolveToolAuditItemAction;
use App\Enums\AuditFollowupStatus;
use App\Enums\AuditPresenceStatus;
use App\Enums\ToolAuditType;
use App\Enums\ToolCondition;
use App\Enums\ToolStatus;
use App\Http\Requests\ResolveToolAuditItemRequest;
use App\Http\Requests\StoreToolAuditRequest;
use App\Models\TechnicianTeam;
use App\Models\Tool;
use App\Models\ToolAudit;
use App\Models\ToolAuditItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ToolAuditController extends Controller
{
    public function index(Request $request): View
    {
        $query = ToolAudit::with(['team', 'auditor'])
            ->withCount([
                'items as pending_followup_count' => fn ($q) => $q->whereIn('followup_status', [
                    AuditFollowupStatus::OPEN->value,
                    AuditFollowupStatus::IN_REPAIR->value,
                ]),
            ]);

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        if ($request->filled('team_id')) {
            $query->where('technician_team_id', (int) $request->input('team_id'));
        }

        if ($request->filled('audit_type')) {
            $query->where('audit_type', (string) $request->input('audit_type'));
        }

        if ($request->input('only_open') === '1') {
            $query->whereHas('items', fn ($q) => $q->whereIn('followup_status', [
                AuditFollowupStatus::OPEN->value,
                AuditFollowupStatus::IN_REPAIR->value,
            ]));
        }

        $audits = $query->latest('audited_at')->latest('id')->paginate(12)->withQueryString();
        $teams = TechnicianTeam::active()->orderBy('name')->get();
        $auditTypes = ToolAuditType::cases();

        $startOfMonth = Carbon::now()->startOfMonth();
        $activeTeamCount = TechnicianTeam::active()->count();
        $auditedThisMonthTeamCount = ToolAudit::where('audited_at', '>=', $startOfMonth)
            ->distinct('technician_team_id')
            ->count('technician_team_id');

        $summary = [
            'monthly_audits' => ToolAudit::where('audited_at', '>=', $startOfMonth)->count(),
            'pending_followups' => ToolAuditItem::pendingFollowup()->count(),
            'teams_audited_this_month' => $auditedThisMonthTeamCount,
            'active_teams' => $activeTeamCount,
        ];

        return view('tool_audits.index', compact('audits', 'teams', 'auditTypes', 'summary'));
    }

    public function create(Request $request): View
    {
        $teams = TechnicianTeam::active()
            ->withCount(['activeTools as held_tools_count'])
            ->orderBy('name')
            ->get();

        $selectedTeamId = $request->filled('team_id') ? (int) $request->input('team_id') : null;
        $selectedTeam = $selectedTeamId !== null ? $teams->firstWhere('id', $selectedTeamId) : null;

        $initialTools = $selectedTeam !== null
            ? $this->formatTeamTools($selectedTeam)
            : [];

        $auditTypes = ToolAuditType::cases();
        $presenceStatuses = AuditPresenceStatus::cases();
        $conditions = ToolCondition::cases();

        return view('tool_audits.create', compact(
            'teams',
            'selectedTeam',
            'initialTools',
            'auditTypes',
            'presenceStatuses',
            'conditions'
        ));
    }

    public function teamTools(TechnicianTeam $technicianTeam): JsonResponse
    {
        return response()->json([
            'team' => [
                'id' => $technicianTeam->id,
                'code' => $technicianTeam->code,
                'name' => $technicianTeam->name,
                'leader_name' => $technicianTeam->leader_name,
                'area' => $technicianTeam->area,
            ],
            'tools' => $this->formatTeamTools($technicianTeam),
        ]);
    }

    public function store(StoreToolAuditRequest $request, RecordToolAuditAction $action): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 401);

        $storedPaths = [];

        try {
            $data = $request->validated();

            foreach ($data['items'] as $index => $item) {
                if ($request->hasFile("items.{$index}.photo_proof")) {
                    $storedPaths[$index] = $request->file("items.{$index}.photo_proof")
                        ->store('tool_audit_proofs', 'local');
                }
            }

            $audit = $action->execute($data, $storedPaths, $userId);

            return redirect()->route('tool-audits.show', $audit)
                ->with('success', "Audit peralatan [{$audit->audit_code}] untuk {$audit->team->name} berhasil disimpan.");
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            return $this->handleTransactionException($e, 'tool_audits.store_failed');
        }
    }

    public function show(ToolAudit $toolAudit): View
    {
        $toolAudit->load([
            'team',
            'auditor',
            'items.tool',
            'items.resolvedBy',
        ]);

        $followupOptions = [
            AuditFollowupStatus::IN_REPAIR,
            AuditFollowupStatus::RESOLVED,
            AuditFollowupStatus::REPLACED,
            AuditFollowupStatus::WRITTEN_OFF,
        ];

        return view('tool_audits.show', compact('toolAudit', 'followupOptions'));
    }

    public function resolveItem(
        ResolveToolAuditItemRequest $request,
        ToolAuditItem $toolAuditItem,
        ResolveToolAuditItemAction $action
    ): RedirectResponse {
        $userId = Auth::id();
        abort_if($userId === null, 401);

        try {
            $resolved = $action->execute($toolAuditItem, $request->validated(), $userId);

            return redirect()->route('tool-audits.show', $resolved->tool_audit_id)
                ->with('success', "Tindak lanjut untuk [{$resolved->tool->asset_code}] diperbarui menjadi: {$resolved->followup_status->label()}.");
        } catch (\Throwable $e) {
            return $this->handleTransactionException($e, 'tool_audits.resolve_item_failed', false);
        }
    }

    public function photo(ToolAuditItem $toolAuditItem): StreamedResponse
    {
        $path = $toolAuditItem->photo_proof;

        abort_if(
            ! is_string($path)
            || $path === ''
            || str_contains($path, '..')
            || ! str_starts_with($path, 'tool_audit_proofs/'),
            404
        );

        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function print(ToolAudit $toolAudit): Response
    {
        $toolAudit->load(['team', 'auditor', 'items.tool', 'items.resolvedBy']);
        $filename = 'Berita_Acara_Audit_'.$toolAudit->audit_code.'.pdf';

        $pdf = Pdf::loadView('exports.pdf.tool-audit-detail', compact('toolAudit'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream($filename);
    }

    private function formatTeamTools(TechnicianTeam $team): array
    {
        return Tool::where('current_team_id', $team->id)
            ->whereIn('status', [
                ToolStatus::ASSIGNED->value,
                ToolStatus::MAINTENANCE->value,
                ToolStatus::DAMAGED->value,
            ])
            ->orderBy('category')
            ->orderBy('asset_code')
            ->get()
            ->map(fn (Tool $tool): array => [
                'id' => $tool->id,
                'asset_code' => $tool->asset_code,
                'name' => $tool->name,
                'category_label' => $tool->category->shortLabel(),
                'brand_model' => trim(($tool->brand ?? '').' '.($tool->model ?? '')),
                'serial_number' => $tool->serial_number,
                'status_label' => $tool->status->label(),
                'condition_value' => $tool->condition->value,
                'condition_label' => $tool->condition->shortLabel(),
                'calibration_due_at' => $tool->calibration_due_at?->format('d M Y'),
                'calibration_overdue' => $tool->isCalibrationOverdue(),
            ])
            ->values()
            ->all();
    }
}
