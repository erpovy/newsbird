<?php

namespace App\Http\Controllers;

use App\Actions\DeleteUser;
use App\Services\Iyzico\IyzicoException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

    /**
     * Let a customer delete their own account and data (KVKK right to erasure).
     */
    public function destroy(Request $request, DeleteUser $deleteUser): RedirectResponse
    {
        $user = $request->user();

        // Admins must not lock the panel out; another admin can remove them instead.
        abort_if($user->is_admin, 403, 'Yönetici hesapları buradan silinemez.');

        $request->validateWithBag('deleteAccount', [
            'password' => ['required', 'current_password'],
        ]);

        try {
            $deleteUser->handle($user);
        } catch (IyzicoException) {
            return back()->withErrors(['password' => 'Aboneliğiniz iptal edilemediği için hesabınız silinmedi. Lütfen daha sonra tekrar deneyin.'], 'deleteAccount');
        }

        // logout() would cycle the remember token and re-insert the deleted row.
        Auth::guard('web')->forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Hesabınız ve tüm verileriniz silindi.');
    }
}
