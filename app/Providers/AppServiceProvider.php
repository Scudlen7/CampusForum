<?php

namespace App\Providers;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Observers\CommentObserver;
use App\Observers\LikeObserver;
use App\Observers\PostObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Comment::observe(CommentObserver::class);
        Like::observe(LikeObserver::class);
        Post::observe(PostObserver::class);

        RateLimiter::for('login', fn (Request $request) => [
            $this->limit(Limit::perMinute(30)->by($request->ip())),
            $this->limit(Limit::perMinute(5)->by(Str::lower((string) $request->string('login')).'|'.$request->ip())),
        ]);
        RateLimiter::for('register', fn (Request $request) => $this->limit(Limit::perHour(5)->by($request->ip())));
        RateLimiter::for('registration-code', function (Request $request) {
            $email = $request->input('email');
            $address = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                $this->limit(Limit::perMinute(6)->by('ip:'.$request->ip())),
                $this->limit(Limit::perMinute(1)->by('email:'.hash('sha256', $address))),
            ];
        });
        RateLimiter::for('password', fn (Request $request) => $this->limit(Limit::perMinute(6)->by($request->ip())));
        foreach (['post' => 10, 'comment' => 20, 'report' => 5, 'upload' => 15, 'certification' => 4, 'password-change' => 5] as $key => $count) {
            RateLimiter::for($key, fn (Request $request) => $this->limit(Limit::perMinute($count)->by($request->user()->id)));
        }
    }

    private function limit(Limit $limit): Limit
    {
        return $limit->response(function (Request $request, array $headers) {
            $message = '操作过于频繁，请在 '.($headers['Retry-After'] ?? 60).' 秒后重试。';

            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['message' => $message], 429, $headers)
                : response()->view('errors.429', ['message' => $message], 429, $headers);
        });
    }
}
