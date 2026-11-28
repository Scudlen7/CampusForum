<template>
    <section class="surface-panel topic-summary">
        <h2>{{ heading }}</h2>
        <p v-if="items.error" role="alert">帖子加载失败，请刷新重试。</p>
        <p v-else-if="!items.data" role="status">正在加载帖子…</p>
        <p v-else-if="!items.data.length" class="muted">{{ emptyText }}</p>
        <ul v-else>
            <li v-for="post in items.data" :key="post.id">
                <div>
                    <a class="topic-title-link" :href="'/posts/' + post.id">{{ post.title }}</a>
                    <div class="summary-meta"><span>{{ post.category }}</span><span>{{ post.author }}</span></div>
                </div>
                <span class="reply-count"><PhChatCircle :size="16" aria-hidden="true" /> {{ post.comment_count }} 回复</span>
            </li>
        </ul>
    </section>
</template>

<script setup>
import { PhChatCircle } from '@phosphor-icons/vue';

defineProps({
    heading: { type: String, required: true },
    items: { type: Object, required: true },
    emptyText: { type: String, default: '暂无帖子' },
});
</script>
