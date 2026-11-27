<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Comment;
use App\Models\Notification;
use App\Models\Post;
use App\Models\StudentCertification;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification as Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrialUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_answer_selection_rejects_other_users_posts_and_stale_requests(): void
    {
        $owner = User::factory()->create();
        $student = User::factory()->create();
        $post = $this->helpPost($owner);
        $other = $this->helpPost($owner);
        $answer = $this->reply($post, $student);
        $second = $this->reply($post, $student);
        $foreign = $this->reply($other, $student);
        $url = "/api/posts/{$post->id}/answer";

        $this->actingAs($student)->putJson($url, ['comment_id' => $answer->id, 'expected_comment_id' => null])->assertForbidden();
        $this->actingAs($owner)->putJson($url, ['comment_id' => $foreign->id, 'expected_comment_id' => null])->assertUnprocessable();
        $this->putJson($url, ['comment_id' => $answer->id, 'expected_comment_id' => null])->assertOk();
        $this->putJson($url, ['comment_id' => $second->id, 'expected_comment_id' => null])->assertConflict();
        $this->getJson('/api/posts?category=tech-help&solution=solved')->assertJsonPath('data.0.id', $post->id)
            ->assertJsonPath('data.0.is_solved', true)->assertJsonPath('total', 1);
        $this->putJson($url, ['comment_id' => null, 'expected_comment_id' => $answer->id])->assertOk();
        $this->putJson($url, ['comment_id' => $answer->id, 'expected_comment_id' => null])->assertOk();

        $answer->update(['status' => Comment::STATUS_DELETED]);
        $this->get('/posts/'.$post->id)->assertViewHas('pageProps.post.accepted_comment_id', null);
        $this->getJson('/api/posts?category=tech-help&solution=solved')->assertJsonPath('total', 0);
        $this->putJson($url, ['comment_id' => $second->id, 'expected_comment_id' => null])->assertOk();
        $second->forceDelete();
        $this->assertNull($post->fresh()->accepted_comment_id);
    }

    public function test_recent_replies_rank_all_pages_and_ignore_hidden_threads(): void
    {
        $owner = User::factory()->create();
        $older = $this->helpPost($owner);
        $newer = $this->helpPost($owner);
        $reply = $this->reply($older, $owner);
        $parent = $this->reply($newer, $owner);
        $this->reply($newer, $owner, $parent->id);
        $parent->update(['status' => Comment::STATUS_PENDING]);

        $this->getJson('/api/posts?sort=latest&per_page=1')->assertJsonPath('data.0.id', $newer->id);
        $this->getJson('/api/posts?sort=recent&per_page=1')->assertJsonPath('data.0.id', $older->id)
            ->assertJsonPath('data.0.last_reply_at', $reply->created_at->toDateTimeString());
        $this->getJson('/api/posts?sort=recent&per_page=1&page=2')->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.last_reply_at', null);
    }

    public function test_bookmarks_are_private_and_followers_receive_one_notice_per_new_reply(): void
    {
        $owner = User::factory()->create();
        $follower = User::factory()->create();
        $writer = User::factory()->create();
        $post = $this->helpPost($owner);
        $url = '/api/posts/'.$post->id;
        $root = $this->reply($post, $follower);

        $this->getJson('/api/posts?bookmarks=1')->assertUnauthorized();
        $this->actingAs($follower)->putJson($url.'/bookmark', ['enabled' => true])->assertOk();
        $this->putJson($url.'/bookmark', ['enabled' => true])->assertOk();
        $this->putJson($url.'/follow', ['enabled' => true])->assertOk();
        $this->assertDatabaseCount('post_subscriptions', 2);
        $this->getJson('/api/notifications')->assertJsonPath('total', 0);
        $this->getJson('/api/posts?bookmarks=1')->assertJsonPath('data.0.id', $post->id);
        $this->actingAs($owner)->putJson($url.'/follow', ['enabled' => true])->assertOk();
        $this->getJson('/api/posts?bookmarks=1')->assertJsonPath('total', 0);

        $reply = $this->actingAs($writer)->postJson($url.'/comments', [
            'content' => '回复关注者', 'parent_id' => $root->id, 'reply_to_id' => $root->id,
        ])->assertCreated()->json('data.id');
        $this->assertSame(1, $owner->notifications()->count());
        $notice = $follower->notifications()->sole();
        $this->postJson("/api/notifications/{$notice->id}/open")->assertNotFound();
        $this->actingAs($follower)->postJson("/api/notifications/{$notice->id}/open")->assertOk()
            ->assertJsonPath('url', "/posts/{$post->id}#comment-{$reply}");
        $this->getJson('/api/notifications?unread=1')->assertJsonPath('total', 0);

        $this->putJson($url.'/follow', ['enabled' => false])->assertOk();
        $this->actingAs($writer)->postJson($url.'/comments', ['content' => '取消关注后发布'])->assertCreated();
        $this->assertSame(1, $follower->notifications()->count());
        $post->update(['is_hidden' => true]);
        $this->actingAs($follower)->getJson('/api/posts?bookmarks=1')->assertJsonPath('total', 0);
        $this->postJson("/api/notifications/{$notice->id}/open")->assertJsonPath('url', null);
        $this->getJson('/api/notifications')->assertJsonMissing(['summary' => $post->title]);
    }

    public function test_notification_history_paginates_and_certification_notice_contains_only_result(): void
    {
        $student = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $application = $student->certification()->create([
            'student_no' => '123456', 'image_path' => 'private.jpg', 'status' => StudentCertification::STATUS_PENDING,
        ]);
        foreach (range(1, 21) as $i) {
            $student->notifications()->create(['type' => Notification::TYPE_SYSTEM, 'data' => ['content' => '消息 '.$i]]);
        }
        $url = "/admin/api/certifications/{$application->id}/reject";
        $this->actingAs($admin)->postJson($url, ['reject_reason' => '材料不清晰'])->assertOk();
        $this->postJson($url, ['reject_reason' => '重复审核'])->assertConflict();

        $this->actingAs($student)->getJson('/api/notifications?unread=1')->assertJsonCount(20, 'data')
            ->assertJsonPath('last_page', 2)->assertJsonPath('data.0.summary', '学号认证申请未通过')
            ->assertJsonMissing(['summary' => '材料不清晰']);
        $first = $student->notifications()->latest('id')->firstOrFail();
        $this->postJson("/api/notifications/{$first->id}/open")->assertJsonPath('url', '/user/certification');
        $this->getJson('/api/notifications?unread=1&page=2')->assertJsonCount(1, 'data')->assertJsonPath('total', 21);
        $this->getJson('/api/notifications?page=2')->assertJsonCount(2, 'data');
    }

    public function test_admin_lists_can_find_second_page_and_repeat_moderation_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $student = User::factory()->create();
        User::factory()->count(25)->create();
        $oldest = $this->helpPost($student, ['title' => '回归 1']);
        foreach (range(2, 25) as $index) {
            $this->reply($this->helpPost($student, ['title' => '回归 '.$index]), $student);
        }
        $this->reply($oldest, $student);

        $this->actingAs($admin)->getJson('/admin/api/posts?q=回归&page=2')->assertJsonPath('last_page', 2)
            ->assertJsonCount(5, 'data')->assertJsonPath('data.4.id', $oldest->id);
        $this->getJson('/admin/api/users?page=2')->assertJsonPath('last_page', 2)->assertJsonCount(7, 'data');
        $this->getJson('/admin/api/comments?q=回归&page=2')->assertJsonPath('last_page', 2)->assertJsonCount(5, 'data');
        $url = "/admin/api/posts/{$oldest->id}/toggle-hidden";
        $this->postJson($url, ['hidden' => true, 'reason' => '测试隐藏'])->assertOk();
        $this->postJson($url, ['hidden' => true, 'reason' => '误点重试'])->assertConflict();
        $this->getJson('/posts/'.$oldest->id)->assertNotFound();
        $this->postJson($url, ['hidden' => false, 'reason' => '测试恢复'])->assertOk();
        $this->getJson('/admin/api/posts?q=回归&page=2')->assertJsonPath('data.4.moderation_reason', '测试恢复')
            ->assertJsonPath('data.4.moderated_by', $admin->username);
    }

    public function test_post_submission_retries_keep_one_post_and_its_tags(): void
    {
        $user = User::factory()->create();
        $category = $this->helpPost($user)->category;
        $data = [
            'category_id' => $category->id, 'title' => '重复提交', 'content' => '测试',
            'submission_key' => (string) Str::uuid(), 'tags' => ['重试'],
        ];
        $id = $this->actingAs($user)->postJson('/api/posts', $data)->assertCreated()->json('data.id');
        $this->postJson('/api/posts', $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertSame(1, $user->posts()->where('submission_key', $data['submission_key'])->count());
        $this->assertSame(1, Post::findOrFail($id)->tags()->count());
    }

    public function test_password_reset_is_single_use_and_expired_tokens_are_rejected(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        $reset = Mail::sent($user, ResetPassword::class)->sole();
        $url = "/reset-password/{$reset->token}?email=".urlencode($user->email);
        $this->get($url)->assertOk()->assertSee('设置新密码');
        $payload = ['email' => $user->email, 'token' => $reset->token, 'password' => 'NewPassword-2468', 'password_confirmation' => 'NewPassword-2468'];
        $this->post('/reset-password', $payload)->assertRedirect('/login');
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->from($url)->post('/reset-password', $payload)->assertSessionHasErrors('email');

        $payload['token'] = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_login_limit_explains_when_the_request_can_be_retried(): void
    {
        $data = ['login' => 'unknown', 'password' => 'wrong'];
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/login', $data)->assertUnprocessable();
        }
        $response = $this->postJson('/login', $data)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertStringContainsString('秒后重试', $response->json('message'));
        $this->travel(61)->seconds();
        $this->postJson('/login', $data)->assertUnprocessable();
    }

    public function test_admin_is_created_with_an_independent_password(): void
    {
        $this->artisan('forum:create-admin')
            ->expectsQuestion('管理员用户名', 'trial_admin')
            ->expectsQuestion('管理员邮箱', 'trial-admin@example.test')
            ->expectsQuestion('设置密码（至少 16 个字符）', 'Independent-Admin-2468')
            ->expectsQuestion('再次输入密码', 'Independent-Admin-2468')
            ->assertSuccessful();

        $admin = User::where('username', 'trial_admin')->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check('Independent-Admin-2468', $admin->password));
    }

    private function helpPost(User $user, array $attributes = []): Post
    {
        $category = Category::firstOrCreate(['slug' => 'tech-help'], ['name' => '技术求助', 'is_active' => true]);

        return $user->posts()->create(array_merge([
            'category_id' => $category->id, 'title' => '求助标题', 'content' => '内容', 'status' => Post::STATUS_NORMAL,
        ], $attributes));
    }

    private function reply(Post $post, User $user, ?int $parentId = null): Comment
    {
        return $post->comments()->create([
            'user_id' => $user->id, 'content' => '评论正文', 'status' => Comment::STATUS_NORMAL, 'parent_id' => $parentId,
        ]);
    }
}
