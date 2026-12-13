<script setup>
import { computed } from 'vue';
import { useAppStore } from '@/stores/app';

const props = defineProps({
    status: { type: String, required: true },
    size: { type: String, default: 'sm' },
});

const store = useAppStore();

const styleMap = {
    open: 'bg-emerald-500/15 text-emerald-300 border-emerald-400/40',
    in_progress: 'bg-sky-500/20 text-cyan-200 border-cyan-400/50',
    calculating: 'bg-amber-500/15 text-amber-300 border-amber-400/40',
    final: 'bg-slate-700/50 text-slate-200 border-slate-500/50',
};

const classes = computed(() => styleMap[props.status] || styleMap.open);
const label = computed(() => store.t(`statusLabels.${props.status}`));
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1.5 rounded-full border font-extrabold uppercase tracking-wider',
            size === 'md' ? 'px-3 py-1 text-xs' : 'px-2.5 py-0.5 text-[10px]',
            classes,
        ]"
    >
        <span
            v-if="status === 'in_progress'"
            class="w-2 h-2 rounded-full bg-rose-500 animate-pulse shadow-[0_0_8px_#f43f5e]"
        />
        <span
            v-else-if="status === 'open'"
            class="w-1.5 h-1.5 rounded-full bg-emerald-400"
        />
        <span
            v-else-if="status === 'calculating'"
            class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"
        />
        {{ label }}
    </span>
</template>
