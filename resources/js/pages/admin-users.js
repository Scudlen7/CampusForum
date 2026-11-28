import { createPageApp } from '../ui/mount';
import AdminGridPage from '../components/AdminGridPage.vue';
import { apiFetch } from '../ui/api';
import { showSuccess } from '../ui/message';
import { confirmAction } from '../ui/adminDialogs';

createPageApp(AdminGridPage, {
    ...(window.__PAGE_PROPS__ || {}),
    apiUrl: '/admin/api/users',
    activeAdminMenu: 'users',
    gridHeader: '用户管理',
    paginated: true,
    searchLabel: '用户名',
    columns: [
        { key: 'username', label: '用户名', width: 120 },
        { key: 'email', label: '邮箱', minWidth: 144 },
        { key: 'is_banned', label: '封禁', width: 80 },
        { key: 'is_certified', label: '认证', width: 80 },
        { key: 'created_at', label: '注册时间', width: 160 },
    ],
    actions: [
        {
            id: 'ban',
            label: '封禁',
            handler: async (row, reload) => {
                if (!await confirmAction(`确定封禁用户「${row.username}」？`)) return;
                await apiFetch(`/admin/api/users/${row.id}/ban`, { method: 'POST', body: '{}' });
                showSuccess('用户已封禁');
                await reload();
            },
        },
        {
            id: 'unban',
            label: '解封',
            handler: async (row, reload) => {
                if (!await confirmAction(`确定解封用户「${row.username}」？`)) return;
                await apiFetch(`/admin/api/users/${row.id}/unban`, { method: 'POST', body: '{}' });
                showSuccess('用户已解封');
                await reload();
            },
        },
    ],
});
