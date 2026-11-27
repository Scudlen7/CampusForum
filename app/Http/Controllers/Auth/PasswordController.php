<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordController extends Controller
{
    public function requestForm()
    {
        return view('auth.password');
    }

    public function sendLink(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email', 'max:128']]);
        try {
            Password::sendResetLink($credentials);
        } catch (TransportExceptionInterface $error) {
            report($error);
        }

        $expiry = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return back()->with('status', '如果该邮箱已注册，稍后会收到密码重置链接。链接有效期为 '.$expiry.' 分钟。');
    }

    public function resetForm(Request $request, string $token)
    {
        return view('auth.password', ['token' => $token, 'email' => $request->input('email')]);
    }

    public function reset(Request $request)
    {
        $credentials = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:128'],
            'password' => ['required', 'string', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed', PasswordRule::min(8)],
        ], ['password.regex' => '密码最多 72 字节，且不能包含空字符。']);

        $status = Password::reset($credentials, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PasswordReset) {
            return back()->withInput($request->only('email'))->withErrors(['email' => '链接已失效，请重新申请密码重置。']);
        }

        return redirect()->route('login')->with('success', '密码已重置，请使用新密码登录。');
    }
}
