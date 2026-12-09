<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DailyBriefing;
use App\Services\PaymentMethods;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Show site-wide switches.
     */
    public function index(DailyBriefing $briefing, PaymentMethods $methods): View
    {
        return view('admin.settings', [
            'briefConfigured' => $briefing->isConfigured(),
            'briefSwitchedOn' => $briefing->isSwitchedOn(),
            'briefModel' => config('services.gemini.model'),
            'iyzicoEnabled' => $methods->iyzicoEnabled(),
            'bankSwitchedOn' => Setting::read(Setting::PAYMENT_BANK_ENABLED, '0') === '1',
            'bank' => $methods->bankDetails(),
        ]);
    }

    /**
     * Switch card and bank transfer payments on or off and save the bank account shown to customers.
     */
    public function updatePayments(Request $request): RedirectResponse
    {
        $request->merge(['bank_iban' => Str::upper(preg_replace('/\s+/', '', (string) $request->input('bank_iban')))]);

        $data = $request->validate([
            'iyzico_enabled' => ['boolean'],
            'bank_transfer_enabled' => ['boolean'],
            'bank_name' => ['nullable', 'required_if_accepted:bank_transfer_enabled', 'string', 'max:100'],
            'bank_account_holder' => ['nullable', 'required_if_accepted:bank_transfer_enabled', 'string', 'max:150'],
            'bank_iban' => ['nullable', 'required_if_accepted:bank_transfer_enabled', 'regex:/^TR\d{24}$/', function (string $attribute, mixed $value, Closure $fail): void {
                if (filled($value) && ! self::hasValidIbanChecksum($value)) {
                    $fail('IBAN kontrol hanesi hatalı; numarayı kontrol edin.');
                }
            }],
            'bank_note' => ['nullable', 'string', 'max:500'],
        ], [
            'bank_iban.regex' => 'IBAN, TR ile başlayan 26 karakter olmalıdır.',
            'required_if_accepted' => 'Havaleyi açmak için bu alan gereklidir.',
        ]);

        Setting::write(Setting::PAYMENT_IYZICO_ENABLED, $request->boolean('iyzico_enabled') ? '1' : '0');
        Setting::write(Setting::PAYMENT_BANK_ENABLED, $request->boolean('bank_transfer_enabled') ? '1' : '0');
        Setting::write(Setting::BANK_NAME, $data['bank_name'] ?? null);
        Setting::write(Setting::BANK_ACCOUNT_HOLDER, $data['bank_account_holder'] ?? null);
        Setting::write(Setting::BANK_IBAN, $data['bank_iban'] ?: null);
        Setting::write(Setting::BANK_NOTE, $data['bank_note'] ?? null);

        return back()->with('status', 'Ödeme ayarları kaydedildi.');
    }

    /**
     * ISO 13616 mod-97 check: move the first four characters to the end, letters become 10–35.
     */
    private static function hasValidIbanChecksum(string $iban): bool
    {
        $digits = '';

        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $char) {
            $digits .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;

        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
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
