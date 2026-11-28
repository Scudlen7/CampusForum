<template>
    <AppShell :page-title="pageTitle" active-menu="forum" :user="user" :is-admin="isAdmin" :unread-count="unreadCount">
        <div class="forum-ui post-detail">
            <article class="surface-panel post-article">
                <a class="topic-chip post-category" :href="'/forum/' + encodeURIComponent(post.category_slug)">{{ post.category }}</a>
                <h1>{{ post.title }}</h1>
                <div class="post-show-meta post-detail-row">
                    <span class="member-avatar" aria-hidden="true">{{ initial(post.author) }}</span>
                    <a :href="'/user/' + encodeURIComponent(post.author_username)">{{ post.author }}</a>
                    <span v-if="post.author_certified" class="post-certified">✓ 已认证</span>
                    <time>{{ post.created_at }}</time>
                </div>
                <div v-if="post.tags?.length" class="post-detail-row post-tags">
                    <a v-for="tag in post.tags" :key="tag" :href="'/forum?tag=' + encodeURIComponent(tag)">#{{ tag }}</a>
                </div>
                <div class="post-content-body" v-html="post.content_html"></div>
                <p class="post-show-stats">{{ post.view_count }} 浏览 · {{ likes }} 赞 · {{ post.comment_count }} 评论</p>
                <div v-if="user" class="post-detail-row post-actions">
                    <button type="button" class="forum-secondary" :disabled="pending.like" @click="likePost"><PhThumbsUp :size="18" aria-hidden="true" />点赞 / 取消</button>
                    <button type="button" class="forum-secondary" :aria-pressed="bookmarked" :disabled="pending.bookmark"
                        @click="toggleSubscription('bookmark', bookmarked)"><PhBookmarkSimple :size="18" aria-hidden="true" />{{ bookmarked ? '取消收藏' : '收藏' }}</button>
                    <button type="button" class="forum-secondary" :aria-pressed="following" :disabled="pending.follow"
                        @click="toggleSubscription('follow', following)"><PhBell :size="18" aria-hidden="true" />{{ following ? '取消关注' : '关注主题' }}</button>
                    <button type="button" class="forum-quiet" @click="reportOpen = true">举报</button>
                    <a v-if="post.is_owner || isAdmin" class="forum-quiet" :href="'/posts/' + post.id + '/edit'">编辑帖子</a>
                </div>
            </article>

            <section class="surface-panel comments-panel" aria-labelledby="comments-title">
                <h2 id="comments-title">评论</h2>
                <p v-if="accepted" class="post-answer">已解决 · <a :href="'#comment-' + accepted">查看已采纳答案</a></p>
                <p v-else-if="techHelp">待解决</p>
                <p v-if="anchorMissing" role="status">这条评论已隐藏或移除。</p>
                <p v-if="loadError" role="alert">{{ loadError }}</p>
                <p v-else-if="!comments" role="status">正在加载评论…</p>
                <p v-else-if="!comments.length">暂无评论</p>
                <article v-for="comment in comments" :id="'comment-' + comment.id" :key="comment.id" class="comment-item" tabindex="-1">
                    <div class="post-detail-row">
                        <span class="member-avatar" aria-hidden="true">{{ initial(comment.author) }}</span>
                        <strong>{{ comment.author }}</strong>
                        <span v-if="comment.author_certified" class="post-certified">✓ 已认证</span>
                        <time>{{ comment.created_at }}</time>
                        <span v-if="accepted === comment.id" class="post-answer">已采纳答案</span>
                    </div>
                    <div class="comment-text">{{ comment.content }}</div>
                    <div v-if="user" class="post-detail-row comment-actions">
                        <button type="button" class="forum-quiet" @click="startReply(comment, comment)"><PhArrowBendUpLeft :size="16" aria-hidden="true" />回复</button>
                        <button v-if="canAccept" type="button" class="forum-quiet" :disabled="pending.answer"
                            @click="accept(comment.id)">{{ accepted === comment.id ? '取消采纳' : '采纳答案' }}</button>
                    </div>
                    <article v-for="reply in comment.replies" :id="'comment-' + reply.id" :key="reply.id"
                        class="comment-reply" tabindex="-1">
                        <div class="post-detail-row">
                            <span class="member-avatar" aria-hidden="true">{{ initial(reply.author) }}</span>
                            <strong>{{ reply.author }}</strong>
                            <span v-if="reply.reply_to">回复 @{{ reply.reply_to }}</span>
                            <time>{{ reply.created_at }}</time>
                            <span v-if="accepted === reply.id" class="post-answer">已采纳答案</span>
                        </div>
                        <div class="comment-text">{{ reply.content }}</div>
                        <div v-if="user" class="post-detail-row comment-actions">
                            <button type="button" class="forum-quiet" @click="startReply(reply, comment)"><PhArrowBendUpLeft :size="16" aria-hidden="true" />回复</button>
                            <button v-if="canAccept" type="button" class="forum-quiet" :disabled="pending.answer"
                                @click="accept(reply.id)">{{ accepted === reply.id ? '取消采纳' : '采纳答案' }}</button>
                        </div>
                    </article>
                </article>
                <form v-if="user" id="reply-form" class="post-comment-form" @submit.prevent="submitComment">
                    <label for="comment-content">{{ replyTarget ? '正在回复 @' + replyTarget.author : '发表评论' }}</label>
                    <textarea id="comment-content" ref="replyField" v-model="content" required maxlength="2000" rows="4"></textarea>
                    <div class="post-detail-row">
                        <button type="submit" class="forum-primary" :disabled="pending.comment">提交评论</button>
                        <button v-if="replyTarget" type="button" class="forum-secondary" @click="replyTarget = null">取消回复</button>
                    </div>
                </form>
                <p v-else><a href="/login">登录后发表评论</a></p>
            </section>

            <ElDialog v-if="user" v-model="reportOpen" title="举报帖子"
                width="min(28rem, calc(100% - 2rem))" append-to-body @closed="reportError = ''">
                <form class="forum-ui post-comment-form" @submit.prevent="report">
                    <label>原因
                        <select name="reason">
                            <option value="1">违规内容</option><option value="2">广告</option>
                            <option value="3">色情</option><option value="4">侮辱</option><option value="5">其他</option>
                        </select>
                    </label>
                    <label>说明 <textarea name="description" rows="3" maxlength="255"></textarea></label>
                    <p v-if="reportError" role="alert">{{ reportError }}</p>
                    <div class="post-detail-row">
                        <button type="submit" class="forum-primary" :disabled="pending.report">提交举报</button>
                        <button type="button" class="forum-secondary" @click="reportOpen = false">取消</button>
                    </div>
                </form>
            </ElDialog>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import { PhArrowBendUpLeft, PhBell, PhBookmarkSimple, PhThumbsUp } from '@phosphor-icons/vue';
import { ElDialog } from 'element-plus/es/components/dialog/index.mjs';
import 'element-plus/es/components/dialog/style/css';
import AppShell from './AppShell.vue';
import { apiFetch } from '../ui/api';
import { showError, showSuccess } from '../ui/message';

const props = defineProps({
    pageTitle: { type: String, default: '帖子详情' },
    user: { type: Object, default: null },
    isAdmin: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
    post: { type: Object, required: true },
});
const postApi = '/api/posts/' + props.post.id;
const techHelp = props.post.category_slug === 'tech-help';
const canAccept = computed(() => techHelp && props.post.is_owner);
const accepted = ref(props.post.accepted_comment_id);
const bookmarked = ref(props.post.bookmarked);
const following = ref(props.post.following);
const likes = ref(props.post.like_count);
const comments = ref(null);
const loadError = ref('');
const reportError = ref('');
const anchorMissing = ref(false);
const content = ref('');
const replyTarget = ref(null);
const replyField = ref(null);
const reportOpen = ref(false);
const initial = (author) => Array.from((author || '').trim())[0] || '同';
const pending = reactive({});

async function loadComments() {
    try {
        const result = await apiFetch(postApi + '/comments');
        comments.value = result.data;
        loadError.value = '';
    } catch {
        loadError.value = '评论加载失败，请刷新重试。';
    }
}

onMounted(async () => {
    await loadComments();
    if (loadError.value || !/^#comment-\d+$/.test(window.location.hash)) return;
    await nextTick();
    const target = document.getElementById(window.location.hash.slice(1));
    anchorMissing.value = !target;
    target?.focus();
    target?.scrollIntoView({ block: 'center' });
});

function startReply(comment, root) {
    replyTarget.value = { author: comment.author, parent_id: root.id, reply_to_id: comment.id };
    replyField.value?.focus();
}

async function submitComment() {
    if (pending.comment || !content.value.trim()) return;
    pending.comment = true;
    try {
        const result = await apiFetch(postApi + '/comments', {
            method: 'POST',
            body: JSON.stringify({ content: content.value, parent_id: replyTarget.value?.parent_id, reply_to_id: replyTarget.value?.reply_to_id }),
        });
        window.location.hash = 'comment-' + result.data.id;
        window.location.reload();
    } catch (error) {
        showError(error.message);
        pending.comment = false;
    }
}

async function accept(comment) {
    if (pending.answer) return;
    pending.answer = true;
    try {
        const result = await apiFetch(postApi + '/answer', {
            method: 'PUT',
            body: JSON.stringify({ comment_id: accepted.value === comment ? null : comment, expected_comment_id: accepted.value }),
        });
        accepted.value = result.accepted_comment_id;
    } catch (error) {
        showError(error.message);
    } finally {
        pending.answer = false;
    }
}

async function toggleSubscription(kind, enabled) {
    if (pending[kind]) return;
    pending[kind] = true;
    try {
        const result = await apiFetch(postApi + '/' + kind, { method: 'PUT', body: JSON.stringify({ enabled: !enabled }) });
        const state = kind === 'bookmark' ? bookmarked : following;
        state.value = result.enabled;
    } catch (error) {
        showError(error.message);
    } finally {
        pending[kind] = false;
    }
}

async function likePost() {
    if (pending.like) return;
    pending.like = true;
    try {
        const result = await apiFetch('/api/likes/toggle', {
            method: 'POST', body: JSON.stringify({ type: 'post', id: props.post.id }),
        });
        likes.value = result.like_count;
        showSuccess(result.liked ? '已点赞' : '已取消点赞');
    } catch (error) {
        showError(error.message);
    } finally {
        pending.like = false;
    }
}

async function report(event) {
    if (pending.report) return;
    const form = event.currentTarget;
    const values = new FormData(form);
    pending.report = true;
    reportError.value = '';
    try {
        await apiFetch('/api/reports', {
            method: 'POST',
            body: JSON.stringify({ type: 'post', id: props.post.id, reason: Number(values.get('reason')), description: values.get('description') }),
        });
        form.reset();
        reportOpen.value = false;
        showSuccess('举报已提交');
    } catch (error) {
        reportError.value = error.message;
    } finally {
        pending.report = false;
    }
}
</script>

<style scoped>
.post-detail { max-width: 59rem; width: calc(100% - 32px); margin: 32px auto 48px; display: grid; gap: 16px; overflow-wrap: anywhere; }
.post-article, .comments-panel { padding: clamp(16px, 4vw, 32px); }
.post-category { margin-bottom: 12px; }
.post-detail h1 { margin-bottom: 12px; }
.post-detail-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 8px; }
.post-detail-row time { font-size: .875rem; color: var(--muted); }
.post-show-meta { margin-bottom: 16px; }
.post-show-meta a { text-decoration: none; font-weight: 650; }
.post-tags { margin-bottom: 16px; }
.post-tags a { padding: 3px 8px; border-radius: 20px; background: var(--accent-subtle); text-decoration: none; font-size: .875rem; }
.post-content-body { padding: 12px 0; }
.post-show-stats { border-top: 1px solid var(--line); padding-top: 12px; }
.post-actions { margin: 12px 0 0; }
.post-actions [aria-pressed="true"] { background: var(--accent-subtle); border-color: var(--accent); color: var(--accent); }
#comments-title { margin-bottom: 16px; }
.comments-panel > p { margin-bottom: 12px; }
.post-comment-form { display: grid; gap: 12px; }
.post-comment-form label { display: grid; gap: 6px; }
#reply-form { margin-top: 16px; background: var(--surface-subtle); border: 1px solid var(--line); border-radius: var(--radius); padding: 16px; }
#reply-form label { font-weight: 650; }
#reply-form .post-detail-row { margin-bottom: 0; }
.comment-item { border: 1px solid var(--line); border-radius: var(--radius); padding: 16px; margin-bottom: 12px; scroll-margin-top: 128px; }
.comment-reply { border: 1px solid var(--line); border-radius: var(--radius-sm); background: var(--surface-subtle); margin-top: 12px; padding: 12px; scroll-margin-top: 128px; }
.comment-reply .member-avatar { width: 28px; height: 28px; }
.comment-text { margin-bottom: 8px; white-space: pre-wrap; line-height: 1.65; }
.comment-actions { margin-bottom: 0; }
.post-answer { color: var(--success); font-weight: 650; }
.post-answer a { color: inherit; }
.post-detail :target { outline: 2px solid var(--accent); background: var(--accent-subtle); }
@media (max-width: 540px) {
    .post-detail { width: calc(100% - 24px); margin-top: 16px; }
    .comment-item { padding: 12px; }
}
</style>
