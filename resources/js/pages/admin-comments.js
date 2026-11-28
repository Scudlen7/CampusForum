import { createPageApp } from '../ui/mount';
import AdminGridPage from '../components/AdminGridPage.vue';
import { apiFetch } from '../ui/api';
import { showSuccess } from '../ui/message';
import { confirmAction, promptInput } from '../ui/adminDialogs';

createPageApp(AdminGridPage, {
    ...(window.__PAGE_PROPS__ || {}),
    apiUrl: '/admin/api/comments',
    activeAdminMenu: 'comments',
    gridHeader: '评论管理',
    paginated: true,
    searchLabel: '评论内容或帖子标题',
    columns: [
        { key: 'content', label: '内容', minWidth: 170 },
        { key: 'author', label: '作者', width: 120 },
        { key: 'post_title', label: '帖子', width: 145 },
        { key: 'status_label', label: '状态', width: 90 },
        { key: 'created_at', label: '时间', width: 144 },
        { key: 'moderated_by', label: '处置人', detail: true },
        { key: 'moderated_at', label: '处置时间', detail: true },
        { key: 'moderation_reason', label: '处置理由', detail: true },
    ],
    actions: [
        {
            id: 'toggle_hidden',
            label: (row) => row && row.status !== 1 ? '恢复评论' : '隐藏评论',
            handler: async (row, reload) => {
                const hidden = row.status === 1;
                const action = hidden ? '隐藏' : '恢复';
                if (!await confirmAction(`确定${action}评论「${row.content}」？`)) return;
                const reason = await promptInput({ title: action + '评论 #' + row.id, label: '处置理由（最多 255 字）' });
                if (!reason) return;
                await apiFetch(`/admin/api/comments/${row.id}/toggle-hidden`, {
                    method: 'POST', body: JSON.stringify({ hidden, reason }),
                });
                showSuccess('评论状态已更新');
                await reload();
            },
        },
        {
            id: 'delete',
            label: '删除评论',
            handler: async (row, reload) => {
                const confirmed = await confirmAction(`确定要永久删除评论「${row.content}」吗？`);

                if (!confirmed) {
                    return;
                }

                await apiFetch(`/admin/api/comments/${row.id}`, { method: 'DELETE' });
                showSuccess('评论及关联数据已永久删除');
                reload();
            },
        },
    ],
});
