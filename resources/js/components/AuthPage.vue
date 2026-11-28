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
                        <label>邮箱<ElInput v-model="account.email" name="email" type="email" autocomplete="email" maxlength="128" required /></label>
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
                    <button class="forum-primary" type="submit">{{ registration ? '注册' : '登录' }}</button>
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
import { reactive } from 'vue';
import { ElInput } from 'element-plus/es/components/input/index.mjs';
import 'element-plus/es/components/input/style/css';
import AppShell from './AppShell.vue';
import { csrfToken } from '../ui/api';

const props = defineProps({
    registration: Boolean,
    errors: { type: Object, default: () => ({}) },
    old: { type: Object, default: () => ({}) },
});
const account = reactive({
    login: props.old.login || '',
    username: props.old.username || '',
    email: props.old.email || '',
    nickname: props.old.nickname || '',
    password: '',
    password_confirmation: '',
});
const messages = Object.values(props.errors).flat();
</script>
