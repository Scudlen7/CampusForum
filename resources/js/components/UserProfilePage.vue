<template>
    <AppShell :page-title="pageTitle" active-menu="profile" :user="user" :is-admin="isAdmin" :unread-count="unreadCount">
        <div class="community-page account-page page-stack">
            <AccountNav v-if="profile.is_self && user" active="profile" :username="profile.username" />
            <section class="surface-panel profile-panel">
                <div class="profile-heading">
                    <span class="member-avatar" aria-hidden="true">{{ initial }}</span>
                    <div>
                        <h1>{{ displayName }}</h1>
                        <span class="muted">@{{ profile.username }}</span>
                        <span v-if="profile.is_certified" class="status-chip success">已认证学生</span>
                    </div>
                </div>
                <p class="profile-bio">{{ profile.bio || '暂无简介' }}</p>
                <p v-if="affiliation" class="muted">{{ affiliation }}</p>
            </section>
            <TopicList heading="发布的帖子" :items="posts" />
        </div>
    </AppShell>
</template>

<script setup>
import { onMounted, reactive } from 'vue';
import AppShell from './AppShell.vue';
import AccountNav from './AccountNav.vue';
import TopicList from './TopicList.vue';
import { apiFetch } from '../ui/api';

const props = defineProps({
    pageTitle: String,
    user: Object,
    isAdmin: Boolean,
    unreadCount: Number,
    profile: { type: Object, required: true },
});
const displayName = props.profile.nickname || props.profile.username;
const initial = Array.from(displayName.trim())[0] || '同';
const affiliation = [props.profile.college, props.profile.major, props.profile.grade].filter(Boolean).join(' · ');
const posts = reactive({ data: null, error: false });

onMounted(async () => {
    try {
        posts.data = (await apiFetch('/api/posts?user_id=' + props.profile.id)).data;
    } catch {
        posts.error = true;
    }
});
</script>
