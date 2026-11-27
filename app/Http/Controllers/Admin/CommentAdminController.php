<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Services\AdminLogService;
use App\Services\CommentDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommentAdminController extends Controller
{
    public function __construct(
        private AdminLogService $adminLog,
        private CommentDeletionService $commentDeletion,
    ) {}

    public function index(Request $request)
    {
        return view('admin.comments', [
            'pageScript' => 'admin-comments',
            'pageProps' => $this->pageProps($request, ['pageTitle' => '评论管理', 'activeMenu' => 'admin']),
        ]);
    }

    public function apiIndex(Request $request)
    {
        $query = Comment::with(['user:id,username', 'post:id,title']);
        $this->filterAdminList($request, $query, fn ($items, $pattern) => $items->where(fn ($matches) => $matches
            ->whereRaw("content LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereHas('post', fn ($post) => $post->whereRaw("title LIKE ? ESCAPE '!'", [$pattern]))));
        $comments = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
        $logs = $this->adminLog->latestFor(Comment::class, $comments->getCollection(), ['toggle_hidden_comment']);

        return response()->json([
            'data' => $comments->getCollection()->map(fn (Comment $c) => [
                'id' => $c->id,
                'content' => Str::limit($c->content, 80),
                'author' => $c->user?->username,
                'post_title' => $c->post?->title,
                'status' => $c->status,
                'status_label' => $c->status === Comment::STATUS_NORMAL ? '正常' : '已隐藏',
                'created_at' => $c->created_at?->toDateTimeString(),
                'moderated_by' => $logs->get($c->id)?->admin?->username,
                'moderated_at' => $logs->get($c->id)?->created_at?->toDateTimeString(),
                'moderation_reason' => $logs->get($c->id)?->detail['reason'] ?? null,
            ]),
            'total' => $comments->total(),
            'last_page' => $comments->lastPage(),
        ]);
    }

    public function toggleHidden(Request $request, Comment $comment)
    {
        $data = $request->validate(['hidden' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:255']]);
        $hidden = (bool) $data['hidden'];
        $status = $hidden ? Comment::STATUS_DELETED : Comment::STATUS_NORMAL;
        DB::transaction(function () use ($request, $comment, $data, $status, $hidden) {
            $comment = Comment::lockForUpdate()->findOrFail($comment->id);
            abort_if(($comment->status !== Comment::STATUS_NORMAL) === $hidden, 409, '该评论已处置，请刷新列表');
            $comment->update(['status' => $status]);
            $this->adminLog->log($request, 'toggle_hidden_comment', Comment::class, $comment->id, ['reason' => $data['reason'], 'hidden' => $hidden]);
        });

        return response()->json(['message' => '已更新', 'status' => $status]);
    }

    public function destroy(Request $request, Comment $comment)
    {
        $commentId = $comment->id;

        $this->commentDeletion->forceDelete($comment);
        $this->adminLog->log($request, 'delete_comment', Comment::class, $commentId);

        return response()->json(['message' => '评论及关联数据已永久删除']);
    }
}
