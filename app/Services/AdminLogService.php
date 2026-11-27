<?php

namespace App\Services;

use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AdminLogService
{
    public function log(Request $request, string $action, ?string $targetType = null, ?int $targetId = null, array $detail = []): void
    {
        AdminLog::create([
            'admin_id' => $request->user()->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'detail' => $detail,
            'ip' => $request->ip(),
        ]);
    }

    public function latestFor(string $type, Collection $rows, array $actions): Collection
    {
        $ids = AdminLog::where('target_type', $type)->whereIn('target_id', $rows->pluck('id'))
            ->whereIn('action', $actions)->groupBy('target_id')->selectRaw('MAX(id)');

        return AdminLog::with('admin:id,username')->whereIn('id', $ids)->get()->keyBy('target_id');
    }
}
