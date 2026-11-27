<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\StudentCertification;
use App\Models\User;
use App\Services\AdminLogService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CertificationAdminController extends Controller
{
    public function __construct(private AdminLogService $adminLog, private NotificationService $notifications) {}

    public function index(Request $request)
    {
        return view('admin.certifications', [
            'pageScript' => 'admin-certifications',
            'pageProps' => $this->pageProps($request, ['pageTitle' => '认证审核', 'activeMenu' => 'admin']),
        ]);
    }

    public function apiIndex(Request $request)
    {
        $query = StudentCertification::with(['user:id,username', 'reviewer:id,username']);
        $this->filterAdminList($request, $query, fn ($items, $pattern) => $items->whereHas('user',
            fn ($user) => $user->whereRaw("username LIKE ? ESCAPE '!'", [$pattern])), true);
        $items = $query->orderBy('status')->orderByDesc('created_at')->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => $items->getCollection()->map(fn (StudentCertification $c) => [
                'id' => $c->id,
                'username' => $c->user?->username,
                'student_no' => $c->student_no,
                'status' => $c->status,
                'created_at' => $c->created_at?->toDateTimeString(),
                'reviewed_by' => $c->reviewer?->username,
                'reviewed_at' => $c->reviewed_at?->toDateTimeString(),
                'revision' => $c->revision,
            ]),
            'total' => $items->total(),
            'last_page' => $items->lastPage(),
        ]);
    }

    public function image(StudentCertification $certification)
    {
        $disk = Storage::disk('local');
        $path = $certification->image_path;
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approve(Request $request, StudentCertification $certification)
    {
        $request->validate(['revision' => ['sometimes', 'integer', 'min:0']]);
        DB::transaction(function () use ($request, $certification) {
            $certification = $this->pendingApplication($certification, $request->integer('revision'));
            $certification->update([
                'status' => StudentCertification::STATUS_APPROVED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'reject_reason' => null,
            ]);
            $certification->user->update(['is_certified' => true]);
            $this->adminLog->log($request, 'approve_cert', StudentCertification::class, $certification->id, [
                'revision' => $certification->revision,
            ]);
            $this->notifications->notify($certification->user_id, Notification::TYPE_SYSTEM, null,
                StudentCertification::class, $certification->id, ['content' => '学号认证已通过']);
        });

        return response()->json(['message' => '已通过']);
    }

    public function reject(Request $request, StudentCertification $certification)
    {
        $data = $request->validate([
            'reject_reason' => ['required', 'string', 'max:255'],
            'revision' => ['sometimes', 'integer', 'min:0'],
        ]);
        DB::transaction(function () use ($request, $certification, $data) {
            $certification = $this->pendingApplication($certification, $request->integer('revision'));
            $certification->update([
                'status' => StudentCertification::STATUS_REJECTED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'reject_reason' => $data['reject_reason'],
            ]);
            $this->adminLog->log($request, 'reject_cert', StudentCertification::class, $certification->id, [
                'revision' => $certification->revision,
                'reason' => $data['reject_reason'],
            ]);
            $this->notifications->notify($certification->user_id, Notification::TYPE_SYSTEM, null,
                StudentCertification::class, $certification->id, ['content' => '学号认证申请未通过']);
        });

        return response()->json(['message' => '已拒绝']);
    }

    private function pendingApplication(StudentCertification $certification, int $revision): StudentCertification
    {
        User::lockForUpdate()->findOrFail($certification->user_id);
        $application = StudentCertification::lockForUpdate()->findOrFail($certification->id);
        abort_unless($application->status === StudentCertification::STATUS_PENDING, 409, '该申请已审核');
        abort_unless($application->revision === $revision, 409, '申请材料已重新提交，请刷新后审核');

        return $application;
    }
}
