import { createPageApp } from '../ui/mount';
import AdminGridPage from '../components/AdminGridPage.vue';
import { apiFetch } from '../ui/api';
import { showSuccess } from '../ui/message';
import { confirmAction, promptInput } from '../ui/adminDialogs';

createPageApp(AdminGridPage, {
    ...(window.__PAGE_PROPS__ || {}),
    apiUrl: '/admin/api/posts',
    activeAdminMenu: 'posts',
    gridHeader: '帖子管理',
    paginated: true,
    searchLabel: '帖子标题',
    columns: [
        { key: 'title', label: '标题', minWidth: 180 },
        { key: 'author', label: '作者', width: 120 },
        { key: 'is_hidden', label: '隐藏', width: 70 },
        { key: 'is_pinned', label: '置顶', width: 70 },
        { key: 'created_at', label: '时间', width: 160 },
        { key: 'moderated_by', label: '处置人', detail: true },
        { key: 'moderated_at', label: '处置时间', detail: true },
        { key: 'moderation_reason', label: '处置理由', detail: true },
    ],
    actions: [
        {
            id: 'toggle_hidden',
            label: (row) => row?.is_hidden ? '恢复帖子' : '隐藏帖子',
            handler: async (row, reload) => {
                const action = row.is_hidden ? '恢复' : '隐藏';
                if (!await confirmAction(`确定${action}帖子「${row.title}」？`)) return;
                const reason = await promptInput({ title: action + '帖子 #' + row.id, label: '处置理由（最多 255 字）' });
                if (!reason) return;
                await apiFetch(`/admin/api/posts/${row.id}/toggle-hidden`, {
                    method: 'POST', body: JSON.stringify({ hidden: !row.is_hidden, reason }),
                });
                showSuccess('帖子隐藏状态已更新');
                await reload();
            },
        },
        {
            id: 'toggle_pinned',
            label: '设为置顶',
            handler: (row, reload) => apiFetch(`/admin/api/posts/${row.id}/toggle-pinned`, { method: 'POST', body: '{}' }).then(() => {
                showSuccess('帖子置顶状态已更新');
                reload();
            }),
        },
        {
            id: 'delete',
            label: '删除帖子',
            handler: async (row, reload) => {
                const confirmed = await confirmAction(`确定要永久删除帖子「${row.title}」吗？`);

                if (!confirmed) {
                    return;
                }

                await apiFetch(`/admin/api/posts/${row.id}`, { method: 'DELETE' });
                showSuccess('帖子及关联数据已永久删除');
                reload();
            },
        },
    ],
});
