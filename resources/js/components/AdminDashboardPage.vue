<template>
    <AdminShell :page-title="pageTitle || '仪表盘'" :user="user" :unread-count="unreadCount" active="dashboard">
        <div class="dashboard-queues">
            <a class="surface-panel queue-card" href="/admin/reports?status=pending">
                <PhFlag :size="24" aria-hidden="true" />
                <div><span>待处理举报</span><strong>{{ stats.pending_reports ?? 0 }}</strong></div>
                <PhArrowRight :size="20" aria-hidden="true" />
            </a>
            <a class="surface-panel queue-card" href="/admin/certifications?status=pending">
                <PhSealCheck :size="24" aria-hidden="true" />
                <div><span>待审核认证</span><strong>{{ stats.pending_certs ?? 0 }}</strong></div>
                <PhArrowRight :size="20" aria-hidden="true" />
            </a>
        </div>
        <section class="surface-panel dashboard-overview">
            <h2>社区概况</h2>
            <dl>
                <div v-for="[label, value] in overview" :key="label">
                    <dt>{{ label }}</dt>
                    <dd><meter :value="value ?? 0" :max="chartMax" aria-hidden="true"></meter>{{ value ?? 0 }}</dd>
                </div>
            </dl>
        </section>
    </AdminShell>
</template>

<script setup>
import { PhArrowRight, PhFlag, PhSealCheck } from '@phosphor-icons/vue';
import AdminShell from './AdminShell.vue';

const props = defineProps({
    pageTitle: String,
    user: Object,
    unreadCount: Number,
    stats: { type: Object, default: () => ({}) },
});
const overview = [
    ['注册用户', props.stats.users],
    ['近 7 天新增用户', props.stats.new_users],
    ['近 7 天活跃用户', props.stats.active_users],
    ['帖子', props.stats.posts],
    ['评论', props.stats.comments],
];
const chartMax = Math.max(1, ...overview.map(([, count]) => count ?? 0));
</script>
