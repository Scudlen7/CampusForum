<template>
    <AppShell :page-title="pageTitle" :user="user" :is-admin="isAdmin" :unread-count="unreadCount">
        <div class="community-page">
            <section class="community-hero home-hero">
                <div>
                    <h1>华东师范大学校园论坛</h1>
                    <p>交流学习心得，分享校园见闻，给遇到的问题找个答案。</p>
                    <div class="inline-actions">
                        <a href="/forum" class="forum-primary">浏览讨论 <PhArrowRight :size="18" aria-hidden="true" /></a>
                        <a href="/forum/tech-help?solution=unsolved" class="forum-secondary">查看待解决问题</a>
                    </div>
                </div>
                <PhChatsCircle class="hero-illustration" aria-hidden="true" :size="160" weight="thin" />
            </section>
            <div class="home-layout">
                <div class="page-stack">
                    <TopicList heading="置顶帖子" :items="pinned" empty-text="暂无置顶帖子" />
                    <TopicList heading="热门帖子" :items="hot" empty-text="暂无热门帖子" />
                </div>
                <aside class="page-stack">
                    <section class="surface-panel home-aside">
                        <h2><PhMegaphone :size="20" aria-hidden="true" />校园公告</h2>
                        <p v-if="banners.error" role="alert">公告加载失败，请刷新重试。</p>
                        <p v-else-if="!banners.data" role="status">正在加载公告…</p>
                        <p v-else-if="!banners.data.length" class="muted">暂无公告</p>
                        <article v-for="banner in banners.data" :key="banner.id">
                            <h3>{{ banner.title }}</h3>
                            <p v-if="banner.content">{{ banner.content }}</p>
                            <a v-if="safeLink(banner.link)" :href="safeLink(banner.link)">查看公告</a>
                        </article>
                    </section>
                    <section class="surface-panel home-aside">
                        <h2><PhHash :size="20" aria-hidden="true" />热门话题</h2>
                        <p v-if="tags.error" role="alert">话题加载失败，请刷新重试。</p>
                        <p v-else-if="!tags.data" role="status">正在加载话题…</p>
                        <p v-else-if="!tags.data.length" class="muted">暂无热门话题</p>
                        <div class="inline-actions">
                            <a v-for="tag in tags.data" :key="tag.id" class="topic-chip" :href="'/forum?tag=' + encodeURIComponent(tag.name)">
                                #{{ tag.name }} <span class="muted">{{ tag.post_count }}</span>
                            </a>
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    </AppShell>
</template>

<script setup>
import { onMounted, reactive } from 'vue';
import { PhArrowRight, PhChatsCircle, PhHash, PhMegaphone } from '@phosphor-icons/vue';
import AppShell from './AppShell.vue';
import TopicList from './TopicList.vue';
import { apiFetch } from '../ui/api';

defineProps({
    pageTitle: String,
    user: Object,
    isAdmin: Boolean,
    unreadCount: Number,
});
const pinned = reactive({ data: null, error: false });
const hot = reactive({ data: null, error: false });
const banners = reactive({ data: null, error: false });
const tags = reactive({ data: null, error: false });

function safeLink(value) {
    if (!value) return '';
    try {
        const url = new URL(value, window.location.origin);
        return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
    } catch {
        return '';
    }
}

async function load(target, path) {
    try {
        target.data = (await apiFetch(path)).data;
    } catch {
        target.error = true;
    }
}

onMounted(() => {
    load(pinned, '/api/posts?pinned=1');
    load(hot, '/api/posts?hot=1');
    load(banners, '/api/meta/banners');
    load(tags, '/api/meta/tags?hot=1');
});
</script>
