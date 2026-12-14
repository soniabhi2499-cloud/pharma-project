<?php

namespace App\Http\Controllers;

use App\Http\Requests\SettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.edit', ['workspace' => $request->user()->workspace]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $request->user()->workspace->update($request->validated());

        return redirect()->route('settings.edit')->with('success', __('Settings saved.'));
    }
}
