<template>
    <AdminShell :page-title="gridHeader || pageTitle" :user="user" :unread-count="unreadCount" :active="activeAdminMenu">
        <section class="surface-panel admin-records" :aria-label="gridHeader || pageTitle">
            <form v-if="searchLabel" method="get" class="forum-ui admin-filters">
                <label v-if="queue">状态
                    <select name="status" :value="filters.get('status') || ''">
                        <option value="">全部</option><option value="pending">待处理</option><option value="processed">已处理</option>
                    </select>
                </label>
                <label>{{ searchLabel }}<input name="q" type="search" maxlength="128" :value="filters.get('q') || ''"></label>
                <label>起始日期<input name="from" type="date" :value="filters.get('from') || ''"></label>
                <label>结束日期<input name="to" type="date" :value="filters.get('to') || ''"></label>
                <button class="forum-primary" type="submit">筛选</button>
                <a class="forum-quiet" :href="path">清空</a>
            </form>
            <div v-if="headerActions.length" class="inline-actions admin-create">
                <button v-for="action in headerActions" :key="action.id" class="forum-primary" type="button"
                    :disabled="busy" @click="run(action)">{{ action.label }}</button>
            </div>
            <p v-if="error" class="form-errors" role="alert">{{ error }}</p>
            <p v-if="loading" class="empty-state" role="status">正在加载记录…</p>
            <template v-else-if="!error || records.length">
                <ElTable class="admin-table" :data="records" row-key="id" stripe empty-text="暂无记录">
                    <ElTableColumn v-if="detailColumns.length" type="expand" width="56" label="详情">
                        <template #default="{ row }">
                            <dl class="admin-row-details">
                                <div v-for="column in detailColumns" :key="column.key">
                                    <dt>{{ column.label }}</dt><dd>{{ cellValue(column, row) }}</dd>
                                </div>
                            </dl>
                        </template>
                    </ElTableColumn>
                    <ElTableColumn v-for="column in tableColumns" :key="column.key" :prop="column.key"
                        :label="column.label" :min-width="column.minWidth || column.width || 144">
                        <template #default="{ row }">
                            {{ cellValue(column, row) }}
                        </template>
                    </ElTableColumn>
                    <ElTableColumn v-if="actions.length" label="操作" :min-width="queue ? 240 : 178">
                        <template #default="{ row }">
                            <div class="admin-row-actions">
                                <button v-for="action in rowActions(row)"
                                    :key="action.id" type="button" class="forum-quiet" :disabled="busy" @click="run(action, row)">
                                    {{ typeof action.label === 'function' ? action.label(row) : action.label }}
                                </button>
                            </div>
                        </template>
                    </ElTableColumn>
                </ElTable>
                <ul class="admin-mobile-records" aria-label="记录列表">
                    <li v-if="!records.length" class="empty-state">暂无记录</li>
                    <li v-for="row in records" :key="row.id">
                        <dl class="admin-row-details">
                            <div v-for="column in columns" :key="column.key">
                                <dt>{{ column.label }}</dt><dd>{{ cellValue(column, row) }}</dd>
                            </div>
                        </dl>
                        <div class="admin-row-actions">
                            <button v-for="action in rowActions(row)" :key="action.id" type="button" class="forum-quiet"
                                :disabled="busy" @click="run(action, row)">
                                {{ typeof action.label === 'function' ? action.label(row) : action.label }}
                            </button>
                        </div>
                    </li>
                </ul>
            </template>
            <nav v-if="paginated && lastPage > 1" class="inline-actions admin-pagination" aria-label="记录分页">
                <a v-if="page > 1" class="forum-secondary" :href="pageLink(page - 1)">上一页</a>
                <span>第 {{ page }} / {{ lastPage }} 页</span>
                <a v-if="page < lastPage" class="forum-secondary" :href="pageLink(page + 1)">下一页</a>
            </nav>
        </section>
    </AdminShell>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { ElTable, ElTableColumn } from 'element-plus/es/components/table/index.mjs';
import 'element-plus/es/components/table/style/css';
import AdminShell from './AdminShell.vue';
import { apiFetch } from '../ui/api';

const props = defineProps({
    pageTitle: String,
    user: Object,
    unreadCount: Number,
    apiUrl: { type: String, required: true },
    columns: { type: Array, required: true },
    actions: { type: Array, default: () => [] },
    headerActions: { type: Array, default: () => [] },
    activeAdminMenu: String,
    gridHeader: String,
    paginated: Boolean,
    queue: Boolean,
    searchLabel: String,
});
const path = window.location.pathname;
const urlQuery = new URLSearchParams(window.location.search);
const filters = new URLSearchParams();
for (const key of ['status', 'q', 'from', 'to']) {
    if (urlQuery.get(key)) filters.set(key, urlQuery.get(key));
}
const page = ref(Math.max(1, Number.parseInt(urlQuery.get('page'), 10) || 1));
const lastPage = ref(1);
const records = ref([]);
const loading = ref(true);
const busy = ref(false);
const error = ref('');
const tableColumns = props.columns.filter((column) => !column.detail);
const detailColumns = props.columns.filter((column) => column.detail);

function rowActions(row) {
    return props.actions.filter((action) => !action.pendingOnly || row.status === 0);
}

function pageLink(target) {
    const params = new URLSearchParams(filters);
    if (target > 1) params.set('page', target);
    return path + (params.size ? '?' + params : '');
}

function cellValue(column, row) {
    const value = row[column.key];
    if (column.format) return column.format(value);
    if (typeof value === 'boolean') return value ? '是' : '否';
    return value ?? '—';
}

async function reload() {
    error.value = '';
    try {
        const params = new URLSearchParams(filters);
        if (props.paginated) params.set('page', page.value);
        const response = await apiFetch(props.apiUrl + (params.size ? '?' + params : ''));
        lastPage.value = response.last_page ?? 1;
        if (page.value > lastPage.value) {
            window.location.replace(pageLink(lastPage.value));
            return;
        }
        records.value = response.data;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}

async function run(action, row) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        if (row) await action.handler(row, reload);
        else await action.handler(reload);
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}

onMounted(reload);
</script>
