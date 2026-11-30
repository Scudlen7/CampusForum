<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed', 'different:current_password', PasswordRule::min(8)],
        ], [
            'current_password.required' => '请输入当前密码。',
            'password.regex' => '密码最多 72 字节，且不能包含空字符。',
            'password.confirmed' => '两次输入的新密码不一致。',
            'password.different' => '新密码必须与当前密码不同。',
        ]);

        $user = $request->user();
        DB::transaction(function () use ($user, $data) {
            $account = User::lockForUpdate()->findOrFail($user->getKey());
            if (! Hash::check($data['current_password'], $account->password)) {
                throw ValidationException::withMessages(['current_password' => '当前密码不正确。']);
            }

            $account->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
            Password::deleteToken($account);
        });

        $user->refresh();
        $request->session()->migrate(true);

        return response()->json(['message' => '密码已更新。你可以继续使用当前会话。']);
    }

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
