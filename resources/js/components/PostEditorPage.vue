<template>
    <AppShell :page-title="pageTitle" active-menu="forum" :user="user" :is-admin="isAdmin" :unread-count="unreadCount">
        <section class="community-page surface-panel forum-ui editor-panel">
            <h1>{{ mode === 'edit' ? '编辑帖子' : '发帖' }}</h1>
            <div v-if="draft" class="editor-draft" role="status">
                找到此账号的本地草稿。
                <button type="button" class="forum-secondary" :disabled="!ready" @click="restoreDraft">恢复草稿</button>
                <button type="button" class="forum-quiet" @click="discardDraft">丢弃草稿</button>
            </div>
            <p v-if="storageError" role="status">浏览器无法保存草稿，刷新前请保留正文。</p>
            <form class="form-stack" @submit.prevent="submit">
                <label>标题 <input v-model="title" maxlength="128" required @input="remember"></label>
                <label>帖子分类
                    <select v-model="category" required @change="remember">
                        <option v-for="item in categories" :key="item.id" :value="item.id">{{ item.name }}</option>
                    </select>
                </label>
                <label>话题标签（逗号分隔） <input v-model="tags" placeholder="例如 Laravel, Vue" @input="remember"></label>
                <h2>正文（Markdown）</h2>
                <div ref="container" class="post-vditor-root"></div>
                <p v-if="error" class="editor-error" role="alert">{{ error }}</p>
                <button type="submit" class="forum-primary" :disabled="!ready || saving || !!draft">
                    {{ saving ? '正在保存…' : mode === 'edit' ? '保存修改' : '发布帖子' }}
                </button>
            </form>
        </section>
    </AppShell>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AppShell from './AppShell.vue';
import { apiFetch, csrfToken } from '../ui/api';
import { destroyVditor, mountVditor } from '../ui/vditor';

const props = defineProps({
    pageTitle: { type: String, default: '发帖' },
    user: { type: Object, required: true },
    isAdmin: { type: Boolean, default: false },
    unreadCount: { type: Number, default: 0 },
    mode: { type: String, default: 'create' },
    post: { type: Object, default: null },
    submissionKey: { type: String, default: null },
});
const title = ref(props.post?.title || '');
const category = ref(props.post?.category_id || '');
const tags = ref(props.post?.tags || '');
const categories = ref([]);
const container = ref(null);
const draft = ref(null);
const ready = ref(false);
const saving = ref(false);
const storageError = ref(false);
const error = ref('');
const key = 'campusforum:post:' + props.user.id + ':' + (props.post?.id ?? 'new');
let vditor;
let submission = props.submissionKey;

onMounted(async () => {
    try {
        const record = JSON.parse(localStorage.getItem(key) || 'null');
        if (record && typeof record.content === 'string') {
            draft.value = record;
        }
    } catch {
        storageError.value = true;
    }

    try {
        categories.value = (await apiFetch('/api/meta/categories')).data;
        if (!category.value) {
            category.value = categories.value[0]?.id || '';
        }
        vditor = await mountVditor(container.value, {
            value: props.post?.content || '',
            input: (content) => rememberDraft(content),
            upload: {
                url: '/api/upload/image',
                accept: 'image/jpeg,image/png,image/gif,image/bmp,image/webp',
                fieldName: 'file',
                multiple: false,
                max: 5 * 1024 * 1024,
                headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json' },
                error: (response) => {
                    let message;
                    try { message = JSON.parse(response).message; } catch { /* Vditor may provide plain text. */ }
                    error.value = message || '图片上传失败，请检查图片后重试。';
                },
            },
        });
        ready.value = true;
    } catch (failure) {
        error.value = failure.message || '编辑器加载失败，请刷新重试。';
    }
});

function remember() {
    // v-model and the native input event can run in either order.
    queueMicrotask(() => rememberDraft());
}

function rememberDraft(content = vditor?.getValue() || '') {
    if (!ready.value || draft.value || saving.value) return;
    try {
        localStorage.setItem(key, JSON.stringify({ title: title.value, category: category.value, tags: tags.value, content, submission }));
    } catch {
        storageError.value = true;
    }
}

function removeDraft() {
    try {
        localStorage.removeItem(key);
    } catch {
        storageError.value = true;
    }
}

function restoreDraft() {
    const saved = draft.value;
    title.value = saved.title;
    category.value = categories.value.some((item) => item.id === saved.category) ? saved.category : category.value;
    tags.value = saved.tags;
    submission = saved.submission || submission;
    vditor.setValue(saved.content);
    draft.value = null;
    rememberDraft();
}

function discardDraft() {
    removeDraft();
    draft.value = null;
}

async function submit() {
    if (!ready.value || saving.value || draft.value) return;
    const content = vditor.getValue().trim();
    if (!content) {
        error.value = '请输入帖子正文';
        return;
    }
    rememberDraft(content);
    saving.value = true;
    error.value = '';
    const payload = {
        title: title.value,
        category_id: category.value,
        tags: tags.value.split(',').map((tag) => tag.trim()).filter(Boolean),
        content,
    };
    if (props.mode === 'create') payload.submission_key = submission;

    try {
        const endpoint = props.mode === 'edit' ? '/api/posts/' + props.post.id : '/api/posts';
        const result = await apiFetch(endpoint, {
            method: props.mode === 'edit' ? 'PUT' : 'POST',
            body: JSON.stringify(payload),
        });
        removeDraft();
        window.location.assign('/posts/' + result.data.id);
    } catch (failure) {
        error.value = failure.message + '。内容已保留，可以重试。';
        saving.value = false;
        rememberDraft();
    }
}

onBeforeUnmount(() => destroyVditor(vditor));
</script>

<style scoped>
.editor-panel { max-width: 60rem; padding: clamp(16px, 4vw, 24px); }
.editor-panel h1 { margin-bottom: 16px; }
.editor-panel label { max-width: 36rem; }
.editor-panel h2 { font-size: 1.125rem; }
.editor-draft { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 12px; background: var(--accent-subtle); border-radius: var(--radius); margin-bottom: 16px; }
.editor-error { color: var(--danger); }
.post-vditor-root { min-width: 0; }
</style>
