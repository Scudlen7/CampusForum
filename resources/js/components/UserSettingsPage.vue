<template>
    <AppShell :page-title="pageTitle" active-menu="profile" :user="user" :is-admin="isAdmin" :unread-count="unreadCount">
        <div class="community-page account-page page-stack">
            <AccountNav active="settings" :username="profile.username" />
            <section class="surface-panel settings-panel">
                <h1>个人设置</h1>
                <form class="form-stack" action="/user/settings" method="post">
                    <input type="hidden" name="_token" :value="csrfToken()">
                    <div class="form-pair">
                        <label>用户名<ElInput :model-value="profile.username" readonly /></label>
                        <label>邮箱<ElInput :model-value="profile.email" readonly /></label>
                    </div>
                    <label>昵称<ElInput v-model="details.nickname" name="nickname" maxlength="32" /></label>
                    <label>个人简介<ElInput v-model="details.bio" name="bio" type="textarea" :rows="4" maxlength="1000" /></label>
                    <div class="form-pair">
                        <label>学院<ElInput v-model="details.college" name="college" maxlength="64" /></label>
                        <label>专业<ElInput v-model="details.major" name="major" maxlength="64" /></label>
                    </div>
                    <label>年级<ElInput v-model="details.grade" name="grade" type="number" min="2000" max="2100" /></label>
                    <button class="forum-primary" type="submit">保存资料</button>
                </form>
            </section>
        </div>
    </AppShell>
</template>

<script setup>
import { reactive } from 'vue';
import { ElInput } from 'element-plus/es/components/input/index.mjs';
import 'element-plus/es/components/input/style/css';
import AppShell from './AppShell.vue';
import AccountNav from './AccountNav.vue';
import { csrfToken } from '../ui/api';

const props = defineProps({
    pageTitle: String,
    user: Object,
    isAdmin: Boolean,
    unreadCount: Number,
    profile: { type: Object, required: true },
});
const details = reactive({
    nickname: props.profile.nickname || '',
    bio: props.profile.bio || '',
    college: props.profile.college || '',
    major: props.profile.major || '',
    grade: String(props.profile.grade || ''),
});
</script>
