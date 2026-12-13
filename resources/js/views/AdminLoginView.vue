<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '@/services/api';
import { useAppStore } from '@/stores/app';
import { Shield, Lock, ArrowLeft } from 'lucide-vue-next';

const router = useRouter();
const store = useAppStore();

const email = ref('');
const password = ref('');
const loading = ref(false);
const errorMsg = ref('');

async function handleLogin() {
    errorMsg.value = '';
    loading.value = true;
    try {
        const { data } = await api.post('/admin/login', {
            email: email.value.trim(),
            password: password.value,
        });
        store.setAdminAuth(data.token, data.user);
        store.showToast('Welcome back to LiveArena Admin!');
        router.push('/admin');
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Invalid credentials.';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="min-h-screen flex items-center justify-center px-4 py-10">
        <div class="w-full max-w-md space-y-5">
            <router-link
                to="/"
                class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-slate-400 hover:text-cyan-300 transition"
            >
                <ArrowLeft class="w-4 h-4" />
                Back to Player Hub
            </router-link>

            <div class="rounded-2xl card-esports-glow p-6 sm:p-8 space-y-6">
                <div class="text-center space-y-2">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-gradient-to-br from-violet-500/25 to-cyan-400/25 border border-indigo-400/50 flex items-center justify-center">
                        <Shield class="w-7 h-7 text-cyan-300" />
                    </div>
                    <h1 class="font-display font-extrabold text-xl text-white tracking-wider">
                        ADMIN CONTROL PANEL
                    </h1>
                    <p class="text-xs text-slate-400">
                        Sign in to manage tournaments, coupons, live lobby codes, and standings.
                    </p>
                </div>

                <form @submit.prevent="handleLogin" class="space-y-4">
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-300">Admin Email</label>
                        <input
                            v-model="email"
                            type="email"
                            required
                            placeholder="admin@livearena.gg"
                            class="w-full input-esports rounded-xl px-4 py-3 text-sm"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-300">Password</label>
                        <input
                            v-model="password"
                            type="password"
                            required
                            placeholder="••••••••"
                            class="w-full input-esports rounded-xl px-4 py-3 text-sm"
                        />
                    </div>

                    <div v-if="errorMsg" class="rounded-xl bg-rose-500/15 border border-rose-500/40 px-3.5 py-2.5 text-xs text-rose-200">
                        {{ errorMsg }}
                    </div>

                    <button
                        type="submit"
                        :disabled="loading"
                        class="w-full btn-neon rounded-xl py-3.5 font-extrabold text-sm uppercase tracking-wider text-slate-950 inline-flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                    >
                        <Lock class="w-4 h-4" />
                        {{ loading ? 'Signing in...' : 'Sign In to Admin' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
