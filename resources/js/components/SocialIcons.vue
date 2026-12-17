<script setup>
import { computed } from 'vue';

const props = defineProps({
    links: { type: Object, default: () => ({}) },
});

const platforms = [
    { key: 'tiktok', label: 'TikTok', hover: 'hover:text-pink-400 hover:bg-pink-500/10' },
    { key: 'discord', label: 'Discord', hover: 'hover:text-indigo-400 hover:bg-indigo-500/15' },
    { key: 'instagram', label: 'Instagram', hover: 'hover:text-fuchsia-400 hover:bg-fuchsia-500/10' },
    { key: 'twitch', label: 'Twitch', hover: 'hover:text-purple-400 hover:bg-purple-500/10' },
    { key: 'kick', label: 'Kick', hover: 'hover:text-lime-400 hover:bg-lime-500/10' },
    { key: 'youtube', label: 'YouTube', hover: 'hover:text-red-400 hover:bg-red-500/10' },
    { key: 'facebook', label: 'Facebook', hover: 'hover:text-blue-400 hover:bg-blue-500/15' },
    { key: 'x', label: 'X', hover: 'hover:text-white hover:bg-slate-500/15' },
    { key: 'clan', label: 'CLAN', hover: 'hover:text-cyan-300 hover:bg-cyan-500/15 hover:border-cyan-400/50' },
];

const activeLinks = computed(() =>
    platforms
        .filter((p) => props.links && props.links[p.key] && String(props.links[p.key]).trim() !== '')
        .map((p) => {
            const raw = String(props.links[p.key]).trim();
            return {
                ...p,
                href: /^https?:\/\//i.test(raw) ? raw : `https://${raw.replace(/^\/+/, '')}`,
            };
        })
);
</script>

<template>
    <div v-if="activeLinks.length" class="flex flex-wrap items-center justify-center gap-2">
        <a
            v-for="item in activeLinks"
            :key="item.key"
            :href="item.href"
            target="_blank"
            rel="noopener noreferrer"
            :title="item.label"
            :aria-label="item.label"
            :class="[
                item.key === 'clan'
                    ? 'h-9 px-3 rounded-full inline-flex items-center justify-center gap-1.5 text-slate-200 bg-[#131b2e]/90 border border-slate-700/80 text-[11px] font-extrabold uppercase tracking-wider transition-all duration-150 hover:scale-105'
                    : 'w-9 h-9 rounded-full inline-flex items-center justify-center text-slate-300/90 transition-all duration-150 hover:scale-110',
                item.hover,
            ]"
        >
            <!-- TikTok -->
            <svg v-if="item.key === 'tiktok'" class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="currentColor">
                <path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1v-3.5a6.37 6.37 0 0 0-.79-.05A6.34 6.34 0 0 0 3.15 15.2a6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.34-6.34V8.73a8.19 8.19 0 0 0 4.76 1.52v-3.4a4.85 4.85 0 0 1-1-.16z" />
            </svg>

            <!-- Discord -->
            <svg v-else-if="item.key === 'discord'" class="w-[19px] h-[19px]" viewBox="0 0 24 24" fill="currentColor">
                <path d="M20.317 4.37a19.79 19.79 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.028zM8.02 15.33c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.956-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.956 2.418-2.157 2.418zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.946 2.418-2.157 2.418z" />
            </svg>

            <!-- Instagram -->
            <svg v-else-if="item.key === 'instagram'" class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect width="20" height="20" x="2" y="2" rx="5" ry="5" />
                <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z" />
                <line x1="17.5" x2="17.51" y1="6.5" y2="6.5" />
            </svg>

            <!-- Twitch -->
            <svg v-else-if="item.key === 'twitch'" class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="currentColor">
                <path d="M11.571 4.714h1.715v5.143H11.57zm4.715 0H18v5.143h-1.714zM6 0L1.714 4.286v15.428h5.143V24l4.286-4.286h3.428L22.286 12V0zm14.571 11.143l-3.428 3.428h-3.429l-3 3v-3H6.857V1.714h13.714z" />
            </svg>

            <!-- Kick -->
            <svg v-else-if="item.key === 'kick'" class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="currentColor">
                <path d="M3 2h6v6h3V5h3V2h6v7h-3v3h-3v2h3v3h3v5h-6v-3h-3v-3H9v6H3V2z" />
            </svg>

            <!-- YouTube -->
            <svg v-else-if="item.key === 'youtube'" class="w-[19px] h-[19px]" viewBox="0 0 24 24" fill="currentColor">
                <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z" />
            </svg>

            <!-- Facebook -->
            <svg v-else-if="item.key === 'facebook'" class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="currentColor">
                <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
            </svg>

            <!-- X -->
            <svg v-else-if="item.key === 'x'" class="w-[16px] h-[16px]" viewBox="0 0 24 24" fill="currentColor">
                <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z" />
            </svg>

            <!-- CLAN Custom Button -->
            <template v-else-if="item.key === 'clan'">
                <svg class="w-3.5 h-3.5 shrink-0 text-cyan-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                </svg>
                <span>CLAN</span>
            </template>
        </a>
    </div>
</template>
