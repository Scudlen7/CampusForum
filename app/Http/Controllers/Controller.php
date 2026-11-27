<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class Controller
{
    protected function pageProps(Request $request, array $extra = []): array
    {
        $user = $request->user();
        $unreadCount = 0;

        if ($user) {
            $unreadCount = Notification::where('user_id', $user->id)
                ->where('is_read', false)
                ->count();
        }

        return array_merge([
            'pageTitle' => '华东师范大学校园论坛',
            'user' => $user ? [
                'id' => $user->id,
                'username' => $user->username,
                'nickname' => $user->nickname,
                'is_certified' => $user->is_certified,
            ] : null,
            'isAdmin' => $user?->isAdmin() ?? false,
            'unreadCount' => $unreadCount,
            'csrfToken' => csrf_token(),
            'flash' => [
                'success' => session('success'),
                'error' => session('error'),
            ],
        ], $extra);
    }

    protected function storeUploadedFile(UploadedFile $file, string $directory, string $disk = 'local'): string
    {
        $extension = $file->guessExtension() ?: 'bin';
        $filename = Str::uuid().'.'.strtolower($extension);
        $path = trim($directory, '/').'/'.$filename;

        abort_unless(Storage::disk($disk)->put($path, $file->get()), 503, '暂时无法保存图片，请稍后重试');

        return $path;
    }

    protected function filterAdminList(Request $request, Builder $query, Closure $search, bool $queue = false): void
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:128'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            ...($queue ? ['status' => ['nullable', 'in:pending,processed']] : []),
        ]);

        if (isset($filters['q'])) {
            $search($query, '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%');
        }
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<', Carbon::parse($filters['to'])->addDay()->toDateString());
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status'] === 'pending' ? '=' : '!=', 0);
        }
    }
}
