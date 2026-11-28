<template>
    <AppShell :page-title="pageTitle" :active-menu="personalBookmarks ? 'profile' : 'forum'" :user="user" :is-admin="isAdmin" :unread-count="unreadCount">
        <div class="forum-ui community-page topic-layout">
            <AccountNav v-if="personalBookmarks" active="bookmarks" :username="user.username" class="bookmark-nav" />
            <nav v-else class="surface-panel section-nav topic-categories" aria-label="论坛分类">
                <h2>论坛分类</h2>
                <a v-for="item in categories" :key="item.slug" :href="categoryUrl(item.slug)"
                    :aria-current="item.slug === (categorySlug || '') ? 'page' : undefined">
                    <component :is="categoryIcons[item.slug] || PhFolder" :size="19" aria-hidden="true" />
                    {{ item.name }}
                </a>
            </nav>
            <section class="topic-main page-stack">
                <div class="community-hero page-heading topic-heading">
                    <h1>{{ categoryName || '全部帖子' }}</h1>
                    <a v-if="user && !personalBookmarks" class="forum-primary" href="/posts/create">
                        <PhPencilSimple :size="18" aria-hidden="true" />发帖
                    </a>
                </div>
                <label v-if="!personalBookmarks" class="topic-category-select">论坛分类
                    <select :value="categorySlug || ''" @change="location.href = categoryUrl($event.target.value)">
                        <option v-for="item in categories" :key="item.slug" :value="item.slug">{{ item.name }}</option>
                    </select>
                </label>
                <p v-if="categoryError" role="alert">论坛分类加载失败，请刷新重试。</p>
                <form class="surface-panel topic-filters" method="get" :action="categoryPath(categorySlug)">
                    <label>标题 <input name="q" maxlength="128" type="search" :value="filters.get('q') || ''"></label>
                    <label>标签
                        <input name="tag" maxlength="32" type="search" list="topic-tag-options"
                            :value="filters.get('tag') || ''" @input="suggestTags($event.target.value)">
                    </label>
                    <datalist id="topic-tag-options">
                        <option v-for="tag in suggestions" :key="tag" :value="tag" />
                    </datalist>
                    <label>排序
                        <select name="sort" :value="filters.get('sort') || 'latest'">
                            <option value="latest">最新发布</option>
                            <option value="recent">最近回复</option>
                        </select>
                    </label>
                    <label v-if="categorySlug === 'tech-help'">解决状态
                        <select name="solution" :value="filters.get('solution') || ''">
                            <option value="">全部</option>
                            <option value="unsolved">待解决</option>
                            <option value="solved">已解决</option>
                        </select>
                    </label>
                    <div class="topic-search-actions">
                        <button type="submit" class="forum-primary"><PhMagnifyingGlass :size="16" aria-hidden="true" />搜索</button>
                        <a class="forum-quiet" aria-label="清空筛选" :href="categoryPath(categorySlug)">清空</a>
                    </div>
                </form>
                <div class="surface-panel topics-panel">
                    <table v-if="result?.data.length" class="topic-table">
                        <thead>
                            <tr><th scope="col">标题</th><th scope="col">板块</th><th scope="col">作者</th><th scope="col">互动</th><th scope="col">最近回复</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="post in result.data" :key="post.id">
                                <td>
                                    <a class="topic-title-link" :href="'/posts/' + post.id">{{ post.title }}</a>
                                    <span v-if="post.category_slug === 'tech-help'" class="status-chip topic-state" :class="post.is_solved ? 'success' : 'pending'">
                                        {{ post.is_solved ? '已解决' : '待解决' }}
                                    </span>
                                </td>
                                <td><span class="topic-chip">{{ post.category }}</span></td>
                                <td><span class="topic-author"><span class="member-avatar" aria-hidden="true">{{ initial(post.author) }}</span>{{ post.author }}</span></td>
                                <td><span class="topic-interaction">{{ post.comment_count }} 回复</span><span class="topic-interaction">{{ post.view_count }} 浏览</span></td>
                                <td><span class="mobile-time">最近回复：</span>{{ post.last_reply_at || '暂无回复' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <nav class="topic-pagination" aria-label="帖子分页">
                        <a v-if="result?.current_page > 1" class="forum-secondary" :href="pageUrl(result.current_page - 1)">上一页</a>
                        <span role="status">{{ status }}</span>
                        <a v-if="result?.current_page < result?.last_page" class="forum-secondary" :href="pageUrl(result.current_page + 1)">下一页</a>
                    </nav>
                </div>
            </section>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { PhBooks, PhChatCircle, PhFolder, PhGraduationCap, PhLifebuoy, PhMagnifyingGlass, PhPencilSimple, PhRocketLaunch, PhSquaresFour } from '@phosphor-icons/vue';
import AppShell from './AppShell.vue';
import AccountNav from './AccountNav.vue';
import { apiFetch } from '../ui/api';

const props = defineProps({
    pageTitle: { type: String, default: '论坛' },
    user: { type: Object, default: null },
    isAdmin: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
    categorySlug: { type: String, default: null },
    categoryName: { type: String, default: null },
    personalBookmarks: { type: Boolean, default: false },
});

const location = window.location;
const categoryIcons = {
    '': PhSquaresFour,
    checkin: PhBooks,
    'tech-help': PhLifebuoy,
    'tech-discussion': PhChatCircle,
    showcase: PhRocketLaunch,
    'campus-life': PhGraduationCap,
};
const initial = (author) => Array.from((author || '').trim())[0] || '同';
const current = new URLSearchParams(location.search);
const filters = new URLSearchParams();
for (const key of ['q', 'tag', 'sort', 'solution', 'page']) {
    if (current.get(key)) {
        filters.set(key, current.get(key));
    }
}
const categories = ref([{ slug: '', name: '全部帖子' }]);
if (props.categorySlug) {
    categories.value.push({ slug: props.categorySlug, name: props.categoryName });
}
const categoryError = ref(false);
const result = ref(null);
const suggestions = ref([]);
const failed = ref(false);
let suggestionTimer;
let suggestionRequest = 0;

const status = computed(() => {
    if (failed.value) return '帖子列表加载失败，请刷新重试。';
    if (!result.value) return '正在加载帖子…';
    if (!result.value.total) return '没有符合条件的帖子';
    return '第 ' + result.value.current_page + ' / ' + result.value.last_page + ' 页，共 ' + result.value.total + ' 条';
});

function categoryPath(slug) {
    if (props.personalBookmarks) return '/user/bookmarks';
    return slug ? '/forum/' + encodeURIComponent(slug) : '/forum';
}

function categoryUrl(slug) {
    const next = new URLSearchParams(filters);
    next.delete('page');
    if (slug !== 'tech-help') next.delete('solution');
    return categoryPath(slug) + (next.size ? '?' + next : '');
}

function pageUrl(page) {
    const next = new URLSearchParams(filters);
    next.set('page', page);
    return '?' + next;
}

function suggestTags(value) {
    clearTimeout(suggestionTimer);
    const request = ++suggestionRequest;
    suggestionTimer = setTimeout(async () => {
        try {
            const query = value.trim() ? new URLSearchParams({ q: value.trim() }) : 'hot=1';
            const { data } = await apiFetch('/api/meta/tags?' + query);
            if (suggestionRequest === request) {
                suggestions.value = data.map((tag) => tag.name);
            }
        } catch {
            if (suggestionRequest === request) suggestions.value = [];
        }
    }, 180);
}

onMounted(async () => {
    if (!props.personalBookmarks) {
        apiFetch('/api/meta/categories')
            .then(({ data }) => { categories.value.splice(1, categories.value.length - 1, ...data); })
            .catch(() => { categoryError.value = true; });
    }
    suggestTags(filters.get('tag') || '');
    const query = new URLSearchParams(filters);
    if (props.personalBookmarks) query.set('bookmarks', '1');
    if (props.categorySlug) query.set('category', props.categorySlug);
    if (!query.has('sort')) query.set('sort', 'latest');
    try {
        const posts = await apiFetch('/api/posts?' + query);
        if (posts.current_page > posts.last_page) {
            location.replace(pageUrl(posts.last_page));
            return;
        }
        result.value = posts;
    } catch {
        failed.value = true;
    }
});

onBeforeUnmount(() => clearTimeout(suggestionTimer));
</script>

<style scoped>
.topic-layout { display: grid; grid-template-columns: 12rem minmax(0,1fr); gap: 20px; align-items: start; }
.topic-main { min-width: 0; }
.bookmark-nav { display: grid; }
.topic-heading { padding: 24px; }
.topic-filters, .topic-pagination { display: flex; align-items: end; gap: 8px; flex-wrap: wrap; padding: 12px 16px; }
.topic-filters label, .topic-category-select { display: grid; gap: 4px; font-size: .875rem; color: var(--muted); min-width: 0; }
.topic-filters input { width: 10rem; max-width: 100%; }
.topic-search-actions { display: flex; align-items: center; gap: 4px; }
.topic-pagination { align-items: center; color: var(--muted); font-size: .875rem; }
.topic-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.topic-table th, .topic-table td { border-bottom: 1px solid var(--line); padding: 11px 12px; text-align: left; overflow-wrap: anywhere; }
.topic-table th { background: var(--surface-subtle); color: var(--muted); font-size: .875rem; font-weight: 650; }
.topic-table th:first-child { width: 34%; border-top-left-radius: var(--radius-panel); }
.topic-table th:last-child { width: 22%; border-top-right-radius: var(--radius-panel); }
.topic-table tr:hover td { background: var(--surface-subtle); }
.topic-table td:not(:first-child) { color: var(--muted); font-size: .875rem; line-height: 1.4; }
.topic-author { display: flex; gap: 6px; align-items: center; }
.topic-author .member-avatar { width: 24px; height: 24px; font-size: .75rem; }
.topic-interaction { display: block; }
.topic-state { margin-left: 6px; }
.topic-category-select, .mobile-time { display: none; }

@media (max-width: 1000px) {
    .topic-layout { grid-template-columns: 10.5rem minmax(0,1fr); gap: 12px; }
}
@media (max-width: 850px) {
    .topic-layout { display: block; }
    .topic-categories { display: none; }
    .bookmark-nav { display: flex; margin-bottom: 12px; }
    .topic-category-select { display: grid; }
    .topic-table, .topic-table tbody { display: block; }
    .topic-table thead { position: absolute; width: 1px; height: 1px; clip-path: inset(50%); overflow: hidden; }
    .topic-table tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px 8px; padding: 12px 14px; border-bottom: 1px solid var(--line); }
    .topic-table td { border: 0; padding: 0; }
    .topic-table td:first-child, .topic-table td:last-child { grid-column: 1 / -1; }
    .topic-table td:nth-child(3) { grid-row: 2; grid-column: 1; }
    .topic-table td:nth-child(4) { grid-column: 1 / -1; }
    .topic-interaction { display: inline; margin-right: 8px; }
    .mobile-time { display: inline; }
}
@media (max-width: 450px) {
    .topic-heading, .topic-filters { padding: 12px; }
    .topic-filters { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); }
    .topic-filters:has(select[name='solution']) .topic-search-actions { grid-column: 1 / -1; }
    .topic-filters input, .topic-filters select { width: 100%; }
}
</style>
