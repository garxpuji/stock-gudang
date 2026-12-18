<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTechnicianTeamRequest;
use App\Http\Requests\UpdateTechnicianTeamRequest;
use App\Models\TechnicianTeam;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TechnicianTeamController extends Controller
{
    public function index(Request $request): View
    {
        $query = TechnicianTeam::with(['latestAudit'])
            ->withCount(['tools', 'audits'])
            ->withExists('stockRequests');

        if ($request->filled('search')) {
            $query->search((string) $request->input('search'));
        }

        if ($request->filled('status')) {
            if ($request->input('status') === 'active') {
                $query->where('is_active', true);
            } elseif ($request->input('status') === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $teams = $query->orderBy('name')->paginate(15)->withQueryString();

        return view('master.technician_teams.index', compact('teams'));
    }

    public function create(): View
    {
        return view('master.technician_teams.create');
    }

    public function store(StoreTechnicianTeamRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);

        TechnicianTeam::create($data);

        return redirect()->route('technician-teams.index')
            ->with('success', "Tim teknisi '{$data['name']}' berhasil ditambahkan.");
    }

    public function edit(TechnicianTeam $technicianTeam): View
    {
        return view('master.technician_teams.edit', compact('technicianTeam'));
    }

    public function update(UpdateTechnicianTeamRequest $request, TechnicianTeam $technicianTeam): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', false);

        $technicianTeam->update($data);

        return redirect()->route('technician-teams.index')
            ->with('success', "Data tim '{$technicianTeam->name}' berhasil diperbarui.");
    }

    public function destroy(TechnicianTeam $technicianTeam): RedirectResponse
    {
        if ($technicianTeam->stockRequests()->exists()) {
            return back()->with('error', 'Tim ini tercatat pada permintaan barang. Nonaktifkan tim untuk menjaga riwayat.');
        }

        if ($technicianTeam->tools()->exists()) {
            return back()->with('error', "Tim '{$technicianTeam->name}' masih memegang peralatan aktif. Kembalikan atau mutasikan alat terlebih dahulu.");
        }

        if ($technicianTeam->audits()->exists()) {
            return back()->with('error', "Tim '{$technicianTeam->name}' memiliki riwayat audit. Nonaktifkan tim alih-alih menghapusnya.");
        }

        $name = $technicianTeam->name;
        $technicianTeam->delete();

        return redirect()->route('technician-teams.index')
            ->with('success', "Tim '{$name}' berhasil dihapus.");
    }
}
