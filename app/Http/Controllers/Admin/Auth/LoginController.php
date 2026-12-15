<?php

namespace App\Http\Controllers\Admin\Auth;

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

    use AuthenticatesUsers { attemptLogin as protected attemptLoginBawaan; }

    /**
     * Where to redirect users after login / registration.
     *
     * @var string
     */
    public $redirectTo = '/admin';
    public $redirectAfterLogout = '/admin';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('admin.guest', ['except' => 'logout']);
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
            return view('admin.auth.login');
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
        return Auth::guard('admin');
    }

    public function logout(Request $request)
    {
        $this->guard()->logout();
        $request->session()->flush();
        $request->session()->regenerate();
        return redirect($this->redirectAfterLogout);
    }

    /**
     * Akun nonaktif ditolak. Pesannya hanya muncul bila password benar,
     * supaya tidak membocorkan akun mana yang ada.
     */
    protected function attemptLogin(Request $request)
    {
        $admin = \App\Admin::where('email', (string) $request->input('email'))->first();
        if ($admin && ! $admin->bolehLogin()
            && \Illuminate\Support\Facades\Hash::check((string) $request->input('password') . \App\Admin::PASSWORD_SUFFIX, $admin->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => \App\Admin::PESAN_NONAKTIF]);
        }

        return $this->attemptLoginBawaan($request);
    }

    protected function credentials(Request $request)
    {
        $data = $request->only('email', 'password');
        $data['password'] = $data['password'] . \App\Admin::PASSWORD_SUFFIX;
        
        return $data;
    }
}
