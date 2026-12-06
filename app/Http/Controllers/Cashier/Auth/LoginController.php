<?php

namespace App\Http\Controllers\Cashier\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Support\Facades\Auth;
use Hesto\MultiAuth\Traits\LogsoutGuard;
use Illuminate\Http\Request;

use App\Models\MacAdd;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login / registration.
     *
     * @var string
     */
    public $redirectTo = '/cashier';
    public $redirectAfterLogout = '/cashier';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('cashier.guest', ['except' => 'logout']);
    }

    /**
     * Show the application's login form.
     *
     * @return \Illuminate\Http\Response
     */
    public function showLoginForm()
    {
        // $mac = MacAdd::where('address', substr(exec('getmac'), 0, 17))->first();

        // if($mac != null)
            return view('cashier.auth.login');
        // else
        //     return redirect('/');
    }

    /**
     * Get the guard to be used during authentication.
     *
     * @return \Illuminate\Contracts\Auth\StatefulGuard
     */
    protected function guard()
    {
        return Auth::guard('cashier');
    }

    public function logout(Request $request)
    {
        $this->guard()->logout();
        $request->session()->flush();
        $request->session()->regenerate();
        return redirect($this->redirectAfterLogout);
    }

    /** Pegawai non-kasir (hanya untuk absensi) tidak boleh masuk halaman kasir. */
    protected function authenticated(Request $request, $user)
    {
        if (! $user->isKasir()) {
            $this->guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('cashier.login')
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Akun ini pegawai non-kasir, tidak bisa masuk kasir.']);
        }
    }

    protected function credentials(Request $request)
    {
        $data = $request->only('email', 'password');
        $data['password'] = $data['password'] . \App\Cashier::PASSWORD_SUFFIX;
        return $data;
    }
}
