<template>
    <div class="forum-shell">
        <header class="forum-shell-header">
            <div class="shell-bar">
                <a class="forum-brand" href="/">
                    <span class="brand-icon"><PhChats :size="22" aria-hidden="true" /></span>
                    <span>华东师范大学校园论坛</span>
                </a>
                <nav class="forum-shell-nav" aria-label="主导航" @keydown.esc="closeMenu">
                    <a href="/" :aria-current="activeMenu === 'home' ? 'page' : undefined">
                        <PhHouse :size="18" aria-hidden="true" />首页
                    </a>
                    <a href="/forum" :aria-current="activeMenu === 'forum' ? 'page' : undefined">
                        <PhSquaresFour :size="18" aria-hidden="true" />论坛
                    </a>
                    <button ref="menuButton" class="forum-menu-toggle" type="button" aria-controls="forum-secondary"
                        :aria-expanded="menuOpen" @click="toggleMenu">
                        <PhList :size="20" aria-hidden="true" />菜单
                    </button>
                    <div id="forum-secondary" class="forum-shell-secondary" :class="{ 'is-open': menuOpen }">
                        <template v-if="user">
                            <a href="/notifications" :aria-current="activeMenu === 'notifications' ? 'page' : undefined">
                                <PhBell :size="18" aria-hidden="true" /> 消息
                                <span v-if="unread" class="nav-count" :aria-label="unread + ' 条未读'">{{ unread }}</span>
                            </a>
                            <a href="/user/settings" :aria-current="activeMenu === 'profile' ? 'page' : undefined">用户中心</a>
                            <a v-if="isAdmin" href="/admin" :aria-current="activeMenu === 'admin' ? 'page' : undefined">后台</a>
                            <form action="/logout" method="post" class="shell-logout">
                                <input type="hidden" name="_token" :value="csrfToken()">
                                <button type="submit">退出</button>
                            </form>
                        </template>
                        <template v-else>
                            <a href="/login">登录</a>
                            <a href="/register" class="forum-primary">加入论坛</a>
                        </template>
                    </div>
                </nav>
            </div>
        </header>
        <main class="forum-shell-content" :aria-label="pageTitle">
            <slot />
        </main>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { PhBell, PhChats, PhHouse, PhList, PhSquaresFour } from '@phosphor-icons/vue';
import { apiFetch, csrfToken } from '../ui/api';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    pageTitle: { type: String, default: '华东师范大学校园论坛' },
    activeMenu: { type: String, default: 'home' },
    user: { type: Object, default: null },
    isAdmin: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
});
const menuOpen = ref(false);
const menuButton = ref(null);
const unread = ref(props.unreadCount);
watch(() => props.unreadCount, (count) => { unread.value = count; });
let pollTimer;

function toggleMenu() {
    menuOpen.value = !menuOpen.value;
    menuButton.value?.focus();
}

function closeMenu() {
    if (menuOpen.value) {
        menuOpen.value = false;
        menuButton.value?.focus();
    }
}

onMounted(() => {
    if (!props.user) return;
    pollTimer = setInterval(async () => {
        try {
            unread.value = (await apiFetch('/api/notifications/unread-count')).count;
        } catch {
            // Keep the last successful count while offline.
        }
    }, 30000);
});
onBeforeUnmount(() => clearInterval(pollTimer));
</script>
