<script setup>
import { onMounted } from 'vue';
import { api } from '@/services/api';
import { useAppStore } from '@/stores/app';
import { CheckCircle2, AlertCircle, X } from 'lucide-vue-next';

const store = useAppStore();

// Hydrate creator profile synchronously from server bootstrap if available (avoids duplicate /home request)
if (!store.creatorProfile && window.__INITIAL_HOME__?.profile) {
    store.creatorProfile = window.__INITIAL_HOME__.profile;
}

onMounted(async () => {
    if (!store.creatorProfile) {
        try {
            const { data } = await api.get('/home');
            if (data.profile) {
                store.creatorProfile = data.profile;
                document.title = `${data.profile.brand_name || 'CHIZQUEADO'} — ${data.profile.brand_subtitle || 'Esports Tournaments'}`;
            }
        } catch {
            // Non-blocking fallback
        }
    }
});
</script>

<template>
    <div class="min-h-screen text-slate-100">
        <!-- High-Impact Top-Center Toast Notification -->
        <div class="fixed top-4 left-1/2 -translate-x-1/2 z-[100] w-[calc(100%-2rem)] max-w-md pointer-events-none">
            <transition
                enter-active-class="transition ease-out duration-250"
                enter-from-class="opacity-0 -translate-y-4 scale-95"
                enter-to-class="opacity-100 translate-y-0 scale-100"
                leave-active-class="transition ease-in duration-200"
                leave-from-class="opacity-100 translate-y-0 scale-100"
                leave-to-class="opacity-0 -translate-y-3 scale-95"
            >
                <div
                    v-if="store.toast"
                    :key="store.toast.id"
                    class="pointer-events-auto relative overflow-hidden rounded-2xl border backdrop-blur-xl shadow-2xl"
                    :class="
                        store.toast.type === 'error'
                            ? 'bg-[#221018]/95 border-rose-500/60 shadow-rose-950/60'
                            : 'bg-[#0e1b2c]/95 border-emerald-400/55 shadow-cyan-950/60'
                    "
                >
                    <div class="px-4 py-3.5 flex items-start gap-3">
                        <div
                            class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 border"
                            :class="
                                store.toast.type === 'error'
                                    ? 'bg-rose-500/20 border-rose-500/40 text-rose-300'
                                    : 'bg-emerald-500/20 border-emerald-400/40 text-emerald-300'
                            "
                        >
                            <AlertCircle v-if="store.toast.type === 'error'" class="w-5 h-5" />
                            <CheckCircle2 v-else class="w-5 h-5" />
                        </div>

                        <div class="flex-1 min-w-0 pt-0.5">
                            <div
                                class="text-xs font-extrabold uppercase tracking-wider"
                                :class="store.toast.type === 'error' ? 'text-rose-300' : 'text-emerald-300'"
                            >
                                {{ store.toast.title }}
                            </div>
                            <p class="text-sm font-medium text-white leading-snug mt-0.5">
                                {{ store.toast.message }}
                            </p>
                        </div>

                        <button
                            type="button"
                            @click="store.dismissToast()"
                            class="p-1 rounded-lg text-slate-400 hover:text-white hover:bg-white/10 transition cursor-pointer shrink-0"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Smooth Auto-Dismiss Progress Bar -->
                    <div class="h-1 w-full bg-white/10">
                        <div
                            class="h-full toast-progress-bar"
                            :class="store.toast.type === 'error' ? 'bg-rose-400' : 'bg-gradient-to-r from-emerald-400 to-cyan-400'"
                        />
                    </div>
                </div>
            </transition>
        </div>

        <router-view />
    </div>
</template>
