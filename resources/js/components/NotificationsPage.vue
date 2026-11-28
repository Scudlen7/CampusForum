<template>
    <AppShell :page-title="pageTitle" active-menu="notifications" :user="user" :is-admin="isAdmin" :unread-count="count">
        <section class="community-page surface-panel forum-ui notice-list">
            <h1>消息中心</h1>
            <div class="notice-controls">
                <a class="forum-quiet" href="/notifications" :aria-current="!unreadOnly ? 'page' : undefined">全部</a>
                <a class="forum-quiet" href="/notifications?unread=1" :aria-current="unreadOnly ? 'page' : undefined">未读</a>
                <button class="forum-secondary" type="button" :disabled="busy" @click="load(page)">刷新</button>
                <button class="forum-secondary" type="button" :disabled="busy || !count" @click="handle('/mark-read')">全部标记已读</button>
            </div>
            <p v-if="feedback" role="status">{{ feedback }}</p>
            <p v-if="error" class="form-errors" role="alert">{{ error }}</p>
            <p v-else-if="!data" class="empty-state" role="status">正在加载消息…</p>
            <p v-else-if="!data.length" class="empty-state">{{ unreadOnly ? '没有未读消息' : '暂无消息' }}</p>
            <ul v-else>
                <li v-for="item in data" :key="item.id">
                    <div class="notice-controls">
                        <strong>{{ item.type_label }}</strong>
                        <span>{{ item.actor || '系统' }}</span>
                        <span class="status-chip" :class="{ pending: !item.is_read }">{{ item.is_read ? '已读' : '未读' }}</span>
                        <time :datetime="item.created_at">{{ item.created_at ? date.format(new Date(item.created_at)) : '' }}</time>
                    </div>
                    <div class="notice-controls">
                        <button v-if="item.has_target" class="forum-quiet" type="button" :disabled="busy" @click="handle('/' + item.id + '/open')">
                            {{ item.summary || '查看消息' }}
                        </button>
                        <span v-else>{{ item.summary }}</span>
                        <button v-if="!item.is_read" class="forum-secondary" type="button" :disabled="busy" @click="handle('/' + item.id + '/mark-read')">标记已读</button>
                    </div>
                </li>
            </ul>
            <nav v-if="lastPage > 1" class="notice-controls" aria-label="消息分页">
                <a v-if="page > 1" class="forum-secondary" :href="pageUrl(page - 1)">上一页</a>
                <span>第 {{ page }} / {{ lastPage }} 页</span>
                <a v-if="page < lastPage" class="forum-secondary" :href="pageUrl(page + 1)">下一页</a>
            </nav>
        </section>
    </AppShell>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import AppShell from './AppShell.vue';
import { apiFetch } from '../ui/api';

const props = defineProps({
    pageTitle: { type: String, default: '消息中心' },
    user: { type: Object, required: true },
    isAdmin: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
});
const baseUrl = '/api/notifications';
const query = new URLSearchParams(window.location.search);
const unreadOnly = query.get('unread') === '1';
const page = ref(Math.max(1, Number(query.get('page')) || 1));
const lastPage = ref(1);
const count = ref(props.unreadCount);
const data = ref(null);
const error = ref('');
const feedback = ref('');
const busy = ref(false);
const date = new Intl.DateTimeFormat('zh-CN', { timeZone: 'Asia/Shanghai', dateStyle: 'medium', timeStyle: 'short' });

function pageUrl(target) {
    return '?' + new URLSearchParams({ page: target, ...(unreadOnly ? { unread: '1' } : {}) });
}

async function load(target) {
    busy.value = true;
    error.value = '';
    try {
        const result = await apiFetch(baseUrl + pageUrl(target));
        if (result.current_page > result.last_page) {
            window.location.replace(pageUrl(result.last_page));
            return;
        }
        data.value = result.data;
        page.value = result.current_page;
        lastPage.value = result.last_page;
        count.value = result.unread_count;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

async function handle(path) {
    busy.value = true;
    error.value = '';
    feedback.value = '';
    try {
        const result = await apiFetch(baseUrl + path, { method: 'POST' });
        if (result.url) {
            window.location.assign(result.url);
            return;
        }
        feedback.value = result.message === 'ok' ? '已将全部消息标记为已读。' : result.message;
        if (unreadOnly && page.value > 1 && data.value?.length === 1) {
            await load(page.value - 1);
        } else {
            await load(page.value);
        }
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

onMounted(() => load(page.value));
</script>

<style scoped>
.notice-list { max-width: 53rem; padding: clamp(16px, 4vw, 24px); }
.notice-list h1 { margin-bottom: 16px; }
.notice-controls { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.notice-controls a[aria-current] { background: var(--accent-subtle); }
.notice-list ul { list-style: none; padding: 0; }
.notice-list li { border: 1px solid var(--line); border-radius: var(--radius); padding: 12px; margin-bottom: 8px; overflow-wrap: anywhere; }
.notice-list li .notice-controls + .notice-controls { margin-top: 8px; }
.notice-list time { color: var(--muted); font-size: .875rem; }
.notice-list button { overflow-wrap: anywhere; text-align: left; }
</style>
