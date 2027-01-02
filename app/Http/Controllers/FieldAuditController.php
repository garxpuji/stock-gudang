<?php

namespace App\Http\Controllers;

use App\Services\FieldAudit;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FieldAuditController extends Controller
{
    public function __construct(private readonly FieldAudit $audits) {}

    private function inspections(): Builder
    {
        return DB::table('field_audits as a')->join('field_technicians as t', 't.id', 'a.technician_id')
            ->join('products as p', 'p.id', 'a.product_id')->join('users as u', 'u.id', 'a.checked_by')
            ->select(['a.*', 't.code', 't.name as technician', 'p.name as product', 'p.sku', 'u.name as auditor']);
    }

    public function index(Request $request): View
    {
        $request->validate(['technician' => 'nullable|integer|exists:field_technicians,id', 'pending' => 'nullable|boolean']);
        $technician = $request->integer('technician');
        $audits = $this->inspections()->when($technician, fn ($q) => $q->where('a.technician_id', $technician))
            ->when($request->boolean('pending'), fn ($q) => $q->whereIn('a.status', FieldAudit::UNDECIDED))
            ->orderByDesc('a.id')->paginate(20)->withQueryString();
        $periods = DB::table('field_periods as f')->join('users as u', 'u.id', 'f.closed_by')
            ->join('field_technicians as t', 't.id', 'f.technician_id')->when($technician, fn ($q) => $q->where('t.id', $technician))
            ->orderByDesc('f.id')->paginate(10, ['f.*', 'u.name as supervisor', 't.code', 't.name as technician'], 'periods')->withQueryString();
        $technicians = DB::table('field_technicians')->orderBy('name')->get(['id', 'code', 'name']);
        $products = DB::table('products as p')->join('units as u', 'p.unit_id', 'u.id')->orderBy('p.name')
            ->get(['p.id', 'p.name', 'p.sku', 'p.has_serial_number', 'u.abbreviation']);

        return view('field-audits.index', compact('audits', 'periods', 'technicians', 'technician', 'products'));
    }

    public function show(int $audit): View
    {
        $item = $this->inspections()->where('a.id', $audit)->firstOrFail();
        $events = DB::table('field_audit_events as e')->leftJoin('users as u', 'u.id', 'e.actor_id')
            ->leftJoin('field_accounts as c', 'c.id', 'e.field_account_id')->where('e.field_audit_id', $audit)
            ->orderBy('e.id')->get(['e.*', 'u.name', 'c.source', 'c.instance']);
        $accounts = FieldAudit::activeAccounts()->where('technician_id', $item->technician_id)->get();
        $periods = DB::table('field_periods')->where('technician_id', $item->technician_id)->orderByDesc('closed_through')->get();
        $entries = DB::table('field_entries as e')->join('stock_out_items as i', 'i.id', 'e.stock_out_item_id')
            ->join('stock_out_transactions as t', 't.id', 'i.stock_out_transaction_id')
            ->leftJoin('product_serials as s', 's.id', 'e.product_serial_id')
            ->where('e.technician_id', $item->technician_id)->where('e.kind', 'ADJUST')->where('e.reference', 'AUD-'.$audit)
            ->get(['t.transaction_code', 's.serial_number', 'e.qty', 'e.created_at']);

        return view('field-audits.show', compact('item', 'events', 'accounts', 'periods', 'entries'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => 'required|integer|exists:field_technicians,id', 'product_id' => 'required|integer|exists:products,id',
            'physical_qty' => 'required|numeric|decimal:0,2|min:0|max:9999999999999.99',
            'serials' => 'nullable|string|max:30000', 'evidence' => 'required|string|max:2000',
        ]);
        $audit = $this->audits->count($data, $request->user()->id);

        return to_route('field-audits.show', $audit)->with('success', 'Hasil hitung fisik tersimpan.');
    }

    public function question(Request $request, int $audit): RedirectResponse
    {
        $data = $request->validate(['field_account_id' => 'required|integer', 'question' => 'required|string|max:2000']);
        $this->audits->ask($audit, $request->user()->id, $data['field_account_id'], $data['question']);

        return to_route('field-audits.show', $audit)->with('success', 'Teknisi dapat melihat pertanyaan di aplikasi yang dipilih.');
    }

    public function propose(Request $request, int $audit): RedirectResponse
    {
        $data = $request->validate([
            'proposal' => 'required|in:adjust,resolve', 'reason' => 'required|string|max:2000',
            'evidence' => 'required|string|max:2000', 'origin_period_id' => 'nullable|integer|min:1',
        ]);
        $this->audits->propose($audit, $request->user()->id, $data);

        return to_route('field-audits.show', $audit)->with('success', 'Usulan menunggu keputusan supervisor.');
    }

    public function decide(Request $request, int $audit): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required|string|max:2000']);
        $this->audits->decide($audit, $request->user()->id, $data['decision'], $data['reason']);

        return to_route('field-audits.show', $audit)->with('success', 'Keputusan supervisor tersimpan.');
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => 'required|integer|exists:field_technicians,id',
            'closed_through' => 'required|date_format:Y-m-d|before:today', 'note' => 'required|string|max:2000',
        ]);
        $this->audits->close($data['technician_id'], $data['closed_through'], $data['note'], $request->user()->id);

        return to_route('field-audits.index', ['technician' => $data['technician_id']])->with('success', 'Periode teknisi ditutup.');
    }
}
