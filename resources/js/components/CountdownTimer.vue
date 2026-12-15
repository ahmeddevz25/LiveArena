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
    const syncedNow = now.value + (store.serverOffsetMs || 0);
    const diff = new Date(props.startsAt).getTime() - syncedNow;
    if (Number.isNaN(diff) || diff <= 0) return { expired: true };

    const totalSec = Math.floor(diff / 1000);
    const days = Math.floor(totalSec / 86400);
    const hours = Math.floor((totalSec % 86400) / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    const seconds = totalSec % 60;
    const pad = (n) => String(n).padStart(2, '0');

    return {
        expired: false,
        days,
        formatted: days > 0
            ? `${pad(days)}d : ${pad(hours)}h : ${pad(minutes)}m : ${pad(seconds)}s`
            : `${pad(hours)}h : ${pad(minutes)}m : ${pad(seconds)}s`,
    };
});
</script>

<template>
    <div
        v-if="startsAt && status === 'open'"
        class="rounded-xl bg-[#0b1120]/95 border border-slate-700/65 px-4 py-3 text-center space-y-1 shadow-inner"
    >
        <template v-if="!remaining?.expired">
            <div class="flex items-center justify-center gap-1.5 text-[10px] font-bold tracking-[0.18em] text-slate-400 uppercase">
                <Clock class="w-3 h-3 text-slate-400" />
                <span>{{ store.t('startsIn') }}:</span>
            </div>

            <div class="font-display font-extrabold text-xl sm:text-2xl text-white tabular-nums tracking-wide leading-tight">
                {{ remaining?.formatted }}
            </div>
        </template>

        <div v-else class="flex items-center justify-center gap-2 py-1 font-display font-bold text-sm text-emerald-400 tracking-wide">
            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse" />
            <span>{{ store.t('started') }}</span>
        </div>
    </div>
</template>
