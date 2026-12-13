<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useAppStore } from '@/stores/app';
import { Clock } from 'lucide-vue-next';

const props = defineProps({
    startsAt: { type: String, default: null },
    status: { type: String, default: 'open' },
});

const store = useAppStore();
const now = ref(Date.now());
let timer = null;

onMounted(() => {
    timer = setInterval(() => {
        now.value = Date.now();
    }, 1000);
});

onUnmounted(() => {
    if (timer) clearInterval(timer);
});

const remaining = computed(() => {
    if (!props.startsAt) return null;
    const diff = new Date(props.startsAt).getTime() - now.value;
    if (Number.isNaN(diff) || diff <= 0) return { expired: true };

    const totalSec = Math.floor(diff / 1000);
    const days = Math.floor(totalSec / 86400);
    const hours = Math.floor((totalSec % 86400) / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    const seconds = totalSec % 60;
    const pad = (n) => String(n).padStart(2, '0');

    const blocks = [];
    if (days > 0) blocks.push({ val: pad(days), label: store.t('daysShort') });
    blocks.push({ val: pad(hours), label: store.t('hoursShort') });
    blocks.push({ val: pad(minutes), label: store.t('minsShort') });
    blocks.push({ val: pad(seconds), label: store.t('secsShort') });

    return { expired: false, blocks };
});
</script>

<template>
    <div
        v-if="startsAt && status === 'open'"
        class="rounded-xl bg-[#0d1320] border border-slate-800 p-3 space-y-2"
    >
        <template v-if="!remaining?.expired">
            <div class="flex items-center justify-center gap-1.5 text-[11px] font-bold tracking-widest text-slate-400 uppercase">
                <Clock class="w-3.5 h-3.5 text-cyan-400" />
                <span>{{ store.t('startsIn') }}</span>
            </div>

            <div class="flex items-center justify-center gap-2">
                <div
                    v-for="(block, i) in remaining?.blocks"
                    :key="block.label"
                    class="flex items-center gap-2"
                >
                    <div class="min-w-[52px] rounded-lg bg-[#141d31] border border-slate-700/80 px-2.5 py-1.5 text-center">
                        <div class="font-display font-extrabold text-base sm:text-lg text-white tabular-nums leading-none">
                            {{ block.val }}
                        </div>
                        <div class="text-[10px] font-semibold text-slate-400 mt-1">
                            {{ block.label }}
                        </div>
                    </div>
                    <span v-if="i < remaining.blocks.length - 1" class="font-bold text-slate-500">:</span>
                </div>
            </div>
        </template>

        <div v-else class="flex items-center justify-center gap-2 py-1 font-display font-bold text-sm text-emerald-400 tracking-wide">
            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse" />
            <span>{{ store.t('started') }}</span>
        </div>
    </div>
</template>
