<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, captainHeaders } from '@/services/api';
import { useAppStore } from '@/stores/app';
import { formatPoints } from '@/utils/scoring';
import { generateStandingsPng } from '@/utils/pngGenerator';
import TopBar from '@/components/TopBar.vue';
import { ArrowLeft, Trophy, Download, Lock, ExternalLink, Image as ImageIcon, Medal } from 'lucide-vue-next';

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

const winnerDiscordUrl = ref(null);
const winnerRank = ref(null);
let standingsPollTimer = null;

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

async function fetchStandings(silent = false) {
    if (!silent) loading.value = true;
    try {
        const { data } = await api.get(`/tournaments/${slug.value}/standings`);
        const wasLocked = locked.value;
        locked.value = false;
        tournament.value = data.tournament;
        profile.value = data.profile;
        standings.value = data.standings || [];
        if (!silent || wasLocked || !pngDataUrl.value) {
            await buildPng();
        }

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
        if (!silent) loading.value = false;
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

onMounted(() => {
    fetchStandings(false);
    standingsPollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            fetchStandings(true);
        }
    }, 5000);
});

onUnmounted(() => {
    if (standingsPollTimer) clearInterval(standingsPollTimer);
});
</script>

<template>
    <div class="min-h-screen pb-14">
        <TopBar
            :brand-name="profile?.brand_name || store.creatorProfile?.brand_name || 'LIVEARENA'"
            :brand-subtitle="profile?.brand_subtitle || store.creatorProfile?.brand_subtitle || 'TOURNAMENTS'"
        />

        <!-- Mobile: Exact Mockup Screen 4 Single-Column | Desktop (lg): 2-Column Podium/Table + Shareable PNG -->
        <main class="max-w-lg lg:max-w-6xl mx-auto px-4 sm:px-6 pt-4 sm:pt-6 space-y-4 sm:space-y-5">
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

            <!-- Public Final Standings (Mockup Screen 4 Exact) -->
            <template v-else-if="tournament">
                <header class="text-center space-y-1.5">
                    <div class="inline-flex items-center justify-center gap-2 text-amber-400">
                        <Trophy class="w-5 h-5 sm:w-6 sm:h-6 shrink-0" />
                        <h1 class="font-display font-black text-base sm:text-2xl text-white uppercase tracking-wide">
                            {{ store.t('finalStandingsTitle') }}
                        </h1>
                    </div>
                    <div class="flex flex-col items-center gap-1">
                        <span class="px-3 py-0.5 rounded-md text-[10px] font-extrabold uppercase tracking-widest bg-[#1b2439] text-slate-200 border border-slate-600/80">
                            {{ store.t('finalizedBadge') }}
                        </span>
                        <span class="text-xs font-medium text-slate-400">{{ store.tTitle(tournament) }}</span>
                    </div>
                </header>

                <!-- Winner Discord Proof Banner (if viewer is a winning captain) -->
                <section
                    v-if="winnerDiscordUrl"
                    class="rounded-2xl bg-gradient-to-r from-indigo-600/30 to-cyan-500/20 border border-indigo-400/70 p-4 flex flex-col sm:flex-row items-center justify-between gap-3"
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
                        class="w-full sm:w-auto shrink-0 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#5865F2] hover:bg-[#4752C4] text-white text-xs font-extrabold uppercase tracking-wider"
                    >
                        {{ store.t('submitProofDiscord') }}
                        <ExternalLink class="w-3.5 h-3.5" />
                    </a>
                </section>

                <!-- Desktop 2-Column Split: Left = Podium + Table | Right = Shareable PNG -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    <div class="lg:col-span-7 space-y-4">
                        <!-- Top 3 Official Gold Podium Card (Screen 4 Exact) -->
                        <section
                            v-if="standings.length"
                            class="rounded-2xl bg-gradient-to-b from-amber-500/18 via-[#151c2d] to-[#101626] border border-amber-400/45 p-3.5 sm:p-5 space-y-4 shadow-[0_10px_30px_-12px_rgba(251,191,36,0.2)]"
                        >
                            <div class="text-center text-[11px] font-extrabold uppercase tracking-[0.2em] text-amber-300">
                                {{ store.t('officialTopPodium') }}
                            </div>

                            <div class="grid grid-cols-3 gap-2 sm:gap-3 items-end pt-2">
                                <!-- #2 Silver -->
                                <div class="rounded-xl bg-gradient-to-b from-slate-300/20 via-slate-500/12 to-slate-800/30 border border-slate-300/40 px-2 py-3 sm:p-3.5 text-center space-y-1.5 min-w-0">
                                    <div class="w-8 h-8 sm:w-9 sm:h-9 mx-auto rounded-full bg-gradient-to-b from-slate-100 to-slate-400 text-slate-950 font-display font-black text-xs sm:text-sm flex items-center justify-center shadow">
                                        2
                                    </div>
                                    <div class="font-bold text-[11px] sm:text-sm text-white truncate">
                                        {{ top2?.team_name || '—' }}
                                    </div>
                                    <div v-if="top2" class="text-[10px] sm:text-xs font-extrabold text-slate-200 tabular-nums whitespace-nowrap">
                                        {{ formatPoints(top2.total_points) }} PTS
                                    </div>
                                </div>

                                <!-- #1 Gold (Tallest & Elevated) -->
                                <div class="rounded-xl bg-gradient-to-b from-amber-400/32 via-amber-500/18 to-amber-950/30 border-2 border-amber-400/75 px-2 py-4 sm:p-4 text-center space-y-2 shadow-[0_0_25px_rgba(251,191,36,0.24)] -mt-3 min-w-0">
                                    <div class="w-10 h-10 sm:w-11 sm:h-11 mx-auto rounded-full bg-gradient-to-b from-amber-200 via-amber-400 to-amber-600 text-slate-950 font-display font-black text-sm sm:text-base flex items-center justify-center shadow-lg">
                                        1
                                    </div>
                                    <div class="font-extrabold text-xs sm:text-base text-white truncate">
                                        {{ top1?.team_name || '—' }}
                                    </div>
                                    <div v-if="top1" class="text-[11px] sm:text-sm font-black text-amber-300 tabular-nums whitespace-nowrap">
                                        {{ formatPoints(top1.total_points) }} PTS
                                    </div>
                                </div>

                                <!-- #3 Bronze -->
                                <div class="rounded-xl bg-gradient-to-b from-orange-500/22 via-orange-700/15 to-orange-950/30 border border-orange-400/40 px-2 py-3 sm:p-3.5 text-center space-y-1.5 min-w-0">
                                    <div class="w-8 h-8 sm:w-9 sm:h-9 mx-auto rounded-full bg-gradient-to-b from-orange-300 to-orange-600 text-slate-950 font-display font-black text-xs sm:text-sm flex items-center justify-center shadow">
                                        3
                                    </div>
                                    <div class="font-bold text-[11px] sm:text-sm text-white truncate">
                                        {{ top3?.team_name || '—' }}
                                    </div>
                                    <div v-if="top3" class="text-[10px] sm:text-xs font-extrabold text-orange-300 tabular-nums whitespace-nowrap">
                                        {{ formatPoints(top3.total_points) }} PTS
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Complete Final Standings Table (Zero Horizontal Scroll on Mobile) -->
                        <section class="rounded-2xl card-esports overflow-hidden">
                            <div class="grid grid-cols-12 items-center px-3 sm:px-4 py-2.5 border-b border-slate-800 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 bg-[#0d1322]">
                                <span class="col-span-2">{{ store.t('colRank') }}</span>
                                <span class="col-span-5">{{ store.t('colTeam') }}</span>
                                <span class="col-span-2 text-right">Kills</span>
                                <span class="col-span-3 text-right">PTS</span>
                            </div>

                            <div class="divide-y divide-slate-800/70">
                                <div
                                    v-for="row in standings"
                                    :key="row.team_id"
                                    class="grid grid-cols-12 items-center px-3 sm:px-4 py-2.5 sm:py-3 text-xs sm:text-sm transition"
                                    :class="[
                                        row.rank === 1 ? 'bg-amber-400/12 border-l-2 border-l-amber-400' :
                                        row.rank === 2 ? 'bg-slate-300/[0.08] border-l-2 border-l-slate-300' :
                                        row.rank === 3 ? 'bg-orange-400/[0.08] border-l-2 border-l-orange-400' :
                                        row.is_winner ? 'bg-cyan-500/[0.05]' : ''
                                    ]"
                                >
                                    <div class="col-span-2 flex items-center gap-1 font-extrabold tabular-nums whitespace-nowrap">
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
                                        <Medal
                                            v-if="row.rank <= 3"
                                            class="w-3.5 h-3.5 shrink-0"
                                            :class="row.rank === 1 ? 'text-amber-400' : row.rank === 2 ? 'text-slate-300' : 'text-orange-400'"
                                        />
                                    </div>

                                    <div class="col-span-5 min-w-0 pr-1.5">
                                        <div class="font-bold text-white truncate leading-tight">
                                            {{ row.team_name }}
                                        </div>
                                        <div
                                            v-if="row.player_ids?.length"
                                            class="text-[10px] text-slate-500 font-mono truncate mt-0.5"
                                        >
                                            {{ row.player_ids.join(' • ') }}
                                        </div>
                                    </div>

                                    <div class="col-span-2 text-right font-bold text-slate-300 tabular-nums whitespace-nowrap">
                                        {{ row.total_kills }}
                                    </div>

                                    <div
                                        class="col-span-3 text-right font-extrabold tabular-nums whitespace-nowrap"
                                        :class="
                                            row.rank === 1 ? 'text-amber-300' :
                                            row.is_winner ? 'text-emerald-300' : 'text-white'
                                        "
                                    >
                                        {{ formatPoints(row.total_points) }} PTS
                                    </div>
                                </div>
                            </div>

                            <div class="px-4 py-3 text-center text-[11px] text-slate-400 border-t border-slate-800 bg-[#0c1220]">
                                {{ store.t('officialPublishedFooter') }}
                            </div>
                        </section>
                    </div>

                    <!-- Auto-Generated Shareable PNG Section (Sticky on Desktop) -->
                    <div class="lg:col-span-5 lg:sticky lg:top-24">
                        <section v-if="standings.length" class="rounded-2xl card-esports-glow p-4 sm:p-5 space-y-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 text-[11px] sm:text-xs font-extrabold uppercase tracking-wider text-cyan-300 min-w-0 truncate">
                                    <ImageIcon class="w-4 h-4 shrink-0" />
                                    <span class="truncate">{{ store.t('shareablePngTitle') }}</span>
                                </div>
                                <button
                                    type="button"
                                    @click="downloadPng"
                                    :disabled="!pngDataUrl"
                                    class="btn-neon px-3 sm:px-4 py-2 rounded-xl text-[11px] sm:text-xs font-extrabold uppercase tracking-wider text-[#08101e] inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50 shrink-0"
                                >
                                    <Download class="w-3.5 h-3.5" />
                                    <span>PNG</span>
                                </button>
                            </div>

                            <div v-if="generatingPng" class="py-10 text-center text-xs text-slate-400">
                                {{ store.t('generatingPng') }}
                            </div>
                            <div v-else-if="pngDataUrl" class="rounded-xl overflow-hidden border border-slate-700/80 shadow-2xl">
                                <img :src="pngDataUrl" :alt="`${store.tTitle(tournament)} Final Standings`" class="w-full h-auto block" />
                            </div>
                        </section>
                    </div>
                </div>
            </template>
        </main>
    </div>
</template>
