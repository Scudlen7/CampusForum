import { createPageApp } from '../ui/mount';
import NotificationsPage from '../components/NotificationsPage.vue';
createPageApp(NotificationsPage, window.__PAGE_PROPS__ || {});
