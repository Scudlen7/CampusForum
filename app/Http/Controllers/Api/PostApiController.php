<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Post;
use App\Models\Tag;
use App\Observers\PostObserver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PostApiController extends Controller
{
    public function index(Request $request)
    {
        $query = Post::query()
            ->with(['user:id,username,nickname,is_certified', 'category:id,name,slug', 'tags:id,name'])
            ->visible()
            ->withMax(['comments as last_reply_at' => fn ($comment) => $comment->visibleOnForum()], 'created_at')
            ->withExists('acceptedAnswer');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:128'],
            'tag' => ['nullable', 'string', 'max:32'],
            'category' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'in:latest,recent'],
            'solution' => ['nullable', 'in:solved,unsolved'],
        ]);

        if ($request->boolean('bookmarks')) {
            abort_unless($request->user(), 401);
            $query->whereIn('posts.id', $request->user()->bookmarks()->select('posts.id')->getQuery());
        }

        if (! empty($filters['category'])) {
            $query->whereHas('category', fn ($category) => $category
                ->where('slug', $filters['category'])->where('is_active', true));
        }

        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $pattern = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("title LIKE ? ESCAPE '!'", [$pattern]);
        }

        $tag = trim($filters['tag'] ?? '');
        if ($tag !== '') {
            $query->whereHas('tags', fn ($tags) => $tags->where('name', $tag));
        }

        if (isset($filters['solution'])) {
            $query->whereHas('category', fn ($category) => $category->where('slug', 'tech-help')->where('is_active', true));
            if ($filters['solution'] === 'solved') {
                $query->whereHas('acceptedAnswer');
            } else {
                $query->whereDoesntHave('acceptedAnswer');
            }
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->boolean('pinned')) {
            $query->where('is_pinned', true);
        }

        if ($request->boolean('hot')) {
            $query->orderByDesc('like_count')->orderByDesc('comment_count');
        } elseif (($filters['sort'] ?? null) === 'recent') {
            $query->orderByDesc('last_reply_at')->orderByDesc('created_at');
        } elseif (($filters['sort'] ?? null) === 'latest') {
            $query->orderByDesc('created_at');
        } else {
            $query->orderByDesc('is_pinned')->orderByDesc('created_at');
        }

        $perPage = max(1, min($request->integer('per_page', 20), 50));
        $paginator = $query->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Post $post) => $this->transform($post)),
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:128'],
            'content' => ['required', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:32'],
            'submission_key' => ['sometimes', 'required', 'uuid'],
        ]);

        $category = Category::findOrFail($data['category_id']);

        $user = $request->user();
        $post = DB::transaction(function () use ($user, $data, $category) {
            $key = $data['submission_key'] ?? null;
            if ($key) {
                $user->newQuery()->lockForUpdate()->findOrFail($user->id);
                $existing = $user->posts()->withTrashed()->where('submission_key', $key)->first();
                if ($existing) {
                    abort_unless(! $existing->trashed() && $existing->isVisible(), 409, '此前发布的帖子已不可访问');

                    return $existing;
                }
            }

            $post = $user->posts()->create([
                'category_id' => $category->id,
                'type' => Post::typeFromCategory($category),
                'title' => $data['title'],
                'content' => $data['content'],
                'status' => Post::STATUS_NORMAL,
                'submission_key' => $key,
            ]);
            $this->syncTags($post, $data['tags'] ?? []);

            return $post;
        });

        return response()->json(['data' => $this->transform($post->load('user', 'category', 'tags'))], $post->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, Post $post)
    {
        abort_unless($post->isVisible() || $request->user()->isAdmin(), 404);

        if ($post->user_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            abort(403);
        }

        $data = $request->validate([
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'title' => ['sometimes', 'string', 'max:128'],
            'content' => ['sometimes', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:32'],
        ]);

        $oldTagIds = $post->tags()->pluck('tags.id')->all();
        $updateData = collect($data)->except('tags')->all();

        if (array_key_exists('category_id', $updateData)) {
            $category = Category::findOrFail($updateData['category_id']);
            $updateData['type'] = Post::typeFromCategory($category);
        }

        $post->update($updateData);

        if (array_key_exists('tags', $data)) {
            $this->syncTags($post, $data['tags'] ?? []);
            PostObserver::syncTagCounts($post, $oldTagIds, $post->tags()->pluck('tags.id')->all());
        }

        return response()->json(['data' => $this->transform($post->fresh()->load('user', 'category', 'tags'))]);
    }

    public function answer(Request $request, Post $post)
    {
        $data = $request->validate([
            'comment_id' => ['present', 'nullable', 'integer', 'min:1'],
            'expected_comment_id' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $selected = isset($data['comment_id']) ? (int) $data['comment_id'] : null;
        $expected = isset($data['expected_comment_id']) ? (int) $data['expected_comment_id'] : null;

        DB::transaction(function () use ($request, $post, $selected, $expected) {
            $post = Post::lockForUpdate()->findOrFail($post->id);
            abort_unless($post->isVisible() && $post->category?->slug === 'tech-help', 404);
            abort_unless($post->user_id === $request->user()->id, 403);
            $current = $post->acceptedAnswer()->value('comments.id');
            abort_unless($current === $expected || $current === $selected, 409, '采纳状态已变化，请刷新后重试');

            if ($selected !== null) {
                abort_unless($post->comments()->visibleOnForum()->lockForUpdate()->find($selected), 422, '只能采纳本帖可见的回复');
            }

            $post->accepted_comment_id = $selected;
            $post->save();
        }, 3);

        return response()->json(['accepted_comment_id' => $selected]);
    }

    public function subscribe(Request $request, Post $post, string $kind)
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        abort_unless($post->isVisible(), 404);

        $key = ['post_id' => $post->id, 'user_id' => $request->user()->id, 'kind' => $kind];
        if ($data['enabled']) {
            DB::table('post_subscriptions')->insertOrIgnore($key);
        } else {
            DB::table('post_subscriptions')->where($key)->delete();
        }

        return response()->json(['enabled' => (bool) $data['enabled']]);
    }

    private function syncTags(Post $post, array $tagNames): void
    {
        $tagIds = [];
        foreach ($tagNames as $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            $slug = Str::slug($name);
            if ($slug === '') {
                $slug = md5($name);
            }
            $tag = Tag::firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'post_count' => 0]
            );
            $tagIds[] = $tag->id;
        }

        $oldTagIds = $post->tags()->pluck('tags.id')->all();
        $post->tags()->sync($tagIds);
        PostObserver::syncTagCounts($post, $oldTagIds, $tagIds);
    }

    private function transform(Post $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'category' => $post->category?->name,
            'category_slug' => $post->category?->slug,
            'author' => $post->user?->displayName(),
            'author_username' => $post->user?->username,
            'author_certified' => (bool) $post->user?->is_certified,
            'view_count' => $post->view_count,
            'like_count' => $post->like_count,
            'comment_count' => $post->comment_count,
            'is_pinned' => $post->is_pinned,
            'created_at' => $post->created_at?->toDateTimeString(),
            'last_reply_at' => $post->last_reply_at,
            'is_solved' => $post->category?->slug === 'tech-help' && $post->accepted_answer_exists,
            'tags' => $post->tags?->pluck('name')->all() ?? [],
        ];
    }
}
