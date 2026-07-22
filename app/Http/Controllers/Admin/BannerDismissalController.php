<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BannerDismissalController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'banner' => ['required', 'in:email_verification,billing'],
        ]);

        $dismissed = (array) $request->session()->get('admin.dismissed_banners', []);
        $dismissed[(string) $validated['banner']] = true;
        $request->session()->put('admin.dismissed_banners', $dismissed);

        return back();
    }
}
