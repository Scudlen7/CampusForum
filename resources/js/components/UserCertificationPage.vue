<template>
    <AppShell :page-title="pageTitle" active-menu="profile" :user="user" :is-admin="isAdmin"
        :unread-count="unreadCount">
        <div class="community-page account-page page-stack">
            <AccountNav active="certification" :username="user.username" />
            <section class="surface-panel forum-ui certification-panel">
                <h1>学号认证</h1>
                <div class="certification-status" :class="{ approved: certification?.status === 1, rejected: certification?.status === 2 }" role="status">
                    <strong>当前状态：{{ statusText }}</strong>
                    <p v-if="certification?.status === 2 && certification.reject_reason">审核理由：{{ certification.reject_reason }}</p>
                </div>
                <form class="certification-form" @submit.prevent="submit">
                    <label>学号
                        <input name="student_no" required maxlength="20" :readonly="!canSubmit"
                            :value="certification?.student_no || ''">
                    </label>
                    <template v-if="canSubmit">
                        <p id="certification-material">请上传清晰的学生证照片，仅授权审核人员可查看，用于核验学号和学生身份。支持 JPG、PNG、GIF、BMP 或 WebP，最多 5 MB。</p>
                        <label>学生证图片
                            <input name="image" type="file" accept="image/jpeg,image/png,image/gif,image/bmp,image/webp"
                                aria-describedby="certification-material" required>
                        </label>
                        <button type="submit" class="forum-primary" :disabled="saving">
                            {{ certification ? '重新提交认证申请' : '提交认证申请' }}
                        </button>
                    </template>
                    <p v-if="error" role="alert">{{ error }}</p>
                </form>
            </section>
        </div>
    </AppShell>
</template>

<script setup>
import { computed, ref } from 'vue';
import AppShell from './AppShell.vue';
import AccountNav from './AccountNav.vue';
import { apiFetch } from '../ui/api';

const props = defineProps({
    pageTitle: { type: String, default: '学号认证' },
    user: { type: Object, required: true },
    isAdmin: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
    certification: { type: Object, default: null },
});

const statusText = computed(() => ['待审核', '已通过', '已拒绝'][props.certification?.status] ?? '未提交认证');
const canSubmit = computed(() => !props.certification || props.certification.status === 2);
const saving = ref(false);
const error = ref('');

async function submit(event) {
    if (saving.value || !canSubmit.value) {
        return;
    }
    const body = new FormData(event.currentTarget);
    saving.value = true;
    error.value = '';
    try {
        await apiFetch('/user/certification', { method: 'POST', body });
        window.location.reload();
    } catch (failure) {
        error.value = failure.message;
        saving.value = false;
    }
}
</script>

<style scoped>
.certification-panel {
    padding: clamp(16px, 4vw, 24px);
}
.certification-panel h1 { margin-bottom: 16px; }
.certification-status {
    padding: 1rem;
    border: 1px solid var(--line);
    background: var(--accent-subtle);
    border-radius: var(--radius);
    overflow-wrap: anywhere;
}
.certification-status.approved { color: var(--success); background: var(--success-subtle); }
.certification-status.rejected { color: var(--danger); background: var(--danger-subtle); }
.certification-form {
    display: grid;
    justify-items: start;
    gap: 1rem;
    margin-top: 1rem;
}
.certification-form label {
    display: grid;
    gap: 0.35rem;
    max-width: 100%;
}
.certification-form p,
.certification-status p {
    margin: 0;
}
</style>
