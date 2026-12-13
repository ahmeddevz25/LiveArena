<script setup>
import { computed } from 'vue';
import { ExternalLink } from 'lucide-vue-next';

const props = defineProps({
    links: { type: Object, default: () => ({}) },
});

const platforms = [
    { key: 'tiktok', label: 'TikTok', dot: 'bg-pink-400', color: 'hover:border-pink-400/70 hover:bg-pink-500/10 hover:text-pink-200' },
    { key: 'twitch', label: 'Twitch', dot: 'bg-purple-400', color: 'hover:border-purple-400/70 hover:bg-purple-500/10 hover:text-purple-200' },
    { key: 'kick', label: 'Kick', dot: 'bg-lime-400', color: 'hover:border-lime-400/70 hover:bg-lime-500/10 hover:text-lime-200' },
    { key: 'youtube', label: 'YouTube', dot: 'bg-red-400', color: 'hover:border-red-400/70 hover:bg-red-500/10 hover:text-red-200' },
    { key: 'instagram', label: 'Instagram', dot: 'bg-fuchsia-400', color: 'hover:border-fuchsia-400/70 hover:bg-fuchsia-500/10 hover:text-fuchsia-200' },
    { key: 'x', label: 'X', dot: 'bg-slate-200', color: 'hover:border-slate-300/70 hover:bg-slate-500/10 hover:text-white' },
    { key: 'discord', label: 'Discord', dot: 'bg-indigo-400', color: 'hover:border-indigo-400/70 hover:bg-indigo-500/15 hover:text-indigo-200' },
];

const activeLinks = computed(() =>
    platforms.filter((p) => props.links && props.links[p.key] && String(props.links[p.key]).trim() !== '')
);
</script>

<template>
    <div v-if="activeLinks.length" class="flex flex-wrap items-center justify-center gap-2 pt-1">
        <a
            v-for="item in activeLinks"
            :key="item.key"
            :href="links[item.key]"
            target="_blank"
            rel="noopener noreferrer"
            :class="[
                'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-[#0c1324] border border-slate-700/80 text-slate-200 transition shadow-sm',
                item.color,
            ]"
        >
            <span class="w-1.5 h-1.5 rounded-full" :class="item.dot" />
            <span>{{ item.label }}</span>
            <ExternalLink class="w-3 h-3 opacity-50" />
        </a>
    </div>
</template>
