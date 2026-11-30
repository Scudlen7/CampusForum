<template>
    <AppShell :page-title="registration ? '注册' : '登录'" active-menu="auth">
        <div class="auth-screen">
            <section class="surface-panel auth-native">
                <h1>{{ registration ? '创建账号' : '登录论坛' }}</h1>
                <div v-if="messages.length" class="form-errors" role="alert">
                    <p v-for="message in messages" :key="message">{{ message }}</p>
                </div>
                <form class="form-stack" :action="registration ? '/register' : '/login'" method="post">
                    <input type="hidden" name="_token" :value="csrfToken()">
                    <template v-if="registration">
                        <label>用户名<ElInput v-model="account.username" name="username" autocomplete="username" minlength="3" maxlength="32" required /></label>
                        <div class="email-code-row">
                            <label>邮箱<ElInput v-model="account.email" name="email" type="email" autocomplete="email" maxlength="128" required /></label>
                            <button class="forum-secondary" type="button" :disabled="sending || secondsLeft > 0 || !account.email.trim()" @click="sendCode">
                                {{ sending ? '发送中…' : secondsLeft ? secondsLeft + ' 秒后重发' : '发送验证码' }}
                            </button>
                        </div>
                        <p v-if="codeError" class="form-errors" role="alert">{{ codeError }}</p>
                        <p v-else-if="codeMessage" class="muted" role="status">{{ codeMessage }}</p>
                        <label>邮箱验证码<ElInput v-model="account.verification_code" name="verification_code" inputmode="numeric"
                            autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="输入 6 位验证码" required /></label>
                    </template>
                    <label v-else>用户名或邮箱<ElInput v-model="account.login" name="login" autocomplete="username" required /></label>
                    <label>密码<ElInput v-model="account.password" name="password" type="password"
                        :autocomplete="registration ? 'new-password' : 'current-password'" :minlength="registration ? 8 : undefined" required /></label>
                    <template v-if="registration">
                        <label>确认密码<ElInput v-model="account.password_confirmation" name="password_confirmation"
                            type="password" autocomplete="new-password" minlength="8" required /></label>
                        <label>昵称（可选）<ElInput v-model="account.nickname" name="nickname" maxlength="32" /></label>
                    </template>
                    <div v-else class="auth-options">
                        <label class="checkbox-label"><input type="checkbox" name="remember" :checked="!!old.remember"> 记住我</label>
                        <a href="/forgot-password">忘记密码？</a>
                    </div>
                    <button class="forum-primary" type="submit" :disabled="sending">{{ registration ? '注册' : '登录' }}</button>
                </form>
                <p class="auth-footer">
                    {{ registration ? '已有账号？' : '还没有账号？' }}
                    <a :href="registration ? '/login' : '/register'">{{ registration ? '去登录' : '创建账号' }}</a>
                </p>
            </section>
        </div>
    </AppShell>
</template>

<script setup>
import { onBeforeUnmount, reactive, ref } from 'vue';
import { ElInput } from 'element-plus/es/components/input/index.mjs';
import 'element-plus/es/components/input/style/css';
import AppShell from './AppShell.vue';
import { apiFetch, csrfToken } from '../ui/api';

const props = defineProps({
    registration: Boolean,
    errors: { type: Object, default: () => ({}) },
    old: { type: Object, default: () => ({}) },
});
const account = reactive({
    login: props.old.login || '',
    username: props.old.username || '',
    email: props.old.email || '',
    verification_code: '',
    nickname: props.old.nickname || '',
    password: '',
    password_confirmation: '',
});
const messages = Object.values(props.errors).flat();
const sending = ref(false);
const codeMessage = ref('');
const codeError = ref('');
const secondsLeft = ref(0);
let countdown;

async function sendCode() {
    const email = account.email.trim();
    if (!email || sending.value || secondsLeft.value) return;

    sending.value = true;
    codeMessage.value = '';
    codeError.value = '';
    try {
        const result = await apiFetch('/register/email-code', { method: 'POST', body: JSON.stringify({ email }) });
        account.verification_code = '';
        codeMessage.value = result.message;
        secondsLeft.value = 60;
        const resendAt = Date.now() + 60000;
        countdown = setInterval(() => {
            secondsLeft.value = Math.max(0, Math.ceil((resendAt - Date.now()) / 1000));
            if (secondsLeft.value === 0) clearInterval(countdown);
        }, 1000);
    } catch (error) {
        codeError.value = error.message;
    } finally {
        sending.value = false;
    }
}

onBeforeUnmount(() => clearInterval(countdown));
</script>

<style scoped>
.email-code-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 8px;
    align-items: end;
}

.email-code-row button {
    min-height: 42px;
}
</style>
