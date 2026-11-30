<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\RegistrationCode;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RegisterController extends Controller
{
    private const CODE_SESSION_KEY = 'registration_code';

    public function sendEmailCode(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:128', Rule::unique('users', 'email')],
        ], ['email.unique' => '这个邮箱已注册，可直接登录。']);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            Notification::route('mail', $data['email'])->notify(new RegistrationCode($code));
        } catch (TransportExceptionInterface $exception) {
            Log::warning('Registration email delivery failed.', ['exception' => $exception::class]);

            return response()->json(['message' => '验证码邮件发送失败，请稍后重试。'], 503);
        }

        $request->session()->put(self::CODE_SESSION_KEY, [
            'email' => $data['email'],
            'hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(RegistrationCode::VALID_FOR_MINUTES)->timestamp,
            'attempts' => 0,
        ]);

        return response()->json(['message' => '验证码已发送，'.RegistrationCode::VALID_FOR_MINUTES.' 分钟内有效。']);
    }

    public function showRegistrationForm(Request $request)
    {
        if ($request->user()) {
            return redirect()->route('home');
        }

        return view('auth.register', [
            'pageScript' => 'auth-register',
            'pageProps' => $this->pageProps($request, [
                'pageTitle' => '注册 - 华东师范大学校园论坛',
                'errors' => session('errors')?->getMessages() ?? [],
                'old' => Arr::only(old(), ['username', 'email', 'nickname']),
            ]),
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:32', 'alpha_dash', Rule::unique('users', 'username')],
            'email' => ['required', 'email', 'max:128', Rule::unique('users', 'email')],
            'verification_code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
            'password' => ['required', 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'nickname' => ['nullable', 'string', 'max:32'],
        ], [
            'verification_code.required' => '请输入邮箱收到的验证码。',
            'verification_code.regex' => '请输入 6 位数字验证码。',
            'password.regex' => '密码最多 72 字节，且不能包含空字符。',
        ]);

        $this->verifyEmailCode($request, $data['email'], $data['verification_code']);

        $user = new User([
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'nickname' => $data['nickname'] ?? $data['username'],
            'role' => User::ROLE_STUDENT,
        ]);
        $user->email_verified_at = now();
        $user->save();
        $request->session()->forget(self::CODE_SESSION_KEY);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', '注册成功');
    }

    private function verifyEmailCode(Request $request, string $email, string $code): void
    {
        $session = $request->session();
        $challenge = $session->get(self::CODE_SESSION_KEY);

        if (! $challenge || $challenge['email'] !== $email || $challenge['expires_at'] <= now()->timestamp) {
            throw ValidationException::withMessages(['verification_code' => '请为当前邮箱重新获取验证码。']);
        }

        if (! Hash::check($code, $challenge['hash'])) {
            if (++$challenge['attempts'] >= 5) {
                $session->forget(self::CODE_SESSION_KEY);

                throw ValidationException::withMessages(['verification_code' => '验证码尝试次数过多，请重新获取。']);
            }

            $session->put(self::CODE_SESSION_KEY, $challenge);

            throw ValidationException::withMessages(['verification_code' => '验证码不正确。']);
        }
    }
}
