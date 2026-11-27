<template>
    <AppShell :page-title="pageTitle" :active-menu="personalBookmarks ? 'profile' : 'forum'" :user="user" :is-admin="isAdmin" :unread-count="unreadCount">
        <div class="forum-ui topic-layout">
            <nav class="topic-categories" :aria-label="personalBookmarks ? '用户中心' : '论坛分类'">
                <template v-if="personalBookmarks">
                    <a href="/user/settings">个人设置</a>
                    <a href="/user/certification">学号认证</a>
                    <a href="/user/bookmarks" aria-current="page">我的收藏</a>
                </template>
                <template v-else>
                <a v-for="item in categories" :key="item.slug" :href="categoryUrl(item.slug)"
                    :aria-current="item.slug === (categorySlug || '') ? 'page' : undefined">
                    {{ item.icon }} {{ item.name }}
                </a>
                </template>
            </nav>
            <section class="topic-main">
                <div class="topic-heading">
                    <h1>{{ categoryName || '全部帖子' }}</h1>
                    <a v-if="user && !personalBookmarks" class="forum-primary" href="/posts/create">发帖</a>
                </div>
                <label v-if="!personalBookmarks" class="topic-category-select">论坛分类
                    <select :value="categorySlug || ''" @change="location.href = categoryUrl($event.target.value)">
                        <option v-for="item in categories" :key="item.slug" :value="item.slug">{{ item.name }}</option>
                    </select>
                </label>
                <p v-if="categoryError" role="alert">论坛分类加载失败，请刷新重试。</p>
                <form class="topic-filters" method="get" :action="categoryPath(categorySlug)">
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
                    <button type="submit" class="forum-primary">搜索</button>
                    <a :href="categoryPath(categorySlug)">清空筛选</a>
                </form>
                <table v-if="result?.data.length" class="topic-table">
                    <thead>
                        <tr><th scope="col">标题</th><th scope="col">板块</th><th scope="col">作者</th><th scope="col">互动</th><th scope="col">最近回复</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="post in result.data" :key="post.id">
                            <td>
                                <a :href="'/posts/' + post.id">{{ post.title }}</a>
                                <span v-if="post.category_slug === 'tech-help'" class="topic-state">
                                    {{ post.is_solved ? '已解决' : '待解决' }}
                                </span>
                            </td>
                            <td>{{ post.category }}</td>
                            <td>{{ post.author }}</td>
                            <td>{{ post.comment_count }} 回复 · {{ post.view_count }} 浏览</td>
                            <td><span class="mobile-time">最近回复：</span>{{ post.last_reply_at || '暂无回复' }}</td>
                        </tr>
                    </tbody>
                </table>
                <nav class="topic-pagination" aria-label="帖子分页">
                    <a v-if="result?.current_page > 1" :href="pageUrl(result.current_page - 1)">上一页</a>
                    <span role="status">{{ status }}</span>
                    <a v-if="result?.current_page < result?.last_page" :href="pageUrl(result.current_page + 1)">下一页</a>
                </nav>
            </section>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppShell from './AppShell.vue';
import { apiFetch } from '../dhx/api';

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
const current = new URLSearchParams(location.search);
const filters = new URLSearchParams();
for (const key of ['q', 'tag', 'sort', 'solution', 'page']) {
    if (current.get(key)) {
        filters.set(key, current.get(key));
    }
}
const categories = ref([{ slug: '', name: '全部帖子', icon: '📋' }]);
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
.topic-layout { display: grid; grid-template-columns: 220px minmax(0, 1fr); min-height: 100%; }
.topic-categories { padding: 0.75rem; border-right: 1px solid #e0e0e0; }
.topic-categories a { display: block; padding: 0.7rem; overflow-wrap: anywhere; }
.topic-main { padding: 1rem; }
.topic-heading, .topic-filters, .topic-pagination { display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap; }
.topic-heading { justify-content: space-between; }
.topic-heading h1 { margin: 0; }
.topic-filters, .topic-pagination { padding: 0.75rem 0; }
.topic-filters label, .topic-category-select { display: grid; gap: 0.25rem; }
.topic-filters input { width: 10rem; }
.topic-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.topic-table th, .topic-table td { border-bottom: 1px solid #e0e0e0; padding: 0.65rem; text-align: left; overflow-wrap: anywhere; }
.topic-table th { background: #f5f7fa; }
.topic-table th:first-child { width: 37%; }
.topic-table th:last-child { width: 22%; }
.topic-state { display: inline-block; margin-left: 0.5rem; color: #2e633a; font-size: 0.85rem; }
.topic-category-select, .mobile-time { display: none; }

@media (max-width: 900px) {
    .topic-layout { display: block; }
    .topic-categories { display: none; }
    .topic-category-select { display: grid; margin-top: 0.75rem; }
    .topic-table, .topic-table tbody, .topic-table tr, .topic-table td { display: block; }
    .topic-table thead { position: absolute; width: 1px; height: 1px; clip-path: inset(50%); overflow: hidden; }
    .topic-table tr { border-top: 1px solid #e0e0e0; padding: 0.6rem 0; }
    .topic-table td { border: 0; padding: 0.25rem 0; }
    .topic-table td:first-child { font-weight: 700; }
    .topic-table td:not(:first-child) { font-size: 0.9rem; color: #494949; }
    .mobile-time { display: inline; }
}
@media (max-width: 450px) {
    .topic-filters label { flex-basis: calc(50% - 0.375rem); min-width: 0; }
    .topic-filters input, .topic-filters select { width: 100%; }
}
</style>
