<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DemoKmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Entrée dans la démo depuis kmt-service.com : /demo/entrer?jeton=… */
class DemoController extends Controller
{
    public function entrer(Request $request, DemoKmt $demo)
    {
        $jeton = (string) $request->query('jeton', '');
        $ok = $demo->verifier($jeton);
        $compte = $ok ? User::where('email', config('demo.email'))->first() : null;
        if (! $compte) {
            return redirect()->away(config('demo.retour'));
        }

        Auth::guard('web')->login($compte);
        $request->session()->regenerate();
        $request->session()->put([
            'demo_jeton' => $jeton,
            'demo_code' => $ok['code'],
            'demo_expire' => $ok['expire'],
            'demo_file' => [],
        ]);

        return redirect()->route('dashboard');
    }
}
