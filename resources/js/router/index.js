import { createRouter, createWebHistory } from 'vue-router';
import { useAppStore } from '@/stores/app';

import HomeView from '@/views/HomeView.vue';
import RegisterView from '@/views/RegisterView.vue';
import CaptainRoomView from '@/views/CaptainRoomView.vue';
import FinalStandingsView from '@/views/FinalStandingsView.vue';
import AdminLoginView from '@/views/AdminLoginView.vue';
import AdminDashboardView from '@/views/AdminDashboardView.vue';

const routes = [
    { path: '/', name: 'home', component: HomeView },
    { path: '/t/:slug/register', name: 'register', component: RegisterView },
    { path: '/t/:slug/room', name: 'room', component: CaptainRoomView },
    { path: '/t/:slug/standings', name: 'standings', component: FinalStandingsView },
    { path: '/admin/login', name: 'admin-login', component: AdminLoginView },
    {
        path: '/admin',
        name: 'admin-dashboard',
        component: AdminDashboardView,
        meta: { requiresAdmin: true },
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior() {
        return { top: 0 };
    },
});

router.beforeEach((to) => {
    const store = useAppStore();
    if (to.meta.requiresAdmin && !store.isAdminAuthenticated) {
        return { name: 'admin-login' };
    }
    if (to.name === 'admin-login' && store.isAdminAuthenticated) {
        return { name: 'admin-dashboard' };
    }
    return true;
});

export default router;
