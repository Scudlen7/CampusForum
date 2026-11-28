import { createPageApp } from '../ui/mount';
import UserCertificationPage from '../components/UserCertificationPage.vue';
createPageApp(UserCertificationPage, window.__PAGE_PROPS__ || {});
