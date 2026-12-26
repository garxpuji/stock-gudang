<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDocumentSettingRequest;
use App\Models\DocumentSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DocumentSettingController extends Controller
{
    public function edit(): View
    {
        return view('document_settings.edit', ['setting' => DocumentSetting::current()]);
    }

    public function update(UpdateDocumentSettingRequest $request): RedirectResponse
    {
        $setting = DocumentSetting::current();
        $setting->id = 1;
        $setting->fill($request->validated())->save();

        return back()->with('success', 'Data kop dan penanda tangan disimpan.');
    }
}
