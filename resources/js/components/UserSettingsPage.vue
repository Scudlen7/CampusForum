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
            <section class="surface-panel settings-panel" aria-labelledby="change-password-title">
                <h2 id="change-password-title">修改密码</h2>
                <form class="form-stack" @submit.prevent="updatePassword">
                    <label>当前密码<ElInput v-model="password.current_password" name="current_password"
                        type="password" autocomplete="current-password" required /></label>
                    <label>新密码<ElInput v-model="password.password" name="password"
                        type="password" autocomplete="new-password" minlength="8" required /></label>
                    <label>确认新密码<ElInput v-model="password.password_confirmation" name="password_confirmation"
                        type="password" autocomplete="new-password" minlength="8" required /></label>
                    <p v-if="passwordError" class="form-errors" role="alert">{{ passwordError }}</p>
                    <p v-if="passwordMessage" class="status-chip success" role="status">{{ passwordMessage }}</p>
                    <button class="forum-primary" type="submit" :disabled="savingPassword">{{ savingPassword ? '保存中…' : '更新密码' }}</button>
                </form>
            </section>
        </div>
    </AppShell>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { ElInput } from 'element-plus/es/components/input/index.mjs';
import 'element-plus/es/components/input/style/css';
import AppShell from './AppShell.vue';
import AccountNav from './AccountNav.vue';
import { apiFetch, csrfToken } from '../ui/api';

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
const password = reactive({ current_password: '', password: '', password_confirmation: '' });
const savingPassword = ref(false);
const passwordError = ref('');
const passwordMessage = ref('');

async function updatePassword() {
    if (savingPassword.value) return;

    savingPassword.value = true;
    passwordError.value = '';
    passwordMessage.value = '';
    try {
        const result = await apiFetch('/user/settings/password', { method: 'POST', body: JSON.stringify(password) });
        Object.assign(password, { current_password: '', password: '', password_confirmation: '' });
        passwordMessage.value = result.message;
    } catch (error) {
        passwordError.value = error.message;
    } finally {
        savingPassword.value = false;
    }
}
</script>

<style scoped>
#change-password-title {
    margin-bottom: 16px;
}
</style>
