import { createPageApp } from '../dhx/mount';
import AdminGridPage from '../components/AdminGridPage.vue';
import { apiFetch } from '../dhx/api';
import { promptInput, showSuccess } from '../dhx/message';

createPageApp(AdminGridPage, {
    ...(window.__PAGE_PROPS__ || {}),
    apiUrl: '/admin/api/posts',
    activeAdminMenu: 'posts',
    gridHeader: '帖子管理',
    paginated: true,
    searchLabel: '帖子标题',
    columns: [
        { id: 'title', header: [{ text: '标题' }], gravity: 2 },
        { id: 'author', header: [{ text: '作者' }], width: 120 },
        { id: 'is_hidden', header: [{ text: '隐藏' }], width: 70 },
        { id: 'is_pinned', header: [{ text: '置顶' }], width: 70 },
        { id: 'created_at', header: [{ text: '时间' }], width: 160 },
        { id: 'moderated_by', header: [{ text: '处置人' }], width: 100 },
        { id: 'moderated_at', header: [{ text: '处置时间' }], width: 160 },
        { id: 'moderation_reason', header: [{ text: '处置理由' }], minWidth: 120 },
    ],
    actions: [
        {
            id: 'toggle_hidden',
            label: (row) => row?.is_hidden ? '恢复帖子' : '隐藏帖子',
            handler: async (row, reload) => {
                const action = row.is_hidden ? '恢复' : '隐藏';
                if (!window.confirm(`确定${action}帖子「${row.title}」？`)) return;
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
                const confirmed = window.confirm(`确定要永久删除帖子「${row.title}」吗？`);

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
