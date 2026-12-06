<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DailyBriefing;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Show site-wide switches.
     */
    public function index(DailyBriefing $briefing): View
    {
        return view('admin.settings', [
            'briefConfigured' => $briefing->isConfigured(),
            'briefSwitchedOn' => $briefing->isSwitchedOn(),
            'briefModel' => config('services.gemini.model'),
        ]);
    }

    /**
     * Turn the AI daily brief on or off.
     */
    public function toggleBrief(DailyBriefing $briefing): RedirectResponse
    {
        $turnOn = ! $briefing->isSwitchedOn();
        Setting::write(Setting::AI_BRIEF_ENABLED, $turnOn ? '1' : '0');

        return back()->with('status', $turnOn ? 'Yapay zekâ günlük özeti açıldı.' : 'Yapay zekâ günlük özeti kapatıldı.');
    }
}
