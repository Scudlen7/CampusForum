import { createPageApp } from '../dhx/mount';
import AdminGridPage from '../components/AdminGridPage.vue';
import { apiFetch } from '../dhx/api';
import { promptInput, showSuccess } from '../dhx/message';

createPageApp(AdminGridPage, {
    ...(window.__PAGE_PROPS__ || {}),
    apiUrl: '/admin/api/certifications',
    activeAdminMenu: 'certifications',
    gridHeader: '认证审核',
    paginated: true,
    queue: true,
    searchLabel: '用户名',
    columns: [
        { id: 'username', header: [{ text: '用户' }], width: 120 },
        { id: 'student_no', header: [{ text: '学号' }], width: 120 },
        { id: 'status', header: [{ text: '状态' }], width: 90, template: (value) => ['待审核', '已通过', '已拒绝'][value] },
        { id: 'created_at', header: [{ text: '提交时间' }], width: 160 },
        { id: 'reviewed_by', header: [{ text: '审核人' }], width: 110 },
        { id: 'reviewed_at', header: [{ text: '审核时间' }], width: 160 },
    ],
    actions: [
        {
            id: 'image',
            label: '查看认证材料',
            handler: (row) => window.open('/admin/api/certifications/' + row.id + '/image', '_blank', 'noopener'),
        },
        {
            id: 'approve',
            label: '通过',
            pendingOnly: true,
            handler: async (row, reload) => {
                if (!window.confirm(`确认通过 ${row.username} 的学号认证（申请 #${row.id}）？`)) return;
                await apiFetch(`/admin/api/certifications/${row.id}/approve`, {
                    method: 'POST',
                    body: JSON.stringify({ revision: row.revision }),
                });
                showSuccess('认证已通过');
                await reload();
            },
        },
        {
            id: 'reject',
            label: '拒绝',
            pendingOnly: true,
            handler: async (row, reload) => {
                const reason = await promptInput({
                    title: '拒绝认证申请 #' + row.id,
                    label: '拒绝原因',
                });
                if (!reason) {
                    return;
                }
                await apiFetch(`/admin/api/certifications/${row.id}/reject`, {
                    method: 'POST',
                    body: JSON.stringify({ reject_reason: reason, revision: row.revision }),
                });
                showSuccess('认证已拒绝');
                reload();
            },
        },
    ],
});
