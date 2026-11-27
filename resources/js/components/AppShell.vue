<template>
    <div class="forum-shell">
        <header class="forum-shell-header">
            <a class="forum-brand" href="/">华东师范大学校园论坛</a>
            <nav class="forum-shell-nav" aria-label="主导航">
                <a v-for="item in primary" :key="item.id" :href="item.url"
                    :aria-current="item.id === activeMenu ? 'page' : undefined">{{ item.label }}</a>
                <button type="button" class="forum-menu-toggle" aria-controls="forum-secondary"
                    :aria-expanded="menuOpen" @click="menuOpen = !menuOpen">菜单</button>
                <div id="forum-secondary" class="forum-shell-secondary" :class="{ 'is-open': menuOpen }">
                    <a v-for="item in secondary" :key="item.id" :href="item.url"
                        :aria-current="item.id === activeMenu ? 'page' : undefined">{{ item.label }}</a>
                    <span v-if="user" class="forum-menu-user">{{ user.nickname || user.username }}</span>
                    <button v-if="user" type="button" @click="submitHiddenForm('/logout', {})">退出</button>
                </div>
            </nav>
        </header>
        <main class="forum-shell-content" :aria-label="pageTitle">
            <slot v-if="$slots.default" />
            <div v-else ref="root" class="forum-widget-root"></div>
        </main>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Layout } from 'dhx-suite';
import { submitHiddenForm } from '../dhx/cell';
import { apiFetch } from '../dhx/api';

const props = defineProps({
    pageTitle: { type: String, default: '华东师范大学校园论坛' },
    activeMenu: { type: String, default: 'home' },
    user: { type: Object, default: null },
    isAdmin: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
});
const emit = defineEmits(['ready']);
const root = ref(null);
const menuOpen = ref(false);
const unread = ref(props.unreadCount);
watch(() => props.unreadCount, (count) => { unread.value = count; });
let layout;
let pollTimer;

const primary = [
    { id: 'home', url: '/', label: '首页' },
    { id: 'forum', url: '/forum', label: '论坛' },
];
const secondary = computed(() => {
    if (!props.user) {
        return [
            { id: 'login', url: '/login', label: '登录' },
            { id: 'register', url: '/register', label: '注册' },
        ];
    }
    const items = [
        { id: 'notifications', url: '/notifications', label: unread.value ? '消息中心（' + unread.value + '）' : '消息中心' },
        { id: 'profile', url: '/user/settings', label: '用户中心' },
    ];
    if (props.isAdmin) {
        items.push({ id: 'admin', url: '/admin', label: '后台' });
    }
    return items;
});

onMounted(() => {
    if (root.value) {
        layout = new Layout(root.value, {
            type: 'line',
            css: 'dhx_widget--bordered app-shell',
            rows: [{ id: 'content', gravity: 1 }],
        });
        emit('ready', layout.getCell('content'));
    }

    if (props.user) {
        pollTimer = setInterval(async () => {
            try {
                const { count } = await apiFetch('/api/notifications/unread-count');
                unread.value = count;
            } catch {
                // Keep the last successful count while offline.
            }
        }, 30000);
    }
});

onBeforeUnmount(() => {
    clearInterval(pollTimer);
    layout?.destructor();
});
</script>
