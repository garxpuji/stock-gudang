<?php

namespace App\Http\Controllers;

use App\Services\FieldReconciliation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FieldMasterController extends Controller
{
    private const REASON = ['required', 'string', 'max:500'];

    public function index(Request $request): View
    {
        $tabs = [];
        $actions = [];
        if ($request->user()->isAdminGudang()) {
            $tabs = ['technicians' => 'Teknisi', 'groups' => 'Limit barang'];
            $actions = ['master.technician' => 'Teknisi', 'master.group' => 'Limit barang'];
        }
        if (in_array($request->user()->role, ['superadmin', 'admin_integrasi'], true)) {
            $tabs['accounts'] = 'Akun PSB dan MTC';
            $tabs['connections'] = 'Status integrasi';
            $actions['master.account'] = 'Akun sumber';
        }
        $tabs['history'] = 'Riwayat perubahan';
        $tab = $request->query('tab', array_key_first($tabs));
        abort_unless(is_string($tab) && isset($tabs[$tab]), 403);
        $edit = $request->integer('edit') ?: null;
        $data = match ($tab) {
            'technicians' => $this->technicians($edit),
            'groups' => $this->groups($edit),
            'accounts' => $this->accounts($edit),
            'connections' => $this->connections(),
            'history' => ['rows' => DB::table('field_logs as l')->leftJoin('users as u', 'u.id', 'l.actor_id')
                ->whereIn('l.action', array_keys($actions))->select('l.*', 'u.name as actor')
                ->orderByDesc('l.id')->paginate(20)->withQueryString()],
        };

        return view('field-master.index', compact('tabs', 'tab', 'actions') + $data);
    }

    private function connections(): array
    {
        $sources = [];
        foreach (config('services.field') as $source => $settings) {
            $token = (string) $settings['token'];
            $other = config('services.field.'.($source === 'PSB' ? 'MTC' : 'PSB').'.token');
            $accounts = DB::table('field_accounts')->where('source', $source)->where('instance', $settings['instance'])->select('id');
            $sources[$source] = [
                'configured' => filled($settings['instance']) && strlen($token) >= 32 && $token !== $other,
                'last_report' => DB::table('field_reports')->whereIn('field_account_id', $accounts)->max('created_at'),
                'last_job' => DB::table('field_jobs')->whereIn('field_account_id', $accounts)->max('created_at'),
            ];
        }
        $rows = DB::table('field_jobs as j')->join('field_accounts as a', 'a.id', 'j.field_account_id')
            ->whereNull('j.report_id')->orderBy('j.created_at')->orderBy('j.id')
            ->paginate(20, ['a.source', 'a.instance', 'j.action_id', 'j.created_at'])->withQueryString();

        return compact('sources', 'rows');
    }

    public function reconcile(Request $request, FieldReconciliation $reconciliation): RedirectResponse
    {
        $matched = $reconciliation->matchJobs();
        DB::table('field_logs')->insert(['actor_id' => $request->user()->id, 'action' => 'jobs.reconcile',
            'details' => json_encode(['matched' => $matched], JSON_THROW_ON_ERROR), 'created_at' => now()]);

        return to_route('field-master.index', ['tab' => 'connections'])->with('success', $matched ? "{$matched} pekerjaan berhasil dicocokkan." : 'Tidak ada kecocokan baru. Periksa laporan di aplikasi sumber.');
    }

    private function technicians(?int $edit): array
    {
        $record = $edit ? DB::table('field_technicians')->where('id', $edit)->firstOrFail() : null;
        $teams = DB::table('technician_teams')->where('is_active', true)
            ->orWhere('id', $record?->technician_team_id)->orderBy('name')->get(['id', 'name', 'code']);
        $users = DB::table('users')->where('is_active', true)
            ->whereNotIn('id', DB::table('field_technicians')->whereNotNull('user_id')->select('user_id'))
            ->orWhere('id', $record?->user_id)->orderBy('name')->get(['id', 'name', 'email']);
        $rows = DB::table('field_technicians as t')->leftJoin('technician_teams as team', 'team.id', 't.technician_team_id')
            ->leftJoin('users as u', 'u.id', 't.user_id')->select('t.*', 'team.name as team', 'u.name as employee')
            ->orderBy('t.code')->paginate(20)->withQueryString();

        return compact('record', 'teams', 'users', 'rows');
    }

    private function groups(?int $edit): array
    {
        $record = $edit ? DB::table('field_groups')->where('id', $edit)->firstOrFail() : null;
        $units = DB::table('units')->orderBy('name')->get(['id', 'name', 'abbreviation']);
        $products = DB::table('products as p')->join('units as u', 'u.id', 'p.unit_id')
            ->whereNotIn('p.id', DB::table('field_group_products')->select('product_id'))
            ->when($record, fn ($query) => $query->where('p.unit_id', $record->unit_id))
            ->orderBy('p.sku')->get(['p.id', 'p.sku', 'p.name', 'u.abbreviation']);
        $rows = DB::table('field_groups as g')->join('units as u', 'u.id', 'g.unit_id')
            ->select('g.*', 'u.abbreviation')->orderBy('g.code')->paginate(20)->withQueryString();
        $members = DB::table('field_group_products as m')->join('products as p', 'p.id', 'm.product_id')
            ->whereIn('m.group_id', $rows->pluck('id'))->orderBy('p.sku')->get(['m.group_id', 'p.sku'])->groupBy('group_id');

        return compact('record', 'units', 'products', 'rows', 'members');
    }

    private function accounts(?int $edit): array
    {
        $query = DB::table('field_accounts as a')->join('field_technicians as t', 't.id', 'a.technician_id')
            ->select('a.*', 't.code', 't.name');
        $record = $edit ? (clone $query)->where('a.id', $edit)->whereNull('a.valid_until')->firstOrFail() : null;
        $technicians = DB::table('field_technicians')->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
        $rows = $query->orderByDesc('a.id')->paginate(20)->withQueryString();

        return compact('record', 'technicians', 'rows');
    }

    public function saveTechnician(Request $request, ?int $technician = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => $technician ? ['prohibited'] : ['required', 'string', 'max:255', 'unique:field_technicians,code'],
            'name' => ['required', 'string', 'max:255'],
            'technician_team_id' => ['nullable', 'integer', 'exists:technician_teams,id'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true), Rule::unique('field_technicians')->ignore($technician)],
            'is_active' => ['sometimes', 'boolean'],
            'reason' => self::REASON,
        ]);

        try {
            DB::transaction(function () use ($technician, $data) {
                $table = DB::table('field_technicians');
                $before = $technician ? DB::table('field_technicians')->where('id', $technician)->lockForUpdate()->firstOrFail() : null;
                if ($before?->user_id && array_key_exists('user_id', $data) && (int) $data['user_id'] !== (int) $before->user_id) {
                    throw ValidationException::withMessages(['user_id' => 'Tautan pegawai tidak dapat diganti.']);
                }
                $changes = [
                    'name' => $data['name'],
                    'technician_team_id' => array_key_exists('technician_team_id', $data) ? $data['technician_team_id'] : $before?->technician_team_id,
                    'user_id' => $data['user_id'] ?? $before?->user_id,
                    'is_active' => $data['is_active'] ?? $before?->is_active ?? true,
                    'updated_at' => now(),
                ];
                if ($before) {
                    $table->where('id', $technician)->update($changes);
                } else {
                    $technician = $table->insertGetId($changes + ['code' => $data['code'], 'created_at' => now()]);
                }
                $this->log('master.technician', $data['reason'], $before, DB::table('field_technicians')->find($technician));
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Kode teknisi atau akun pegawai sudah digunakan.']);
        }

        return to_route('field-master.index', ['tab' => 'technicians'])->with('success', 'Data teknisi tersimpan.');
    }

    public function saveGroup(Request $request, ?int $group = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => $group ? ['prohibited'] : ['required', 'string', 'max:255', 'unique:field_groups,code'],
            'unit_id' => $group ? ['prohibited'] : ['required', 'integer', 'exists:units,id'],
            'limit_qty' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'product_ids' => [$group ? 'sometimes' : 'required', 'array', 'min:1'],
            'product_ids.*' => ['required', 'integer', 'distinct'],
            'reason' => self::REASON,
        ]);

        try {
            DB::transaction(function () use ($group, $data) {
                $before = $group ? $this->groupVersion($group) : null;
                $unit = $before?->unit_id ?? $data['unit_id'];
                $ids = $data['product_ids'] ?? [];
                $matching = DB::table('products')->whereIn('id', $ids)->where('unit_id', $unit)
                    ->orderBy('id')->lockForUpdate()->pluck('id');
                if ($matching->count() !== count($ids)) {
                    throw ValidationException::withMessages(['product_ids' => 'Pilih SKU yang memiliki satuan sama dengan kelompok.']);
                }
                $changes = ['limit_qty' => $data['limit_qty'], 'updated_at' => now()];
                if ($group) {
                    DB::table('field_groups')->where('id', $group)->update($changes);
                } else {
                    $group = DB::table('field_groups')->insertGetId($changes + ['code' => $data['code'], 'unit_id' => $unit, 'created_at' => now()]);
                }
                DB::table('field_group_products')->insert($matching->map(fn ($id) => ['group_id' => $group, 'product_id' => $id])->all());
                $this->log('master.group', $data['reason'], $before, $this->groupVersion($group));
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['product_ids' => 'Kode kelompok atau SKU sudah digunakan. Muat ulang daftar sebelum memilih lagi.']);
        }

        return to_route('field-master.index', ['tab' => 'groups'])->with('success', 'Limit kelompok tersimpan.');
    }

    private function groupVersion(int $group): object
    {
        $version = DB::table('field_groups')->where('id', $group)->lockForUpdate()->firstOrFail();
        $version->products = DB::table('field_group_products as m')->join('products as p', 'p.id', 'm.product_id')
            ->where('m.group_id', $group)->orderBy('p.id')->pluck('p.sku', 'p.id');

        return $version;
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => ['required', 'integer'],
            'source' => ['required', 'string', 'in:PSB,MTC'],
            'instance' => ['required', 'string', 'max:255'],
            'external_id' => ['required', 'string', 'max:255'],
            'valid_from' => ['nullable', 'date_format:Y-m-d\TH:i:s,Y-m-d\TH:i,Y-m-d H:i:s', 'before_or_equal:now'],
            'valid_until' => ['prohibited'],
            'reason' => self::REASON,
        ]);
        $identity = ['source' => $data['source'], 'instance' => $data['instance'], 'external_id' => $data['external_id']];

        try {
            DB::transaction(function () use ($request, $data, $identity) {
                $technician = DB::table('field_technicians')->lockForUpdate()->find($data['technician_id']);
                if (! $technician?->is_active) {
                    throw ValidationException::withMessages(['technician_id' => 'Pilih teknisi yang aktif.']);
                }
                $start = ($request->date('valid_from') ?? now())->toDateTimeString();
                // MariaDB may match case variants, so verify the exact identity before rejecting an overlap.
                $overlap = DB::table('field_accounts')->where($identity)
                    ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $start))
                    ->lockForUpdate()->get()->contains(fn ($row) => $row->instance === $identity['instance'] && $row->external_id === $identity['external_id']);
                if ($overlap) {
                    throw ValidationException::withMessages(['external_id' => 'Masa berlaku akun bertumpang tindih. Periksa riwayat pemetaan.']);
                }
                $id = DB::table('field_accounts')->insertGetId($identity + [
                    'technician_id' => $technician->id, 'valid_from' => $start,
                    'active_key' => hash('sha256', json_encode(array_values($identity), JSON_THROW_ON_ERROR)),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->log('master.account', $data['reason'], null, DB::table('field_accounts')->find($id));
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['external_id' => 'Akun ini sudah terhubung. Periksa riwayat pemetaan.']);
        }

        return to_route('field-master.index', ['tab' => 'accounts'])->with('success', 'Akun sumber terhubung.');
    }

    public function retireAccount(Request $request, int $account): RedirectResponse
    {
        $data = $request->validate(['reason' => self::REASON]);
        DB::transaction(function () use ($account, $data) {
            $before = DB::table('field_accounts')->where('id', $account)->lockForUpdate()->firstOrFail();
            if ($before->valid_until !== null) {
                throw ValidationException::withMessages(['account' => 'Pemetaan ini sudah berakhir.']);
            }
            $now = now();
            DB::table('field_accounts')->where('id', $account)->update(['valid_until' => $now, 'active_key' => null, 'updated_at' => $now]);
            $this->log('master.account', $data['reason'], $before, DB::table('field_accounts')->find($account));
        }, 3);

        return to_route('field-master.index', ['tab' => 'accounts'])->with('success', 'Pemetaan berakhir. Riwayat akun tetap tersimpan.');
    }

    private function log(string $action, string $reason, ?object $before, object $after): void
    {
        unset($before->active_key, $after->active_key);
        DB::table('field_logs')->insert([
            'actor_id' => auth()->id(), 'action' => $action,
            'details' => json_encode(compact('before', 'after', 'reason'), JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
