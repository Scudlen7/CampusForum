<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\AdminLogService;
use App\Services\PostDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PostAdminController extends Controller
{
    public function __construct(
        private AdminLogService $adminLog,
        private PostDeletionService $postDeletion,
    ) {}

    public function index(Request $request)
    {
        return view('admin.posts', [
            'pageScript' => 'admin-posts',
            'pageProps' => $this->pageProps($request, ['pageTitle' => '帖子管理', 'activeMenu' => 'admin']),
        ]);
    }

    public function apiIndex(Request $request)
    {
        $query = Post::with('user:id,username');
        $this->filterAdminList($request, $query, fn ($items, $pattern) => $items->whereRaw("title LIKE ? ESCAPE '!'", [$pattern]));
        $posts = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
        $logs = $this->adminLog->latestFor(Post::class, $posts->getCollection(), ['toggle_hidden_post']);

        return response()->json([
            'data' => $posts->getCollection()->map(fn (Post $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'author' => $p->user?->username,
                'status' => $p->status,
                'is_hidden' => $p->is_hidden,
                'is_pinned' => $p->is_pinned,
                'created_at' => $p->created_at?->toDateTimeString(),
                'moderated_by' => $logs->get($p->id)?->admin?->username,
                'moderated_at' => $logs->get($p->id)?->created_at?->toDateTimeString(),
                'moderation_reason' => $logs->get($p->id)?->detail['reason'] ?? null,
            ]),
            'total' => $posts->total(),
            'last_page' => $posts->lastPage(),
        ]);
    }

    public function toggleHidden(Request $request, Post $post)
    {
        $data = $request->validate(['hidden' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:255']]);
        $hidden = (bool) $data['hidden'];
        DB::transaction(function () use ($request, $post, $data, $hidden) {
            $post = Post::lockForUpdate()->findOrFail($post->id);
            abort_if($post->is_hidden === $hidden, 409, '该帖子已处置，请刷新列表');
            $post->update(['is_hidden' => $hidden]);
            $this->adminLog->log($request, 'toggle_hidden_post', Post::class, $post->id, ['reason' => $data['reason'], 'hidden' => $hidden]);
        });

        return response()->json(['message' => 'ok', 'is_hidden' => $hidden]);
    }

    public function togglePinned(Request $request, Post $post)
    {
        $post->update(['is_pinned' => ! $post->is_pinned]);
        $this->adminLog->log($request, 'toggle_pinned_post', Post::class, $post->id);

        return response()->json(['message' => 'ok', 'is_pinned' => $post->is_pinned]);
    }

    public function destroy(Request $request, Post $post)
    {
        $postId = $post->id;

        $this->postDeletion->forceDelete($post);
        $this->adminLog->log($request, 'delete_post', Post::class, $postId);

        return response()->json(['message' => '帖子及关联数据已永久删除']);
    }
}
