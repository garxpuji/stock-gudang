<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateGoogleSheetSettingRequest;
use App\Models\GoogleSheetSetting;
use App\Services\GoogleSheets;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class GoogleSheetSettingController extends Controller
{
    public function edit(GoogleSheets $sheets): View
    {
        return view('google_sheets.edit', [
            'setting' => GoogleSheetSetting::current(),
            'accountEmail' => $sheets->accountEmail(),
        ]);
    }

    public function update(UpdateGoogleSheetSettingRequest $request): RedirectResponse
    {
        $setting = GoogleSheetSetting::current();
        $setting->id = 1;
        $setting->fill(['spreadsheet_id' => $request->spreadsheetId(), 'enabled' => $request->boolean('enabled')]);
        if ($setting->isDirty('spreadsheet_id')) {
            $setting->fill(['status' => null, 'error' => null, 'synced_rows' => null, 'synced_at' => null]);
        }
        $setting->save();
        GoogleSheetSetting::requestSync(immediately: true);

        return back()->with('success', 'Pengaturan Google Sheets disimpan.');
    }

    public function sync(): RedirectResponse
    {
        if (! GoogleSheetSetting::current()->enabled) {
            return back()->with('error', 'Aktifkan sinkron terlebih dahulu.');
        }
        GoogleSheetSetting::requestSync(immediately: true);

        return back()->with('success', 'Sinkron diajukan. Muat ulang halaman untuk melihat hasilnya.');
    }
}
