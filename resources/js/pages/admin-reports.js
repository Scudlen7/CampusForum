import { createPageApp } from '../ui/mount';
import AdminGridPage from '../components/AdminGridPage.vue';
import { apiFetch } from '../ui/api';
import { showSuccess } from '../ui/message';
import { confirmAction, promptInput, showDetails } from '../ui/adminDialogs';

async function showReport(row) {
    const report = await apiFetch('/admin/api/reports/' + row.id);
    await showDetails('举报详情', [
        '举报对象：' + report.target_type + ' #' + report.target_id,
        '帖子标题：' + (report.title ?? '无'),
        '举报原因：' + report.reason,
        '补充说明：' + (report.description ?? '无'),
        '处理理由：' + (report.resolution_note ?? '无'),
        '',
        report.content ?? '被举报内容已不存在',
    ].join('\n'));
}

async function resolveReport(row, reload, status, hide, title) {
    const report = await apiFetch('/admin/api/reports/' + row.id);
    if (!await confirmAction(`${title}？举报 #${row.id}，对象为${report.target_type} #${report.target_id}「${report.title ?? '已移除'}」。`)) return;
    const reason = await promptInput({ title: title + ' · 举报 #' + row.id, label: '处理理由（最多 255 字）' });
    if (!reason) {
        return;
    }
    await apiFetch('/admin/api/reports/' + row.id + '/handle', {
        method: 'POST',
        body: JSON.stringify({ status, hide, reason }),
    });
    showSuccess('举报处理结果已保存');
    await reload();
}

createPageApp(AdminGridPage, {
    ...(window.__PAGE_PROPS__ || {}),
    apiUrl: '/admin/api/reports',
    activeAdminMenu: 'reports',
    gridHeader: '举报处理',
    paginated: true,
    queue: true,
    searchLabel: '举报人或帖子标题',
    columns: [
        { key: 'reporter', label: '举报人', width: 120 },
        { key: 'reason', label: '原因', width: 120 },
        { key: 'status', label: '状态', width: 90, format: (value) => ['待处理', '已处理', '已驳回'][value] },
        { key: 'created_at', label: '时间', width: 160 },
        { key: 'handled_by', label: '处理人', detail: true },
        { key: 'handled_at', label: '处理时间', detail: true },
    ],
    actions: [
        { id: 'details', label: '查看详情', handler: showReport },
        {
            id: 'hide',
            label: '隐藏内容',
            pendingOnly: true,
            handler: (row, reload) => resolveReport(row, reload, 1, true, '隐藏被举报内容'),
        },
        {
            id: 'handle',
            label: '结束处理',
            pendingOnly: true,
            handler: (row, reload) => resolveReport(row, reload, 1, false, '结束处理'),
        },
        {
            id: 'ignore',
            label: '驳回',
            pendingOnly: true,
            handler: (row, reload) => resolveReport(row, reload, 2, false, '驳回举报'),
        },
    ],
});
