<?php

namespace App\Http\Controllers;

use App\Services\Capabilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Company profile → What we do: the owner asks to sell and to give service; the super admin approves. */
class CompanyCapabilitiesController extends Controller
{
    public function update(Request $request, Capabilities $capabilities): RedirectResponse
    {
        $data = $request->validate(['sells' => ['boolean'], 'services' => ['boolean']]);
        $capabilities->ask($request->user()->holding, $data, $request->user());

        return back()->with('status', __('Saved. New requests go to Ventory for approval.'));
    }
}
