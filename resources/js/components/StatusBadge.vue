<script setup>
import { computed } from 'vue';
import { useAppStore } from '@/stores/app';

const props = defineProps({
    status: { type: String, required: true },
    size: { type: String, default: 'sm' },
});

const store = useAppStore();

const styleMap = {
    open: 'bg-rose-500/20 text-rose-300 border-rose-500/45',
    in_progress: 'bg-sky-500/20 text-sky-200 border-sky-400/50',
    calculating: 'bg-amber-500/15 text-amber-300 border-amber-400/40',
    final: 'bg-slate-700/60 text-slate-200 border-slate-500/50',
};

const classes = computed(() => styleMap[props.status] || styleMap.open);
const label = computed(() => store.t(`statusLabels.${props.status}`));
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1.5 rounded-md border font-extrabold uppercase tracking-wider whitespace-nowrap shrink-0',
            size === 'md' ? 'px-2.5 py-0.5 text-[11px]' : 'px-2 py-0.5 text-[10px]',
            classes,
        ]"
    >
        <span
            v-if="status === 'open'"
            class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse shadow-[0_0_8px_#f43f5e]"
        />
        <span
            v-else-if="status === 'in_progress'"
            class="w-1.5 h-1.5 rounded-full bg-sky-400 animate-pulse"
        />
        <span
            v-else-if="status === 'calculating'"
            class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"
        />
        {{ label }}
    </span>
</template>
