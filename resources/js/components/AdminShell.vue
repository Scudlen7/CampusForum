<template>
    <AppShell :page-title="pageTitle" active-menu="admin" :user="user" :is-admin="true" :unread-count="unreadCount">
        <div class="community-page admin-layout">
            <nav class="surface-panel section-nav admin-nav" aria-label="管理后台">
                <h2>管理后台</h2>
                <a v-for="[id, label, icon] in links" :key="id" :href="id === 'dashboard' ? '/admin' : '/admin/' + id"
                    :aria-current="id === active ? 'page' : undefined">
                    <component :is="icon" :size="18" aria-hidden="true" />{{ label }}
                </a>
            </nav>
            <section class="admin-main page-stack">
                <header class="page-heading"><h1>{{ pageTitle }}</h1></header>
                <slot />
            </section>
        </div>
    </AppShell>
</template>

<script setup>
import { PhChartBar, PhFileText, PhFlag, PhMegaphone, PhSealCheck, PhSquaresFour, PhChatCircle, PhUsers } from '@phosphor-icons/vue';
import AppShell from './AppShell.vue';

defineProps({ pageTitle: String, user: Object, unreadCount: Number, active: String });
const links = [
    ['dashboard', '仪表盘', PhChartBar],
    ['users', '用户管理', PhUsers],
    ['certifications', '认证审核', PhSealCheck],
    ['posts', '帖子管理', PhFileText],
    ['comments', '评论管理', PhChatCircle],
    ['reports', '举报处理', PhFlag],
    ['categories', '分类管理', PhSquaresFour],
    ['banners', '校园公告', PhMegaphone],
];
</script>
