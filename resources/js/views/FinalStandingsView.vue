<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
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
        const prevSig = standings.value.map((r) => `${r.team_id}:${r.total_points}`).join('|');
        locked.value = false;
        tournament.value = data.tournament;
        profile.value = data.profile;
        standings.value = data.standings || [];
        const nextSig = standings.value.map((r) => `${r.team_id}:${r.total_points}`).join('|');

        if (silent && wasLocked) {
            store.showToast(
                'Official final standings are now live!',
                'success',
                'Standings Published'
            );
        } else if (silent && prevSig && prevSig !== nextSig) {
            store.showToast(
                'Final leaderboard scores updated live.',
                'success',
                'Leaderboard Updated'
            );
        }

        if (!silent || wasLocked || prevSig !== nextSig || !pngDataUrl.value) {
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
            const wasUnlocked = !locked.value && standings.value.length > 0;
            locked.value = true;
            tournament.value = err.response.data.tournament;
            if (silent && wasUnlocked) {
                store.showToast(
                    'Admin temporarily locked standings for review.',
                    'error',
                    'Standings Locked'
                );
            }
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
    store.showToast('Standings PNG downloaded!');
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
            :brand-name="profile?.brand_name || store.creatorProfile?.brand_name || 'CHIZQUEADO'"
            :brand-subtitle="profile?.brand_subtitle || store.creatorProfile?.brand_subtitle || 'TOURNAMENTS'"
        />

        <!-- Mobile: Exact Mockup Screen 4 Single-Column | Desktop (lg): 2-Column Podium/Table + Shareable PNG -->
        <main class="max-w-lg lg:max-w-6xl mx-auto px-3.5 sm:px-6 pt-3.5 sm:pt-6 space-y-3.5 sm:space-y-5">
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

            <!-- Public Final Standings (Exact Mockup Screen 4) -->
            <template v-else-if="tournament">
                <header class="text-center space-y-1.5">
                    <div class="inline-flex items-center justify-center gap-2">
                        <!-- Solid Golden Trophy matching Screen 4 -->
                        <svg class="w-5 h-5 sm:w-6 sm:h-6 shrink-0 drop-shadow-[0_0_8px_rgba(251,191,36,0.45)]" viewBox="0 0 24 24" fill="none">
                            <path d="M6 4h12v4a6 6 0 0 1-12 0V4z" fill="url(#trophyGold)" />
                            <path d="M6 6H3.5a1.5 1.5 0 0 0-1.5 1.5V9a3 3 0 0 0 3 3h1.3" stroke="#f59e0b" stroke-width="1.8" stroke-linecap="round" />
                            <path d="M18 6h2.5A1.5 1.5 0 0 1 22 7.5V9a3 3 0 0 1-3 3h-1.3" stroke="#f59e0b" stroke-width="1.8" stroke-linecap="round" />
                            <path d="M12 14v4M8 21h8l-1-3H9l-1 3z" fill="#d97706" stroke="#fbbf24" stroke-width="1.2" stroke-linejoin="round" />
                            <defs>
                                <linearGradient id="trophyGold" x1="6" y1="4" x2="18" y2="14" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#fde68a" />
                                    <stop offset="0.5" stop-color="#f59e0b" />
                                    <stop offset="1" stop-color="#b45309" />
                                </linearGradient>
                            </defs>
                        </svg>
                        <h1 class="font-display font-black text-[17px] sm:text-2xl text-white uppercase tracking-wide">
                            {{ store.t('finalStandingsTitle') }}
                        </h1>
                    </div>
                    <div class="flex flex-col items-center gap-1">
                        <span class="px-3.5 py-0.5 rounded-md text-[10px] font-extrabold uppercase tracking-[0.16em] bg-[#2a3449] text-slate-100 border border-slate-500/40">
                            {{ store.t('finalizedBadge') }}
                        </span>
                        <span class="text-[11px] font-medium text-slate-400">{{ store.tTitle(tournament) }}</span>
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
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-5 items-start">
                    <div class="lg:col-span-7 space-y-3.5">
                        <!-- Top 3 Official Gold Podium Card (EXACT Screen 4 Ribbon Medals + Metallic Cards) -->
                        <section
                            v-if="standings.length"
                            class="rounded-2xl border border-amber-400/55 px-3 pt-3 pb-3.5 sm:px-5 sm:pt-4 sm:pb-5 space-y-3 shadow-[0_0_28px_-8px_rgba(245,158,11,0.28)]"
                            style="background: radial-gradient(ellipse 80% 60% at 50% 0%, rgba(217, 155, 46, 0.24), rgba(20, 24, 38, 0.96) 78%);"
                        >
                            <div class="text-center text-[11px] sm:text-xs font-extrabold uppercase tracking-[0.16em] text-amber-300/95">
                                {{ store.t('officialTopPodium') }}
                            </div>

                            <div class="grid grid-cols-3 gap-2 sm:gap-3 items-end">
                                <!-- #2 Silver Card with Ribbon Medal -->
                                <div
                                    class="relative overflow-hidden rounded-xl border border-slate-300/45 px-1.5 pb-3 pt-0 text-center min-w-0 shadow-[inset_0_1px_0_rgba(255,255,255,0.25)]"
                                    style="background: linear-gradient(180deg, rgba(148, 163, 184, 0.34) 0%, rgba(71, 85, 105, 0.22) 100%);"
                                >
                                    <!-- Ribbon + Silver Medal #2 -->
                                    <div class="flex flex-col items-center">
                                        <svg class="w-11 h-12 sm:w-12 sm:h-13 drop-shadow-[0_3px_6px_rgba(0,0,0,0.45)]" viewBox="0 0 48 54" fill="none">
                                            <!-- V-Ribbon pinned to top edge -->
                                            <polygon points="11,0 18,0 24,20 19,20" fill="#1d4ed8" />
                                            <polygon points="15,0 18,0 24,20 22,20" fill="#f8fafc" />
                                            <polygon points="37,0 30,0 24,20 29,20" fill="#dc2626" />
                                            <polygon points="33,0 30,0 24,20 26,20" fill="#f8fafc" />
                                            <!-- Metallic Silver Coin -->
                                            <circle cx="24" cy="34" r="15" fill="url(#silverRim)" stroke="#e2e8f0" stroke-width="1.4" />
                                            <circle cx="24" cy="34" r="11.5" fill="url(#silverInner)" stroke="#94a3b8" stroke-width="0.9" />
                                            <text x="24" y="39.5" text-anchor="middle" fill="#f8fafc" font-family="Plus Jakarta Sans, Inter, sans-serif" font-weight="900" font-size="16">2</text>
                                            <defs>
                                                <linearGradient id="silverRim" x1="10" y1="19" x2="38" y2="49" gradientUnits="userSpaceOnUse">
                                                    <stop stop-color="#f1f5f9" />
                                                    <stop offset="0.5" stop-color="#94a3b8" />
                                                    <stop offset="1" stop-color="#475569" />
                                                </linearGradient>
                                                <linearGradient id="silverInner" x1="14" y1="22" x2="34" y2="46" gradientUnits="userSpaceOnUse">
                                                    <stop stop-color="#cbd5e1" />
                                                    <stop offset="1" stop-color="#64748b" />
                                                </linearGradient>
                                            </defs>
                                        </svg>
                                    </div>
                                    <div class="font-bold text-[12px] sm:text-sm text-white truncate mt-1.5 leading-tight px-0.5">
                                        {{ top2?.team_name || '—' }}
                                    </div>
                                    <div v-if="top2" class="text-[11px] sm:text-xs font-semibold text-slate-200/90 tabular-nums whitespace-nowrap mt-0.5">
                                        {{ formatPoints(top2.total_points) }} PTS
                                    </div>
                                </div>

                                <!-- #1 Gold Card (Elevated & Tallest with Ribbon Medal) -->
                                <div
                                    class="relative overflow-hidden rounded-xl border-2 border-amber-400/75 px-1.5 pb-4 pt-0 text-center min-w-0 shadow-[0_0_24px_-4px_rgba(250,204,21,0.35),inset_0_1px_0_rgba(254,240,138,0.4)]"
                                    style="background: linear-gradient(180deg, rgba(217, 159, 26, 0.44) 0%, rgba(120, 82, 16, 0.34) 100%);"
                                >
                                    <!-- Ribbon + Gold Medal #1 -->
                                    <div class="flex flex-col items-center">
                                        <svg class="w-13 h-14 sm:w-14 sm:h-15 drop-shadow-[0_4px_8px_rgba(0,0,0,0.5)]" viewBox="0 0 52 58" fill="none">
                                            <!-- V-Ribbon pinned to top edge -->
                                            <polygon points="12,0 20,0 26,22 20,22" fill="#1d4ed8" />
                                            <polygon points="16,0 20,0 26,22 24,22" fill="#ffffff" />
                                            <polygon points="40,0 32,0 26,22 32,22" fill="#dc2626" />
                                            <polygon points="36,0 32,0 26,22 28,22" fill="#ffffff" />
                                            <!-- Metallic Gold Coin -->
                                            <circle cx="26" cy="36" r="16.5" fill="url(#goldRim)" stroke="#fef08a" stroke-width="1.6" />
                                            <circle cx="26" cy="36" r="12.5" fill="url(#goldInner)" stroke="#b45309" stroke-width="0.9" />
                                            <text x="26" y="42" text-anchor="middle" fill="#fef9c3" font-family="Plus Jakarta Sans, Inter, sans-serif" font-weight="900" font-size="18">1</text>
                                            <defs>
                                                <linearGradient id="goldRim" x1="10" y1="20" x2="42" y2="52" gradientUnits="userSpaceOnUse">
                                                    <stop stop-color="#fef08a" />
                                                    <stop offset="0.45" stop-color="#eab308" />
                                                    <stop offset="1" stop-color="#92400e" />
                                                </linearGradient>
                                                <linearGradient id="goldInner" x1="15" y1="23" x2="37" y2="49" gradientUnits="userSpaceOnUse">
                                                    <stop stop-color="#facc15" />
                                                    <stop offset="1" stop-color="#a16207" />
                                                </linearGradient>
                                            </defs>
                                        </svg>
                                    </div>
                                    <div class="font-extrabold text-[13px] sm:text-base text-white truncate mt-1.5 leading-tight px-0.5">
                                        {{ top1?.team_name || '—' }}
                                    </div>
                                    <div v-if="top1" class="text-[11px] sm:text-sm font-bold text-amber-200 tabular-nums whitespace-nowrap mt-0.5">
                                        {{ formatPoints(top1.total_points) }} PTS
                                    </div>
                                </div>

                                <!-- #3 Bronze Card with Ribbon Medal -->
                                <div
                                    class="relative overflow-hidden rounded-xl border border-amber-700/65 px-1.5 pb-3 pt-0 text-center min-w-0 shadow-[inset_0_1px_0_rgba(253,186,116,0.25)]"
                                    style="background: linear-gradient(180deg, rgba(168, 92, 42, 0.38) 0%, rgba(92, 48, 22, 0.26) 100%);"
                                >
                                    <!-- Ribbon + Bronze Medal #3 -->
                                    <div class="flex flex-col items-center">
                                        <svg class="w-11 h-12 sm:w-12 sm:h-13 drop-shadow-[0_3px_6px_rgba(0,0,0,0.45)]" viewBox="0 0 48 54" fill="none">
                                            <!-- V-Ribbon pinned to top edge -->
                                            <polygon points="11,0 18,0 24,20 19,20" fill="#1d4ed8" />
                                            <polygon points="15,0 18,0 24,20 22,20" fill="#f8fafc" />
                                            <polygon points="37,0 30,0 24,20 29,20" fill="#dc2626" />
                                            <polygon points="33,0 30,0 24,20 26,20" fill="#f8fafc" />
                                            <!-- Metallic Bronze Coin -->
                                            <circle cx="24" cy="34" r="15" fill="url(#bronzeRim)" stroke="#fdba74" stroke-width="1.3" />
                                            <circle cx="24" cy="34" r="11.5" fill="url(#bronzeInner)" stroke="#7c2d12" stroke-width="0.9" />
                                            <text x="24" y="39.5" text-anchor="middle" fill="#ffedd5" font-family="Plus Jakarta Sans, Inter, sans-serif" font-weight="900" font-size="16">3</text>
                                            <defs>
                                                <linearGradient id="bronzeRim" x1="10" y1="19" x2="38" y2="49" gradientUnits="userSpaceOnUse">
                                                    <stop stop-color="#fdba74" />
                                                    <stop offset="0.5" stop-color="#c2652a" />
                                                    <stop offset="1" stop-color="#6c2e12" />
                                                </linearGradient>
                                                <linearGradient id="bronzeInner" x1="14" y1="22" x2="34" y2="46" gradientUnits="userSpaceOnUse">
                                                    <stop stop-color="#d97736" />
                                                    <stop offset="1" stop-color="#7c3615" />
                                                </linearGradient>
                                            </defs>
                                        </svg>
                                    </div>
                                    <div class="font-bold text-[12px] sm:text-sm text-white truncate mt-1.5 leading-tight px-0.5">
                                        {{ top3?.team_name || '—' }}
                                    </div>
                                    <div v-if="top3" class="text-[11px] sm:text-xs font-semibold text-orange-200/90 tabular-nums whitespace-nowrap mt-0.5">
                                        {{ formatPoints(top3.total_points) }} PTS
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Complete Final Standings Table (EXACT Screen 4 Gradient Rows & Compact Alignment) -->
                        <section class="rounded-2xl bg-[#111827] border border-slate-700/70 overflow-hidden shadow-xl">
                            <div class="grid grid-cols-12 items-center px-3 sm:px-4 py-2.5 border-b border-slate-800/90 text-[11px] font-semibold text-slate-400 bg-[#141c2f]">
                                <span class="col-span-2">{{ store.t('colRank') }}</span>
                                <span class="col-span-5">{{ store.t('colTeam') }}</span>
                                <span class="col-span-2 text-center whitespace-nowrap">{{ store.t('colKills') }}</span>
                                <span class="col-span-3 text-right whitespace-nowrap">{{ store.t('colPoints') }}</span>
                            </div>

                            <div class="divide-y divide-slate-800/75">
                                <div
                                    v-for="row in standings"
                                    :key="row.team_id"
                                    class="grid grid-cols-12 items-center px-3 sm:px-4 py-2.5 text-xs sm:text-sm transition"
                                    :class="[
                                        row.rank === 1
                                            ? 'border-l-[3px] border-l-amber-400 bg-gradient-to-r from-amber-500/22 via-amber-500/8 to-transparent'
                                            : row.rank === 2
                                                ? 'border-l-[3px] border-l-slate-300 bg-gradient-to-r from-slate-300/18 via-slate-400/7 to-transparent'
                                                : row.rank === 3
                                                    ? 'border-l-[3px] border-l-orange-500 bg-gradient-to-r from-orange-600/20 via-orange-500/7 to-transparent'
                                                    : 'border-l-[3px] border-l-transparent'
                                    ]"
                                >
                                    <!-- Rank (#1, #2, #3...) -->
                                    <div class="col-span-2 flex items-center gap-1.5 font-extrabold tabular-nums whitespace-nowrap">
                                        <span
                                            :class="[
                                                row.rank === 1 ? 'text-amber-300' :
                                                row.rank === 2 ? 'text-slate-100' :
                                                row.rank === 3 ? 'text-orange-300' : 'text-slate-400 font-semibold'
                                            ]"
                                        >
                                            #{{ row.rank }}
                                        </span>
                                        <Trophy
                                            v-if="row.rank <= 3"
                                            class="w-3.5 h-3.5 shrink-0"
                                            :class="
                                                row.rank === 1
                                                    ? 'text-amber-400 fill-amber-400/35'
                                                    : row.rank === 2
                                                        ? 'text-slate-300 fill-slate-300/30'
                                                        : 'text-orange-400 fill-orange-400/30'
                                            "
                                        />
                                    </div>

                                    <!-- Team Name -->
                                    <div class="col-span-5 min-w-0 pr-1.5">
                                        <div class="font-bold text-white truncate leading-tight">
                                            {{ row.team_name }}
                                        </div>
                                    </div>

                                    <!-- Total Kills -->
                                    <div class="col-span-2 text-center font-semibold text-slate-200 tabular-nums whitespace-nowrap">
                                        {{ row.total_kills }}
                                    </div>

                                    <!-- Points -->
                                    <div class="col-span-3 text-right font-extrabold text-white tabular-nums whitespace-nowrap">
                                        {{ formatPoints(row.total_points) }} PTS
                                    </div>
                                </div>
                            </div>

                            <div class="px-4 py-2.5 text-center text-[11px] text-slate-400 border-t border-slate-800/90 bg-[#0e1524]">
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
