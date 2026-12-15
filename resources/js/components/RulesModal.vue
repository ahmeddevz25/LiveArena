<script setup>
import { useAppStore } from '@/stores/app';
import { X, FileText } from 'lucide-vue-next';

defineProps({
    tournament: { type: Object, default: null },
});

const emit = defineEmits(['close']);
const store = useAppStore();
</script>

<template>
    <div
        v-if="tournament"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-black/80 backdrop-blur-sm"
        @click.self="emit('close')"
    >
        <div class="w-full max-w-lg rounded-t-3xl sm:rounded-2xl card-esports-glow overflow-hidden max-h-[88dvh] flex flex-col">
            <div v-if="tournament.banner_url" class="relative h-40 w-full overflow-hidden shrink-0">
                <img :src="tournament.banner_url" :alt="store.tTitle(tournament)" class="w-full h-full object-cover" />
                <div class="absolute inset-0 bg-gradient-to-t from-[#0f1524] via-[#0f1524]/40 to-transparent" />
            </div>

            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2 min-w-0">
                    <FileText class="w-5 h-5 text-cyan-400 shrink-0" />
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-cyan-300">
                            {{ store.t('rulesAndFormat') }}
                        </div>
                        <h3 class="font-bold text-white truncate">{{ store.tTitle(tournament) }}</h3>
                    </div>
                </div>
                <button
                    type="button"
                    @click="emit('close')"
                    class="p-1.5 rounded-lg bg-slate-800/80 text-slate-300 hover:text-white cursor-pointer"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <div class="p-5 overflow-y-auto text-sm text-slate-300 whitespace-pre-line leading-relaxed">
                {{ store.tDesc(tournament) || store.t('noRulesProvided') }}
            </div>

            <div class="px-5 py-3 border-t border-slate-800 flex justify-end">
                <button
                    type="button"
                    @click="emit('close')"
                    class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-semibold text-white cursor-pointer"
                >
                    {{ store.t('close') }}
                </button>
            </div>
        </div>
    </div>
</template>
