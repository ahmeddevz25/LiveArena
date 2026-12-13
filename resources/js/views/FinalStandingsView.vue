<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, captainHeaders } from '@/services/api';
import { useAppStore } from '@/stores/app';
import { formatPoints } from '@/utils/scoring';
import { generateStandingsPng } from '@/utils/pngGenerator';
import TopBar from '@/components/TopBar.vue';
import { ArrowLeft, Trophy, Download, Lock, ExternalLink, Image as ImageIcon } from 'lucide-vue-next';

const route = useRoute();
const store = useAppStore();
const slug = computed(() => String(route.params.slug));

const loading = ref(true);
const locked = ref(false);
const tournament = ref(null);
const profile = ref(null);
const standings = ref([]);

const pngDataUrl = ref(null);
const generatingPng = ref(false);

// Optional: check if viewer is a winning captain to show Discord Proof CTA right on Final screen too
const winnerDiscordUrl = ref(null);
const winnerRank = ref(null);

const top1 = computed(() => standings.value[0] || null);
const top2 = computed(() => standings.value[1] || null);
const top3 = computed(() => standings.value[2] || null);

async function buildPng() {
    if (!tournament.value || !standings.value.length) return;
    generatingPng.value = true;
    try {
        pngDataUrl.value = await generateStandingsPng({
            tournament: tournament.value,
            standings: standings.value,
            profile: profile.value,
            lang: store.lang,
        });
    } finally {
        generatingPng.value = false;
    }
}

async function fetchStandings() {
    loading.value = true;
    locked.value = false;
    try {
        const { data } = await api.get(`/tournaments/${slug.value}/standings`);
        tournament.value = data.tournament;
        profile.value = data.profile;
        standings.value = data.standings || [];
        await buildPng();

        // Check if current browser belongs to a winning captain
        if (store.hasCaptainSession(slug.value)) {
            try {
                const live = await api.get(`/tournaments/${slug.value}/live-state`, {
                    headers: captainHeaders(slug.value),
                });
                if (live.data?.is_final_winner && live.data?.discord_proof_url) {
                    winnerDiscordUrl.value = live.data.discord_proof_url;
                    winnerRank.value = live.data.provisional?.rank;
                }
            } catch {
                // Ignore if token expired
            }
        }
    } catch (err) {
        if (err.response?.status === 403 && err.response?.data?.standings_locked) {
            locked.value = true;
            tournament.value = err.response.data.tournament;
        }
    } finally {
        loading.value = false;
    }
}

function downloadPng() {
    if (!pngDataUrl.value || !tournament.value) return;
    const link = document.createElement('a');
    link.href = pngDataUrl.value;
    link.download = `${tournament.value.slug}-final-standings.png`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    store.showToast(store.lang === 'es' ? '¡Imagen PNG descargada!' : 'Standings PNG downloaded!');
}

watch(() => store.lang, () => {
    if (!locked.value && standings.value.length) {
        buildPng();
    }
});

onMounted(fetchStandings);
</script>

<template>
    <div class="min-h-screen pb-16">
        <TopBar
            :brand-name="profile?.brand_name || store.creatorProfile?.brand_name || 'LIVEARENA'"
            :brand-subtitle="profile?.brand_subtitle || store.creatorProfile?.brand_subtitle || 'TOURNAMENTS'"
        />

        <!-- Mobile: Single column (Mockup Screen 4) | Desktop (lg): 2-Column Podium/Table + Shareable PNG -->
        <main class="max-w-lg lg:max-w-6xl mx-auto px-4 sm:px-6 pt-6 space-y-6">
            <router-link
                to="/"
                class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-slate-400 hover:text-cyan-300 transition"
            >
                <ArrowLeft class="w-4 h-4" />
                {{ store.t('back') }}
            </router-link>

            <div v-if="loading" class="h-96 rounded-2xl card-esports animate-pulse" />

            <!-- Locked Notice if not Final yet -->
            <section v-else-if="locked" class="rounded-2xl card-esports p-8 text-center space-y-3">
                <Lock class="w-10 h-10 mx-auto text-amber-400" />
                <h1 class="font-display font-bold text-lg text-white">{{ store.t('standingsLockedTitle') }}</h1>
                <p class="text-sm text-slate-400 max-w-md mx-auto">{{ store.t('standingsLockedDesc') }}</p>
            </section>

            <!-- Public Final Standings (Mockup Screen 4) -->
            <template v-else-if="tournament">
                <header class="text-center space-y-2">
                    <div class="inline-flex items-center gap-2 text-amber-400">
                        <Trophy class="w-6 h-6" />
                        <h1 class="font-display font-black text-xl sm:text-2xl text-white tracking-wider">
                            {{ store.t('finalStandingsTitle') }}
                        </h1>
                    </div>
                    <div class="flex items-center justify-center gap-2">
                        <span class="px-3 py-0.5 rounded-full text-[11px] font-extrabold uppercase tracking-widest bg-slate-800 text-slate-200 border border-slate-600">
                            {{ store.t('finalizedBadge') }}
                        </span>
                        <span class="text-xs font-semibold text-slate-400">{{ tournament.title }}</span>
                    </div>
                </header>

                <!-- Winner Discord Proof Banner (if viewer is a winning captain) -->
                <section
                    v-if="winnerDiscordUrl"
                    class="rounded-2xl bg-gradient-to-r from-indigo-600/30 to-cyan-500/20 border-2 border-indigo-400/70 p-4 flex flex-col sm:flex-row items-center justify-between gap-3"
                >
                    <div class="text-center sm:text-left">
                        <div class="font-display font-extrabold text-sm text-amber-300">
                            🏆 {{ store.t('winnerZoneTitle') }}
                        </div>
                        <p class="text-xs text-indigo-100">
                            {{ store.t('winnerZoneSubtitle', { rank: winnerRank, spots: tournament.winning_spots }) }}
                        </p>
                    </div>
                    <a
                        :href="winnerDiscordUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="shrink-0 inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#5865F2] hover:bg-[#4752C4] text-white text-xs font-extrabold uppercase tracking-wider"
                    >
                        {{ store.t('submitProofDiscord') }}
                        <ExternalLink class="w-3.5 h-3.5" />
                    </a>
                </section>

                <!-- Desktop 2-Column Split: Left = Podium + Table | Right = Shareable PNG -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <div class="lg:col-span-7 space-y-5">
                <!-- Top 3 Official Podium (Mockup Screen 4 Gold Box) -->
                <section
                    v-if="standings.length"
                    class="rounded-2xl bg-gradient-to-b from-amber-500/10 via-[#151d30] to-[#101626] border border-amber-400/40 p-4 sm:p-5 space-y-4"
                >
                    <div class="text-center text-[11px] font-extrabold uppercase tracking-[0.2em] text-amber-300">
                        {{ store.t('officialTopPodium') }}
                    </div>

                    <div class="grid grid-cols-3 gap-2.5 items-end">
                        <!-- #2 Silver -->
                        <div class="rounded-xl bg-slate-400/10 border border-slate-300/35 p-3 text-center space-y-1.5">
                            <div class="w-9 h-9 mx-auto rounded-full bg-slate-300 text-slate-950 font-display font-black text-sm flex items-center justify-center shadow">
                                2
                            </div>
                            <div class="font-bold text-xs sm:text-sm text-white truncate">
                                {{ top2?.team_name || '—' }}
                            </div>
                            <div v-if="top2" class="text-xs font-extrabold text-slate-200 tabular-nums">
                                {{ formatPoints(top2.total_points) }} PTS
                            </div>
                        </div>

                        <!-- #1 Gold -->
                        <div class="rounded-xl bg-amber-400/15 border-2 border-amber-400/70 p-3.5 sm:p-4 text-center space-y-2 shadow-[0_0_25px_rgba(251,191,36,0.2)] -mt-3">
                            <div class="w-11 h-11 mx-auto rounded-full bg-gradient-to-b from-amber-300 to-amber-500 text-slate-950 font-display font-black text-base flex items-center justify-center shadow-lg">
                                1
                            </div>
                            <div class="font-extrabold text-xs sm:text-base text-white truncate">
                                {{ top1?.team_name || '—' }}
                            </div>
                            <div v-if="top1" class="text-sm font-black text-amber-300 tabular-nums">
                                {{ formatPoints(top1.total_points) }} PTS
                            </div>
                        </div>

                        <!-- #3 Bronze -->
                        <div class="rounded-xl bg-orange-400/10 border border-orange-400/35 p-3 text-center space-y-1.5">
                            <div class="w-9 h-9 mx-auto rounded-full bg-orange-400 text-slate-950 font-display font-black text-sm flex items-center justify-center shadow">
                                3
                            </div>
                            <div class="font-bold text-xs sm:text-sm text-white truncate">
                                {{ top3?.team_name || '—' }}
                            </div>
                            <div v-if="top3" class="text-xs font-extrabold text-orange-300 tabular-nums">
                                {{ formatPoints(top3.total_points) }} PTS
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Complete Final Standings Table -->
                <section class="rounded-2xl card-esports overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-slate-800 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 bg-[#0d1322]">
                                    <th class="py-3 px-4 w-14">{{ store.t('colRank') }}</th>
                                    <th class="py-3 px-2">{{ store.t('colTeam') }}</th>
                                    <th class="py-3 px-3 text-right">{{ store.t('colKills') }}</th>
                                    <th class="py-3 px-4 text-right">{{ store.t('colPoints') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70 text-xs sm:text-sm">
                                <tr
                                    v-for="row in standings"
                                    :key="row.team_id"
                                    :class="[
                                        row.rank === 1 ? 'bg-amber-400/10' :
                                        row.is_winner ? 'bg-cyan-500/[0.06]' : ''
                                    ]"
                                >
                                    <td class="py-3 px-4 font-extrabold tabular-nums">
                                        <span
                                            :class="[
                                                row.rank === 1 ? 'text-amber-300' :
                                                row.rank === 2 ? 'text-slate-200' :
                                                row.rank === 3 ? 'text-orange-300' :
                                                row.is_winner ? 'text-cyan-300' : 'text-slate-400'
                                            ]"
                                        >
                                            #{{ row.rank }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-2">
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-white">{{ row.team_name }}</span>
                                            <span
                                                v-if="row.is_winner"
                                                class="px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-400/30"
                                            >
                                                TOP {{ tournament.winning_spots }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-slate-500 font-mono truncate max-w-[200px] sm:max-w-xs">
                                            {{ (row.player_ids || []).join(' • ') }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-right font-bold text-slate-300 tabular-nums">
                                        {{ row.total_kills }}
                                    </td>
                                    <td class="py-3 px-4 text-right font-extrabold tabular-nums" :class="row.is_winner ? 'text-emerald-300' : 'text-white'">
                                        {{ formatPoints(row.total_points) }} PTS
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 py-3 text-center text-[11px] text-slate-400 border-t border-slate-800 bg-[#0c1220]">
                        {{ store.t('officialPublishedFooter') }}
                    </div>
                </section>
                    </div>

                    <!-- Auto-Generated Shareable PNG Section (Sticky on Desktop) -->
                    <div class="lg:col-span-5 lg:sticky lg:top-24">
                <section v-if="standings.length" class="rounded-2xl card-esports-glow p-5 space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-cyan-300">
                            <ImageIcon class="w-4 h-4" />
                            {{ store.t('shareablePngTitle') }}
                        </div>
                        <button
                            type="button"
                            @click="downloadPng"
                            :disabled="!pngDataUrl"
                            class="btn-neon px-4 py-2 rounded-xl text-xs font-extrabold uppercase tracking-wider text-slate-950 inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <Download class="w-4 h-4" />
                            {{ store.t('downloadPng') }}
                        </button>
                    </div>

                    <div v-if="generatingPng" class="py-12 text-center text-xs text-slate-400">
                        {{ store.t('generatingPng') }}
                    </div>
                    <div v-else-if="pngDataUrl" class="rounded-xl overflow-hidden border border-slate-700/80 shadow-2xl">
                        <img :src="pngDataUrl" :alt="`${tournament.title} Final Standings`" class="w-full h-auto block" />
                    </div>
                </section>
                    </div>
                </div>
            </template>
        </main>
    </div>
</template>
