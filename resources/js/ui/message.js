import { ElMessage } from 'element-plus/es/components/message/index.mjs';
import 'element-plus/es/components/message/style/css';

export function showSuccess(message) {
    ElMessage.success({ message, showClose: true });
}
export function showError(message) {
    ElMessage.error({ message, showClose: true });
}
export function showFlashMessages(flash) {
    if (flash?.success) showSuccess(flash.success);
    if (flash?.error) showError(flash.error);
}
