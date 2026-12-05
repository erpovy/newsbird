<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /**
     * Show profile and password forms (submitted to Fortify endpoints).
     */
    public function edit(Request $request): View
    {
        return view('settings', ['user' => $request->user()]);
    }
}
