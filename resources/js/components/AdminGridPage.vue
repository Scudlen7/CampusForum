<template>
    <AppShell
        :page-title="pageTitle"
        active-menu="admin"
        :user="user"
        :is-admin="true"
        :unread-count="unreadCount"
        @ready="initContent"
    />
</template>

<script setup>
import { onBeforeUnmount } from 'vue';
import AppShell from './AppShell.vue';
import { attachGrid, attachHtml, attachLayout, attachToolbar, mountAdminLayout } from '../dhx/cell';
import { loadGridData } from '../dhx/api';
import { showError } from '../dhx/message';

const props = defineProps({
    pageTitle: { type: String, default: '后台管理' },
    user: { type: Object, default: null },
    unreadCount: { type: Number, default: 0 },
    apiUrl: { type: String, required: true },
    columns: { type: Array, required: true },
    actions: { type: Array, default: () => [] },
    headerActions: { type: Array, default: () => [] },
    activeAdminMenu: { type: String, default: 'dashboard' },
    gridHeader: { type: String, default: '' },
    paginated: { type: Boolean, default: false },
    queue: { type: Boolean, default: false },
    searchLabel: { type: String, default: '' },
});

let layout = null;
let toolbar = null;
let grid = null;
let selectedRow = null;
const filters = new URLSearchParams(window.location.search);
let page = Math.max(1, parseInt(filters.get('page'), 10) || 1);
let lastPage = 1;
let loading = false;
let acting = false;

function showRowActions() {
    for (const action of props.actions) {
        const available = !action.pendingOnly || selectedRow?.status === 0;
        toolbar[available ? 'show' : 'hide'](action.id);
        if (available && typeof action.label === 'function') {
            toolbar.data.update(action.id, { value: action.label(selectedRow) });
        }
    }
}

function initContent(contentCell) {
    const mainCell = mountAdminLayout(contentCell, props.activeAdminMenu);

    layout = attachLayout(mainCell, {
        type: 'line',
        rows: [
            ...(props.searchLabel ? [{ id: 'filters', height: 'content' }] : []),
            { id: 'toolbar', height: 'content' },
            { id: 'grid', gravity: 1, header: props.gridHeader || props.pageTitle },
        ],
    });

    if (props.searchLabel) {
        attachHtml(layout.getCell('filters'), `
            <form id="admin-filters" class="forum-ui admin-list-filters" method="get">
                ${props.queue ? '<label>状态 <select name="status"><option value="">全部</option><option value="pending">待处理</option><option value="processed">已处理</option></select></label>' : ''}
                <label>${props.searchLabel} <input type="search" name="q" maxlength="128"></label>
                <label>起始日期 <input type="date" name="from"></label>
                <label>结束日期 <input type="date" name="to"></label>
                <button type="submit">筛选</button>
                <a href="${window.location.pathname}">清空</a>
            </form>
        `);
        requestAnimationFrame(() => requestAnimationFrame(() => {
            const form = document.getElementById('admin-filters');
            for (const input of form?.elements || []) {
                input.value = filters.get(input.name) || '';
            }
        }));
    }

    const toolbarItems = [
        ...props.headerActions.map((action) => ({
            id: action.id,
            type: 'button',
            value: action.label,
        })),
        ...props.actions.map((action) => ({
            id: action.id,
            type: 'button',
            value: typeof action.label === 'function' ? action.label(null) : action.label,
        })),
    ];

    if (props.paginated) {
        toolbarItems.push(
            { id: 'spacer', type: 'spacer' },
            { id: 'previousPage', type: 'button', value: '上一页' },
            { id: 'nextPage', type: 'button', value: '下一页' },
            { id: 'pageNumber', type: 'title', value: '第 1 页' },
        );
    }

    if (toolbarItems.length) {
        toolbar = attachToolbar(layout.getCell('toolbar'), {
            css: 'dhx_widget--bordered',
            data: toolbarItems,
        });

        toolbar.events.on('click', async (id) => {
            if (loading || acting) {
                return;
            }
            if (id === 'previousPage' || id === 'nextPage') {
                const next = page + (id === 'nextPage' ? 1 : -1);
                if (next >= 1 && next <= lastPage) {
                    await reload(next);
                }
                return;
            }
            const headerAction = props.headerActions.find((action) => action.id === id);
            if (headerAction) {
                headerAction.handler(reload);
                return;
            }

            if (!selectedRow) {
                showError('请先选择一行');
                return;
            }

            const action = props.actions.find((item) => item.id === id);
            if (action?.pendingOnly && selectedRow.status !== 0) {
                return;
            }
            acting = true;
            try {
                await action?.handler(selectedRow, reload);
            } catch (error) {
                showError(error.message);
            } finally {
                acting = false;
            }
        });
    }

    grid = attachGrid(layout.getCell('grid'), {
        css: 'dhx_widget--bordered',
        selection: 'row',
        headerRowHeight: 40,
        rowHeight: 42,
        autoWidth: true,
        columns: props.columns,
    });

    grid.events.on('cellClick', (row) => {
        selectedRow = row;
        showRowActions();
    });

    reload();
}

async function reload(targetPage = page) {
    loading = true;
    selectedRow = null;
    showRowActions();
    try {
        const query = new URLSearchParams();
        for (const key of ['status', 'q', 'from', 'to']) {
            if (filters.get(key)) query.set(key, filters.get(key));
        }
        if (props.paginated) query.set('page', targetPage);
        const url = props.apiUrl + (query.size ? '?' + query : '');
        const result = await loadGridData(grid, url);
        if (props.paginated) {
            lastPage = result.last_page;
            if (targetPage > lastPage) {
                await reload(lastPage);
                return;
            }
            page = targetPage;
            toolbar.data.update('pageNumber', { value: '第 ' + page + ' / ' + lastPage + ' 页' });
            toolbar[page > 1 ? 'enable' : 'disable']('previousPage');
            toolbar[page < lastPage ? 'enable' : 'disable']('nextPage');
            query.delete('page');
            if (page > 1) query.set('page', page);
            window.history.replaceState(null, '', window.location.pathname + (query.size ? '?' + query : ''));
        }
    } catch (error) {
        grid.data.parse([]);
        showError(error.message);
    } finally {
        loading = false;
    }
}

onBeforeUnmount(() => {
    grid?.destructor();
    layout?.destructor();
});
</script>

<style>
.admin-list-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem;
}
</style>
