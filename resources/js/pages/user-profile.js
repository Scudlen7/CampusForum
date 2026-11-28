import { createPageApp } from '../ui/mount';
import UserProfilePage from '../components/UserProfilePage.vue';
createPageApp(UserProfilePage, window.__PAGE_PROPS__ || {});
