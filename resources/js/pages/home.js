import { createPageApp } from '../ui/mount';
import HomePage from '../components/HomePage.vue';

createPageApp(HomePage, window.__PAGE_PROPS__ || {});
