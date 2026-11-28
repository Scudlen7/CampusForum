import { createApp, h } from 'vue';
import { ElMessageBox } from 'element-plus/es/components/message-box/index.mjs';
import 'element-plus/es/components/message-box/style/css';
import AdminEntityDialog from '../components/AdminEntityDialog.vue';

const buttons = { confirmButtonText: '确定', cancelButtonText: '取消' };

export async function confirmAction(message) {
    try {
        await ElMessageBox.confirm(message, '确认操作', { ...buttons, type: 'warning' });
        return true;
    } catch {
        return false;
    }
}

export async function promptInput({ title, label }) {
    try {
        const { value } = await ElMessageBox.prompt(label, title, {
            ...buttons,
            inputType: 'textarea',
            inputValidator: (input) => {
                if (!input?.trim()) return '请输入' + label;
                return input.trim().length <= 255 || '最多 255 字';
            },
        });
        return value.trim();
    } catch {
        return null;
    }
}

export function showDetails(title, text) {
    return ElMessageBox.alert(h('div', { class: 'report-details' }, text), title, {
        confirmButtonText: '关闭',
    }).catch(() => {});
}

export function openEntityForm(options) {
    const host = document.createElement('div');
    document.body.append(host);
    return new Promise((resolve) => {
        const app = createApp(AdminEntityDialog, {
            ...options,
            onFinished(values) {
                app.unmount();
                host.remove();
                resolve(values);
            },
        });
        app.mount(host);
    });
}
