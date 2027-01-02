<?php

namespace App\Http\Controllers;

use App\Services\FieldAudit;
use App\Services\FieldLedger;
use App\Services\FieldReconciliation;
use App\Services\PersonalRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FieldApiController extends Controller
{
    public function inventory(Request $request, PersonalRequests $requests): JsonResponse
    {
        $account = $request->attributes->get('field_account');
        $technicianId = $account->technician_id;
        $lots = DB::table('field_entries as e')->join('products as p', 'p.id', 'e.product_id')
            ->leftJoin('product_serials as s', 's.id', 'e.product_serial_id')
            ->where('e.technician_id', $technicianId)
            ->select('e.product_id', 'p.sku', 'p.name', 'p.unit_id', 'e.stock_out_item_id', 'e.product_serial_id', 's.serial_number', 's.mac_address')
            ->selectRaw('SUM(e.qty) as qty')->groupBy('e.product_id', 'p.sku', 'p.name', 'p.unit_id', 'e.stock_out_item_id', 'e.product_serial_id', 's.serial_number', 's.mac_address')
            ->havingRaw('SUM(e.qty) > 0')->get();

        return response()->json([
            'as_of' => now()->toIso8601String(), 'lots' => $lots, 'quota' => $requests->quota($technicianId),
            'catalog' => DB::table('field_group_products as g')->join('products as p', 'p.id', 'g.product_id')
                ->orderBy('p.name')->get(['p.id', 'p.sku', 'p.name', 'p.has_serial_number', 'p.unit_id', 'g.group_id']),
            'requests' => DB::table('stock_requests')->where('field_account_id', $account->id)->latest('id')->limit(100)
                ->get(['code', 'status', 'purpose', 'submitted_at', 'reviewed_at']),
            'returns' => DB::table('field_return_notices as n')->leftJoin('field_entries as e', 'e.id', 'n.entry_id')
                ->where('n.field_account_id', $account->id)->latest('n.id')->limit(100)
                ->get(['n.event_id', 'n.stock_out_item_id', 'n.qty', 'n.cancelled_at', 'e.reference as receipt']),
            'reports' => DB::table('field_reports')->where('field_account_id', $account->id)->latest('id')->limit(100)
                ->get(['action_id', 'reference', 'status', 'reason']),
            'clarifications' => FieldAudit::questions($account->id),
        ]);
    }

    public function submit(Request $request, PersonalRequests $requests): JsonResponse
    {
        $data = $request->validate([
            'event_id' => 'required|string|max:128', 'purpose' => 'required|string|max:255',
            'reference_ticket_no' => 'nullable|string|max:255', 'items' => 'required|array|list|min:1|max:100',
            'items.*' => 'array:product_id,unit_id,qty', 'items.*.product_id' => 'required|integer|distinct|min:1',
            'items.*.unit_id' => 'required|integer|min:1', 'items.*.qty' => 'required|numeric|decimal:0,2|gt:0|max:9999999999.99',
        ]);
        $order = $requests->submit($request->attributes->get('field_account')->id, $data['event_id'], $data);

        return response()->json(['code' => $order->code, 'status' => $order->status->value]);
    }

    public function report(Request $request, FieldLedger $ledger, FieldReconciliation $reconciliation): JsonResponse
    {
        $account = $request->attributes->get('field_account');
        $request->validate([
            'action_id' => 'required|string|max:128', 'kind' => 'required|in:'.$account->source.',OTHER',
            'occurred_at' => ['required', 'date_format:Y-m-d H:i:s', 'after_or_equal:'.$account->valid_from, 'before_or_equal:now'],
            'items' => 'sometimes|array|list|max:100', 'revision' => 'sometimes|integer|in:1',
        ]);
        $report = $ledger->report($account->id, $request->only([
            'action_id', 'reference', 'kind', 'occurred_at', 'evidence', 'location', 'description', 'category',
            'without_material', 'physical_confirmed', 'old_serial', 'items',
        ]));
        $reconciliation->matchJobs($account->technician_id);

        return response()->json(['status' => $report->status, 'reference' => $report->field_account_id == $account->id ? $report->reference : null]);
    }

    public function job(Request $request, FieldReconciliation $reconciliation): JsonResponse
    {
        $account = $request->attributes->get('field_account');
        $data = $request->validate([
            'action_id' => 'required|string|max:128', 'reference' => 'required|string|max:255',
            'occurred_at' => ['required', 'date_format:Y-m-d H:i:s', 'after_or_equal:'.$account->valid_from, 'before_or_equal:now'],
        ]);
        $job = $reconciliation->register($account, $data);

        return response()->json(['matched' => $job->report_id !== null]);
    }

    public function returnNotice(Request $request, FieldReconciliation $reconciliation): JsonResponse
    {
        $data = $request->validate([
            'event_id' => 'required|string|max:128', 'stock_out_item_id' => 'required|integer|min:1',
            'condition' => 'required|in:GOOD,DAMAGED', 'product_serial_id' => 'nullable|integer|min:1',
            'qty' => 'required|numeric|decimal:0,2|gt:0|max:9999999999.99',
        ]);

        return response()->json(['notice_id' => $reconciliation->proposeReturn($request->attributes->get('field_account'), $data)]);
    }

    public function cancelReturn(Request $request, FieldReconciliation $reconciliation): JsonResponse
    {
        $data = $request->validate(['event_id' => 'required|string|max:128', 'reason' => 'required|string|max:255']);
        $reconciliation->cancelReturn($request->attributes->get('field_account'), $data['event_id'], $data['reason']);

        return response()->json(['cancelled' => true]);
    }

    public function reply(Request $request, string $source, int $audit): JsonResponse
    {
        $data = $request->validate(['message' => 'required|string|max:2000', 'evidence' => 'required|string|max:2000']);
        FieldAudit::reply($request->attributes->get('field_account')->id, $audit, $data['message'], $data['evidence']);

        return response()->json(['received' => true]);
    }
}
