import { createRouter, createWebHistory } from 'vue-router';
import { useAppStore } from '@/stores/app';

import HomeView from '@/views/HomeView.vue';

const routes = [
    { path: '/', name: 'home', component: HomeView },
    { path: '/t/:slug/register', name: 'register', component: () => import('@/views/RegisterView.vue') },
    { path: '/t/:slug/room', name: 'room', component: () => import('@/views/CaptainRoomView.vue') },
    { path: '/t/:slug/standings', name: 'standings', component: () => import('@/views/FinalStandingsView.vue') },
    { path: '/admin/login', name: 'admin-login', component: () => import('@/views/AdminLoginView.vue') },
    {
        path: '/admin',
        name: 'admin-dashboard',
        component: () => import('@/views/AdminDashboardView.vue'),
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
