<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('forum:create-admin', function () {
    $input = [
        'username' => $this->ask('管理员用户名'),
        'email' => $this->ask('管理员邮箱'),
        'password' => $this->secret('设置密码（至少 16 个字符）'),
        'password_confirmation' => $this->secret('再次输入密码'),
    ];
    $validator = Validator::make($input, [
        'username' => ['required', 'alpha_dash', 'min:3', 'max:32', 'unique:users,username'],
        'email' => ['required', 'email', 'max:128', 'unique:users,email'],
        'password' => ['required', 'confirmed', 'min:16', 'regex:/\A[^\x00]{1,72}\z/'],
    ], ['password.regex' => '密码最多 72 字节，且不能包含空字符。']);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    User::create([
        'username' => $input['username'],
        'email' => $input['email'],
        'password' => $input['password'],
        'role' => User::ROLE_ADMIN,
    ]);
    $this->info('管理员账号已创建。');

    return 0;
})->purpose('独立创建校园论坛管理员');
