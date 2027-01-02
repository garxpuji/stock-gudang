<?php

namespace App\Http\Controllers;

use App\Services\FieldLedger;
use App\Services\FieldReconciliation;
use App\Support\SqlLike;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldController extends Controller
{
    private const TYPES = ['ISSUE' => 'Serah terima', 'USE' => 'Pemakaian', 'RETURN' => 'Retur', 'OPEN' => 'Saldo awal', 'ADJUST' => 'Koreksi'];

    private function filters(Request $request): array
    {
        return $request->validate([
            'technician' => 'nullable|integer|min:1', 'product' => 'nullable|integer|min:1',
            'team' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:255',
            'from' => 'nullable|date_format:Y-m-d', 'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'kind' => 'nullable|in:PSB,MTC,OTHER,ISSUE,USE,RETURN,ADJUST,OPEN',
        ]);
    }

    private function selectors(): array
    {
        return [
            'technicians' => DB::table('field_technicians')->orderBy('name')->get(['id', 'name', 'code']),
            'teams' => DB::table('technician_teams')->orderBy('name')->get(['id', 'name']),
            'products' => DB::table('products')->whereIn('id', DB::table('field_entries')->select('product_id'))->orderBy('name')->get(['id', 'name', 'sku']),
        ];
    }

    private function base(array $filters): Builder
    {
        $query = DB::table('field_entries as e')->join('field_technicians as t', 'e.technician_id', 't.id')
            ->join('products as p', 'e.product_id', 'p.id')->join('units as u', 'p.unit_id', 'u.id');
        foreach (['technician' => 't.id', 'product' => 'p.id', 'team' => 't.technician_team_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }

        return $query;
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $balances = $this->base($filters)->select('t.id as technician_id', 't.name', 't.code', 'p.name as product', 'p.sku', 'p.id as product_id', 'u.abbreviation')
            ->selectRaw('SUM(e.qty) as balance, MAX(e.id) as last_entry')
            ->groupBy('t.id', 't.name', 't.code', 'p.id', 'p.name', 'p.sku', 'u.abbreviation')
            ->orderBy('t.name')->orderBy('t.id')->orderBy('p.sku')->paginate(20)->withQueryString();
        $checks = DB::table('field_audits')->whereIn('technician_id', $balances->pluck('technician_id'))
            ->whereIn('product_id', $balances->pluck('product_id'))->whereIn('id', DB::table('field_audits')->selectRaw('max(id)')->groupBy('technician_id', 'product_id'))
            ->get()->keyBy(fn ($row) => $row->technician_id.':'.$row->product_id);

        return view('field.index', $this->selectors() + compact('balances', 'checks'));
    }

    private function entries(array $filters): Builder
    {
        $query = $this->base($filters)->leftJoin('stock_out_items as i', 'i.id', 'e.stock_out_item_id')
            ->leftJoin('stock_out_transactions as o', 'o.id', 'i.stock_out_transaction_id')
            ->leftJoin('stock_requests as req', 'req.id', 'o.stock_request_id')
            ->leftJoin('product_serials as s', 's.id', 'e.product_serial_id')->leftJoin('field_reports as r', 'r.id', 'e.report_id')
            ->leftJoin('return_transaction_items as ri', 'ri.id', 'e.return_item_id')
            ->select('e.*', 'p.sku', 'p.name as product', 't.name', 't.code', 'u.abbreviation', 's.serial_number', 's.mac_address', 'o.id as outbound_id', 'o.transaction_code as origin', 'o.purpose', 'o.picked_up_by', 'req.code as request_code', 'ri.qc_status', 'r.kind as work', 'r.occurred_at');
        if (isset($filters['q'])) {
            $like = SqlLike::contains($filters['q']);
            $query->where(function (Builder $q) use ($like) {
                $q->whereIn('e.report_id', DB::table('field_logs')->where('action', 'report.mirror')
                    ->where('details->reference', 'like', $like)->select('details->report_id'));
                foreach (['s.serial_number', 's.mac_address', 'o.transaction_code', 'req.code', 'e.reference', 'r.action_id', 'p.sku', 't.code'] as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }
        if (isset($filters['kind'])) {
            $query->where(isset(self::TYPES[$filters['kind']]) ? 'e.kind' : 'r.kind', $filters['kind']);
        }
        if (isset($filters['from'])) {
            $query->where('e.created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where('e.created_at', '<=', $filters['to'].' 23:59:59');
        }

        return $query->latest('e.id');
    }

    public function journal(Request $request): View
    {
        $filters = $this->filters($request);

        $outbound = null;
        $totals = collect();
        if (isset($filters['q']) && ! array_filter(array_diff_key($filters, ['q' => true]))) {
            $outbound = DB::table('stock_out_transactions as o')->join('stock_requests as r', 'r.id', 'o.stock_request_id')
                ->join('users as u', 'u.id', 'o.dispatched_by_user_id')->whereNotNull('r.technician_id')
                ->where(fn ($q) => $q->where('o.transaction_code', $filters['q'])->orWhere('r.code', $filters['q']))
                ->first(['o.id', 'o.transaction_code', 'o.transaction_date', 'o.picked_up_by', 'o.purpose', 'r.technician_code', 'r.code', 'u.name as operator']);
            if ($outbound) {
                $totals = $this->base([])->join('stock_out_items as i', 'i.id', 'e.stock_out_item_id')
                    ->where('i.stock_out_transaction_id', $outbound->id)->groupBy('p.id', 'p.sku', 'u.abbreviation')
                    ->select('p.sku', 'u.abbreviation')->selectRaw("SUM(CASE WHEN e.kind = 'ISSUE' THEN e.qty ELSE 0 END) AS issued,
                        SUM(CASE WHEN e.kind = 'USE' THEN -e.qty ELSE 0 END) AS used_qty,
                        SUM(CASE WHEN e.kind = 'RETURN' THEN -e.qty ELSE 0 END) AS returned_qty,
                        SUM(CASE WHEN e.kind = 'ADJUST' THEN e.qty ELSE 0 END) AS adjusted, SUM(e.qty) AS remaining")->get();
            }
        }

        return view('field.journal', $this->selectors() + compact('outbound', 'totals') + [
            'entries' => $this->entries($filters)->paginate(25)->withQueryString(), 'filters' => $filters, 'types' => self::TYPES,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $at = now();
        $query = $this->entries($filters)->where('e.id', '<=', DB::table('field_entries')->max('id') ?? 0);
        DB::table('field_logs')->insert(['actor_id' => $request->user()->id, 'action' => 'journal.export', 'details' => json_encode($filters, JSON_THROW_ON_ERROR), 'created_at' => $at]);

        return response()->streamDownload(function () use ($query, $at) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Waktu ekspor', 'Dibukukan', 'Teknisi', 'Nama', 'SKU', 'Barang', 'Jumlah', 'Satuan', 'Jenis', 'Permintaan', 'Pengeluaran', 'Referensi', 'SN', 'MAC', 'QC'], escape: '');
            foreach ($query->cursor() as $row) {
                $fields = [$at->toDateTimeString(), $row->created_at, $row->code, $row->name, $row->sku, $row->product, $row->qty, $row->abbreviation, $row->work ?? self::TYPES[$row->kind], $row->request_code, $row->origin, $row->reference, $row->serial_number, $row->mac_address, $row->qc_status];
                foreach ($fields as $index => $value) {
                    if ($index !== 6 && preg_match('/^[\s\x00]*[=+@-]/u', (string) $value)) {
                        $fields[$index] = "'".$value;
                    }
                }
                fputcsv($file, $fields, escape: '');
            }
            fclose($file);
        }, 'jurnal-lapangan-'.$at->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function reports(Request $request): View
    {
        $filters = $request->validate(['status' => 'nullable|in:PENDING,POSTED,NONE,REJECTED', 'report' => 'nullable|integer|min:1']);
        $reports = DB::table('field_reports as r')->join('field_technicians as t', 't.id', 'r.technician_id')
            ->when(isset($filters['status']), fn ($q) => $q->where('r.status', $filters['status']))
            ->when(isset($filters['report']), fn ($q) => $q->where('r.id', $filters['report']))
            ->select('r.*', 't.name', 't.code')->orderByRaw("CASE WHEN r.status = 'PENDING' THEN 0 ELSE 1 END")->latest('r.id')->paginate(15)->withQueryString();
        $allocations = DB::table('field_allocations as a')->join('products as p', 'p.id', 'a.product_id')->join('units as u', 'u.id', 'p.unit_id')
            ->leftJoin('product_serials as s', 's.id', 'a.product_serial_id')->join('stock_out_items as i', 'i.id', 'a.stock_out_item_id')
            ->join('stock_out_transactions as o', 'o.id', 'i.stock_out_transaction_id')->whereIn('a.report_id', $reports->pluck('id'))
            ->get(['a.report_id', 'a.qty', 'p.sku', 'u.abbreviation', 's.serial_number', 'o.transaction_code'])->groupBy('report_id');
        $unmatched = DB::table('field_jobs as j')->join('field_technicians as t', 't.id', 'j.technician_id')->join('field_accounts as a', 'a.id', 'j.field_account_id')
            ->whereNull('j.report_id')->select('a.source', 't.code', 'j.reference', 'j.occurred_at')->orderBy('j.occurred_at')->paginate(10, ['*'], 'jobs')->withQueryString();

        $mirrors = DB::table('field_logs')->where('action', 'report.mirror')->whereIn('details->report_id', $reports->pluck('id'))
            ->pluck('details')->map(fn ($details) => json_decode($details, true, flags: JSON_THROW_ON_ERROR))->groupBy('report_id');

        return view('field.reports', compact('reports', 'allocations', 'unmatched', 'mirrors'));
    }

    public function review(Request $request, int $report, FieldLedger $ledger, FieldReconciliation $reconciliation): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required|string|max:1000']);
        $ledger->review($report, $request->user(), $data['decision'] === 'approve', $data['reason']);
        $reconciliation->matchJobs(DB::table('field_reports')->where('id', $report)->value('technician_id'));

        return back()->with('success', 'Keputusan verifikasi tersimpan.');
    }

    public function recoveries(): View
    {
        $devices = DB::table('field_recoveries as d')->join('field_reports as r', 'r.id', 'd.report_id')
            ->join('field_technicians as t', 't.id', 'r.technician_id')->select('d.*', 't.name', 't.code', 'r.reference')
            ->orderBy('d.status')->latest('d.id')->paginate(15)->withQueryString();
        $notices = DB::table('field_return_notices as n')->join('field_accounts as a', 'a.id', 'n.field_account_id')
            ->join('field_technicians as t', 't.id', 'a.technician_id')->join('stock_out_items as i', 'i.id', 'n.stock_out_item_id')
            ->join('stock_out_transactions as o', 'o.id', 'i.stock_out_transaction_id')->join('products as p', 'p.id', 'i.product_id')
            ->join('units as u', 'u.id', 'p.unit_id')->leftJoin('product_serials as s', 's.id', 'n.product_serial_id')
            ->whereNull('n.entry_id')->whereNull('n.cancelled_at')->select('n.*', 'p.sku', 't.name', 't.code', 'o.transaction_code', 'o.id as outbound_id', 'u.abbreviation', 's.serial_number')
            ->orderBy('n.id')->paginate(15, ['*'], 'notices')->withQueryString();

        return view('field.recoveries', compact('devices', 'notices'));
    }

    public function receive(Request $request, int $recovery): RedirectResponse
    {
        $data = $request->validate(['receipt' => 'required|string|max:255', 'serial_number' => 'required|string|max:255']);
        DB::transaction(function () use ($request, $recovery, $data) {
            $device = DB::table('field_recoveries')->where('id', $recovery)->lockForUpdate()->firstOrFail();
            if ($device->status !== 'PENDING' || $device->serial_number !== $data['serial_number']) {
                throw ValidationException::withMessages(['serial_number' => 'Nomor seri tidak cocok atau perangkat sudah diterima.']);
            }
            DB::table('field_recoveries')->where('id', $recovery)->update([
                'status' => 'RECEIVED', 'receipt' => $data['receipt'], 'received_by' => $request->user()->id, 'received_at' => now(), 'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Perangkat tarikan diterima tanpa mengubah saldo barang baru.');
    }
}
