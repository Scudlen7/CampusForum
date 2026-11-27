import { createPageApp } from '../dhx/mount';
import AdminGridPage from '../components/AdminGridPage.vue';
import { apiFetch } from '../dhx/api';
import { promptInput, showSuccess } from '../dhx/message';

createPageApp(AdminGridPage, {
    ...(window.__PAGE_PROPS__ || {}),
    apiUrl: '/admin/api/comments',
    activeAdminMenu: 'comments',
    gridHeader: '评论管理',
    paginated: true,
    searchLabel: '评论内容或帖子标题',
    columns: [
        { id: 'content', header: [{ text: '内容' }], gravity: 2 },
        { id: 'author', header: [{ text: '作者' }], width: 120 },
        { id: 'post_title', header: [{ text: '帖子' }], width: 180 },
        { id: 'status_label', header: [{ text: '状态' }], width: 90 },
        { id: 'created_at', header: [{ text: '时间' }], width: 160 },
        { id: 'moderated_by', header: [{ text: '处置人' }], width: 100 },
        { id: 'moderated_at', header: [{ text: '处置时间' }], width: 160 },
        { id: 'moderation_reason', header: [{ text: '处置理由' }], minWidth: 120 },
    ],
    actions: [
        {
            id: 'toggle_hidden',
            label: (row) => row && row.status !== 1 ? '恢复评论' : '隐藏评论',
            handler: async (row, reload) => {
                const hidden = row.status === 1;
                const action = hidden ? '隐藏' : '恢复';
                if (!window.confirm(`确定${action}评论「${row.content}」？`)) return;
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
                const confirmed = window.confirm(`确定要永久删除评论「${row.content}」吗？`);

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
