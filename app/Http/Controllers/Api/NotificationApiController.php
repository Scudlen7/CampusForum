<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Notification;
use App\Models\Post;
use App\Models\StudentCertification;
use Illuminate\Http\Request;

class NotificationApiController extends Controller
{
    public function index(Request $request)
    {
        $items = Notification::query()
            ->where('user_id', $request->user()->id)
            ->with('actor:id,username,nickname')
            ->when($request->boolean('unread'), fn ($query) => $query->where('is_read', false))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        $notices = $items->getCollection();
        $posts = Post::visible()->whereKey($notices->where('notifiable_type', Post::class)->pluck('notifiable_id')->all())
            ->pluck('title', 'id');
        $comments = Comment::visibleOnForum()->whereKey($notices->where('notifiable_type', Comment::class)->pluck('notifiable_id')->all())
            ->with('post:id,title')->get()->keyBy('id');

        return response()->json([
            'data' => $notices->map(fn (Notification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'type_label' => Notification::TYPE_LABELS[$n->type] ?? '通知',
                'actor' => $n->actor?->displayName(),
                'summary' => match ($n->notifiable_type) {
                    Post::class => $posts->get($n->notifiable_id) ?? '原讨论已不可访问',
                    Comment::class => $comments->get($n->notifiable_id)?->post?->title ?? '原评论已不可访问',
                    default => $n->data['content'] ?? '',
                },
                'has_target' => in_array($n->notifiable_type, [Post::class, Comment::class, StudentCertification::class], true),
                'is_read' => $n->is_read,
                'created_at' => $n->created_at?->toISOString(),
            ]),
            'total' => $items->total(),
            'current_page' => $items->currentPage(),
            'last_page' => $items->lastPage(),
            'unread_count' => $request->user()->notifications()->where('is_read', false)->count(),
        ]);
    }

    public function unreadCount(Request $request)
    {
        $count = Notification::where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->count();

        return response()->json(['count' => $count]);
    }

    public function markRead(Request $request)
    {
        Notification::where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json(['message' => 'ok']);
    }

    public function markOneRead(Request $request, int $id)
    {
        $notice = $request->user()->notifications()->findOrFail($id);
        $notice->update(['is_read' => true]);

        return response()->json(['message' => '已读']);
    }

    public function open(Request $request, int $id)
    {
        $notice = $request->user()->notifications()->findOrFail($id);
        $notice->update(['is_read' => true]);
        if ($notice->notifiable_type === StudentCertification::class) {
            return response()->json(['url' => route('user.certification', absolute: false)]);
        }

        $commentId = $notice->notifiable_type === Comment::class ? $notice->notifiable_id : ($notice->data['comment_id'] ?? null);
        if ($commentId) {
            $comment = Comment::visibleOnForum()->find($commentId);
            $url = $comment ? route('posts.show', $comment->post_id, false).'#comment-'.$comment->id : null;
        } else {
            $url = $notice->notifiable_type === Post::class && Post::visible()->whereKey($notice->notifiable_id)->exists()
                ? route('posts.show', $notice->notifiable_id, false) : null;
        }

        return response()->json(['url' => $url, 'message' => $url ? null : '原内容已隐藏或移除，暂时无法访问。']);
    }
}
