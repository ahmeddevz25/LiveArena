<script setup>
import { computed } from 'vue';
import { useAppStore } from '@/stores/app';
import { Shield } from 'lucide-vue-next';

const store = useAppStore();

const props = defineProps({
    brandName: { type: String, default: '' },
    brandSubtitle: { type: String, default: '' },
});

const displayBrand = computed(() => props.brandName || store.creatorProfile?.brand_name || 'CHIZQUEADO');
const displaySub = computed(() => {
    const raw = props.brandSubtitle || store.creatorProfile?.brand_subtitle || 'TOURNAMENTS';
    if (raw.toUpperCase() === 'TOURNAMENTS' || raw.toUpperCase() === 'TORNEOS') {
        return store.lang === 'es' ? 'TORNEOS' : 'TOURNAMENTS';
    }
    return raw;
});
</script>

<template>
    <header class="sticky top-0 z-40 backdrop-blur-xl bg-[#0b0f1a]/92 border-b border-slate-800/75">
        <div class="max-w-lg lg:max-w-6xl mx-auto px-4 sm:px-6 h-14 sm:h-16 flex items-center justify-between gap-2">
            <router-link to="/" class="flex items-center gap-2.5 min-w-0 group">
                <div class="w-9 h-9 rounded-xl p-[1.5px] bg-gradient-to-br from-violet-500 via-indigo-400 to-cyan-400 shadow-[0_0_16px_-3px_rgba(139,92,246,0.55)] shrink-0">
                    <div class="w-full h-full rounded-[10px] bg-[#10172b] flex items-center justify-center">
                        <Shield class="w-4.5 h-4.5 text-indigo-300 fill-indigo-500/30" />
                    </div>
                </div>
                <div class="leading-none min-w-0">
                    <div class="font-display font-extrabold text-[13px] sm:text-base tracking-wider text-white uppercase truncate group-hover:text-cyan-200 transition">
                        {{ displayBrand }}
                    </div>
                    <div class="text-[9px] sm:text-[10px] font-bold tracking-[0.2em] text-slate-400 uppercase truncate mt-0.5">
                        {{ displaySub }}
                    </div>
                </div>
            </router-link>

            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                <!-- Sleek EN | ES Toggle (Mockup Screen 1 Style) -->
                <div class="inline-flex items-center rounded-lg bg-[#131b2e] border border-slate-700/80 p-0.5 text-[11px] font-extrabold">
                    <button
                        type="button"
                        @click="store.setLang('en')"
                        :class="[
                            'px-2.5 py-1 rounded-md transition cursor-pointer',
                            store.lang === 'en'
                                ? 'bg-slate-700/90 text-white shadow-sm'
                                : 'text-slate-400 hover:text-white'
                        ]"
                    >
                        EN
                    </button>
                    <button
                        type="button"
                        @click="store.setLang('es')"
                        :class="[
                            'px-2.5 py-1 rounded-md transition cursor-pointer',
                            store.lang === 'es'
                                ? 'bg-slate-700/90 text-white shadow-sm'
                                : 'text-slate-400 hover:text-white'
                        ]"
                    >
                        ES
                    </button>
                </div>
            </div>
        </div>
    </header>
</template>
