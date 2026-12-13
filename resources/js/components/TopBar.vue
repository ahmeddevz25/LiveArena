<script setup>
import { computed } from 'vue';
import { useAppStore } from '@/stores/app';
import { Shield, Settings } from 'lucide-vue-next';

const store = useAppStore();

const props = defineProps({
    brandName: { type: String, default: '' },
    brandSubtitle: { type: String, default: '' },
    showAdminLink: { type: Boolean, default: true },
});

const displayBrand = computed(() => props.brandName || store.creatorProfile?.brand_name || 'LIVEARENA');
const displaySub = computed(() => props.brandSubtitle || store.creatorProfile?.brand_subtitle || 'TOURNAMENTS');
const avatarUrl = computed(() => store.creatorProfile?.avatar_url || null);
</script>

<template>
    <header class="sticky top-0 z-40 backdrop-blur-xl bg-[#0c101a]/90 border-b border-slate-800/80">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
            <router-link to="/" class="flex items-center gap-3 group">
                <div class="w-10 h-10 rounded-xl p-[1.5px] bg-gradient-to-br from-violet-500 via-indigo-400 to-cyan-400 shadow-lg shadow-indigo-500/25">
                    <div class="w-full h-full rounded-[10px] bg-[#0e1526] overflow-hidden flex items-center justify-center">
                        <img v-if="avatarUrl" :src="avatarUrl" :alt="displayBrand" class="w-full h-full object-cover" />
                        <Shield v-else class="w-5 h-5 text-cyan-300" />
                    </div>
                </div>
                <div class="leading-tight">
                    <div class="font-display font-extrabold text-sm sm:text-base tracking-wider text-white group-hover:text-cyan-200 transition">
                        {{ displayBrand }}
                    </div>
                    <div class="text-[10px] font-bold tracking-[0.2em] text-cyan-400/80 uppercase">
                        {{ displaySub }}
                    </div>
                </div>
            </router-link>

            <div class="flex items-center gap-2">
                <!-- Clean EN | ES Toggle -->
                <div class="inline-flex items-center rounded-xl bg-[#101729] border border-slate-700/80 p-0.5 text-xs font-extrabold">
                    <button
                        type="button"
                        @click="store.setLang('en')"
                        :class="[
                            'px-3 py-1.5 rounded-lg transition cursor-pointer',
                            store.lang === 'en'
                                ? 'bg-gradient-to-r from-violet-500 to-cyan-400 text-slate-950 shadow'
                                : 'text-slate-400 hover:text-white'
                        ]"
                    >
                        EN
                    </button>
                    <button
                        type="button"
                        @click="store.setLang('es')"
                        :class="[
                            'px-3 py-1.5 rounded-lg transition cursor-pointer',
                            store.lang === 'es'
                                ? 'bg-gradient-to-r from-violet-500 to-cyan-400 text-slate-950 shadow'
                                : 'text-slate-400 hover:text-white'
                        ]"
                    >
                        ES
                    </button>
                </div>

                <router-link
                    v-if="showAdminLink"
                    to="/admin"
                    title="Admin Control Panel"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#101729] border border-slate-700/80 text-xs font-bold text-slate-300 hover:text-cyan-300 hover:border-cyan-400/50 transition"
                >
                    <Settings class="w-4 h-4" />
                    <span class="hidden sm:inline">{{ store.t('adminLink') }}</span>
                </router-link>
            </div>
        </div>
    </header>
</template>
