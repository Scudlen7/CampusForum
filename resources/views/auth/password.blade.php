<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($token) ? '设置新密码' : '找回密码' }} - 华东师范大学校园论坛</title>
    @vite('resources/css/forum.css')
</head>
<body class="auth-page">
    <main class="forum-ui auth-native">
        <h1>{{ isset($token) ? '设置新密码' : '找回密码' }}</h1>
        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ isset($token) ? route('password.update') : route('password.email') }}">
            @csrf
            @isset($token)
                <input type="hidden" name="token" value="{{ $token }}">
            @endisset
            <label>注册邮箱
                <input type="email" name="email" value="{{ old('email', $email ?? '') }}" autocomplete="email" required maxlength="128">
            </label>
            @isset($token)
                <label>新密码（至少 8 个字符）
                    <input type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72">
                </label>
                <label>确认新密码
                    <input type="password" name="password_confirmation" autocomplete="new-password" required minlength="8" maxlength="72">
                </label>
            @endisset
            <button type="submit" class="forum-primary">{{ isset($token) ? '保存新密码' : '发送重置链接' }}</button>
        </form>
        <a href="{{ route('login') }}">返回登录</a>
    </main>
</body>
</html>
