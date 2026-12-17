<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, captainHeaders } from '@/services/api';
import { useAppStore } from '@/stores/app';
import { calculateMatchPoints, formatPoints, MULTIPLIERS, getMultiplier } from '@/utils/scoring';
import TopBar from '@/components/TopBar.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import RulesModal from '@/components/RulesModal.vue';
import {
    ArrowLeft, KeyRound, Copy, Check, Trophy, Lock, Unlock,
    ShieldAlert, FileText, LogOut, ExternalLink, Users, Crosshair
} from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const store = useAppStore();

const slug = computed(() => String(route.params.slug));
const loading = ref(true);
const state = ref(null);
const showRules = ref(false);
const copiedLobby = ref(false);
let pollTimer = null;

// Roster Editing State (Editable while Open, auto-locks at In Progress)
const editTeamName = ref('');
const editPlayerIds = ref([]);
const savingRoster = ref(false);
const rosterDirty = ref(false);

// Match Submission State
const selectedMatch = ref(1);
const matchKills = ref(0);
const matchPlacement = ref(1);
const savingMatch = ref(false);

const phaseSteps = computed(() => [
    { key: 'open', num: 1, label: store.t('phaseOpenShort') },
    { key: 'in_progress', num: 2, label: store.t('phaseLiveShort') },
    { key: 'calculating', num: 3, label: store.t('phaseCalcShort') },
    { key: 'final', num: 4, label: store.t('phaseFinalShort') },
]);

const currentPhaseIndex = computed(() => {
    const order = { open: 0, in_progress: 1, calculating: 2, final: 3 };
    return order[state.value?.tournament?.status] ?? 0;
});

const placementOptions = computed(() => {
    const ordinals = store.t('ordinals');
    return Array.from({ length: 11 }, (_, i) => {
        const place = i + 1;
        const mult = MULTIPLIERS[place].toFixed(1);
        return {
            value: place,
            label: place === 11
                ? store.t('placementOption11')
                : place === 10
                    ? store.t('placementOption10')
                    : store.t('placementOption', { n: ordinals[i], mult }),
        };
    });
});

const livePreviewPoints = computed(() =>
    formatPoints(calculateMatchPoints(matchKills.value, matchPlacement.value))
);

const currentMultiplier = computed(() => getMultiplier(matchPlacement.value).toFixed(1));

const existingMatchForSelected = computed(() =>
    (state.value?.matches || []).find((m) => m.match_number === selectedMatch.value) || null
);

watch(selectedMatch, () => {
    const found = existingMatchForSelected.value;
    if (found) {
        matchKills.value = found.kills;
        matchPlacement.value = found.placement;
    } else {
        matchKills.value = 0;
        matchPlacement.value = 1;
    }
});

async function fetchLiveState(silent = false) {
    if (!store.hasCaptainSession(slug.value)) {
        router.replace(`/t/${slug.value}/register?mode=recover`);
        return;
    }

    if (!silent) loading.value = true;
    try {
        const { data } = await api.get(`/tournaments/${slug.value}/live-state`, {
            headers: captainHeaders(slug.value),
        });
        const firstLoad = !state.value;
        const prev = state.value;
        state.value = data;

        // Notify player live in English whenever Admin changes status, lobby code, kick state, or rank/points
        if (silent && prev) {
            if (!prev.is_kicked && data.is_kicked) {
                store.showToast(
                    'Your team has been disqualified by the administrator.',
                    'error',
                    'Access Revoked'
                );
            } else if (prev.is_kicked && !data.is_kicked) {
                store.showToast(
                    'Your team access has been restored!',
                    'success',
                    'Access Restored'
                );
            } else if (prev.tournament?.status !== data.tournament?.status) {
                const nextStatus = data.tournament?.status;
                const statusMsg = {
                    open: 'Tournament is now OPEN. Roster editing unlocked.',
                    in_progress: 'Tournament is now IN PROGRESS! Lobby code & match reporting unlocked.',
                    calculating: 'Admin is verifying final scores — submissions locked.',
                    final: 'Official final standings published! Check the leaderboard.',
                }[nextStatus] || 'Tournament status updated.';
                store.showToast(
                    statusMsg,
                    'success',
                    'Tournament Status Updated'
                );
            } else if (data.lobby_code && prev.lobby_code !== data.lobby_code) {
                store.showToast(
                    `New private lobby code: ${data.lobby_code}`,
                    'success',
                    'Lobby Code Updated'
                );
            } else if (
                !savingMatch.value &&
                prev.provisional &&
                data.provisional &&
                (prev.provisional.rank !== data.provisional.rank || prev.provisional.total_points !== data.provisional.total_points)
            ) {
                store.showToast(
                    `Your provisional rank is now #${data.provisional.rank} (${formatPoints(data.provisional.total_points)} PTS)`,
                    'success',
                    'Live Rank Update'
                );
            }
        }

        if (!rosterDirty.value && data.team && !data.is_kicked) {
            editTeamName.value = data.team.team_name;
            editPlayerIds.value = [...(data.team.player_ids || [])];
        }

        if (firstLoad && !data.is_kicked) {
            const reportedNums = new Set((data.matches || []).map((m) => m.match_number));
            const total = data.tournament?.total_matches || 1;
            let nextMatch = 1;
            for (let i = 1; i <= total; i++) {
                if (!reportedNums.has(i)) {
                    nextMatch = i;
                    break;
                }
                nextMatch = i;
            }
            selectedMatch.value = nextMatch;
            const existing = (data.matches || []).find((m) => m.match_number === nextMatch);
            if (existing) {
                matchKills.value = existing.kills;
                matchPlacement.value = existing.placement;
            }
        }
    } catch (err) {
        if (err.response?.status === 401) {
            store.clearCaptainSession(slug.value);
            router.replace(`/t/${slug.value}/register?mode=recover`);
        }
    } finally {
        if (!silent) loading.value = false;
    }
}

async function copyLobbyCode() {
    if (!state.value?.lobby_code) return;
    try {
        await navigator.clipboard.writeText(state.value.lobby_code);
        copiedLobby.value = true;
        store.showToast(`Lobby code copied: ${state.value.lobby_code}`);
        setTimeout(() => { copiedLobby.value = false; }, 2000);
    } catch {
        store.showToast('Copy failed — please copy manually.', 'error');
    }
}

async function saveRoster() {
    if (!state.value?.can_edit_roster) return;
    savingRoster.value = true;
    try {
        await api.patch(
            `/tournaments/${slug.value}/roster`,
            {
                team_name: editTeamName.value.trim(),
                player_ids: editPlayerIds.value.map((p) => p.trim()),
            },
            { headers: captainHeaders(slug.value) }
        );
        rosterDirty.value = false;
        store.showToast('Team roster updated!');
        await fetchLiveState(true);
    } catch (err) {
        store.showToast(err.response?.data?.message || 'Failed to update roster.', 'error');
        await fetchLiveState(true);
    } finally {
        savingRoster.value = false;
    }
}

async function submitMatchResult() {
    if (!state.value?.can_submit_matches) return;
    savingMatch.value = true;
    try {
        await api.post(
            `/tournaments/${slug.value}/matches`,
            {
                match_number: selectedMatch.value,
                kills: Number(matchKills.value) || 0,
                placement: Number(matchPlacement.value) || 11,
            },
            { headers: captainHeaders(slug.value) }
        );
        store.showToast(`Match ${selectedMatch.value} saved!`);
        await fetchLiveState(true);
    } catch (err) {
        store.showToast(err.response?.data?.message || 'Could not save match result.', 'error');
        await fetchLiveState(true);
    } finally {
        savingMatch.value = false;
    }
}

function signOutSession() {
    store.clearCaptainSession(slug.value);
    router.push('/');
}

onMounted(() => {
    fetchLiveState(false);
    pollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            fetchLiveState(true);
        }
    }, 5000);
});

onUnmounted(() => {
    if (pollTimer) clearInterval(pollTimer);
});
</script>

<template>
    <div class="min-h-screen pb-14">
        <TopBar />

        <!-- Mobile: Exact Mockup Screen 3 Single-Column | Desktop (lg): Clean 2-Column Live Dashboard -->
        <main class="max-w-lg lg:max-w-6xl mx-auto px-4 sm:px-6 pt-4 sm:pt-6 space-y-4 sm:space-y-5">
            <!-- Compact Top Action Row (Zero Wrap on 360px Mobile) -->
            <div class="flex items-center justify-between gap-2">
                <router-link
                    to="/"
                    class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-slate-400 hover:text-cyan-300 transition shrink-0"
                >
                    <ArrowLeft class="w-4 h-4" />
                    {{ store.t('back') }}
                </router-link>

                <div class="flex items-center gap-1.5 sm:gap-2 min-w-0">
                    <button
                        v-if="store.tDesc(state?.tournament)"
                        type="button"
                        @click="showRules = true"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#131a2b] border border-slate-700/80 text-[11px] sm:text-xs font-bold text-cyan-300 hover:bg-slate-800 cursor-pointer shrink-0"
                    >
                        <FileText class="w-3.5 h-3.5" />
                        <span>{{ store.t('viewRules') }}</span>
                    </button>
                    <button
                        type="button"
                        @click="signOutSession"
                        :title="store.t('switchDeviceLogout')"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#131a2b] border border-slate-700/80 text-[11px] sm:text-xs font-semibold text-slate-400 hover:text-rose-300 cursor-pointer shrink-0"
                    >
                        <LogOut class="w-3.5 h-3.5" />
                        <span class="hidden sm:inline">{{ store.t('switchDeviceLogout') }}</span>
                        <span class="sm:hidden">{{ store.lang === 'es' ? 'Salir' : 'Logout' }}</span>
                    </button>
                </div>
            </div>

            <div v-if="loading" class="space-y-4">
                <div class="h-32 rounded-2xl card-esports animate-pulse" />
                <div class="h-48 rounded-2xl card-esports animate-pulse" />
            </div>

            <!-- IMMEDIATE KICKED / DISQUALIFIED BLOCKED SCREEN -->
            <section
                v-else-if="state?.is_kicked"
                class="rounded-3xl bg-rose-950/40 border-2 border-rose-500/65 p-6 sm:p-8 text-center space-y-4 shadow-[0_0_50px_rgba(244,63,94,0.25)]"
            >
                <div class="w-16 h-16 mx-auto rounded-2xl bg-rose-500/20 border border-rose-400/50 flex items-center justify-center">
                    <ShieldAlert class="w-9 h-9 text-rose-400" />
                </div>
                <div class="space-y-2">
                    <h1 class="font-display font-extrabold text-lg sm:text-xl text-rose-300 tracking-wide">
                        {{ store.t('kickedTitle') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-rose-100/85 leading-relaxed max-w-md mx-auto">
                        {{ store.t('kickedDesc') }}
                    </p>
                </div>
                <router-link
                    to="/"
                    class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-extrabold uppercase tracking-wider text-white"
                >
                    {{ store.t('returnHome') }}
                </router-link>
            </section>

            <!-- ACTIVE CAPTAIN ROOM (Mockup Screen 3) -->
            <template v-else-if="state">
                <!-- Screen 3 Top Centered Header -->
                <section class="text-center space-y-2 pt-1">
                    <div class="flex items-center justify-center gap-2">
                        <StatusBadge :status="state.tournament.status" size="md" />
                        <span
                            v-if="state.tournament.status === 'in_progress'"
                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-rose-500/25 border border-rose-500/50 text-rose-300 text-[11px] font-extrabold uppercase tracking-wider"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse" />
                            {{ store.t('liveBadge') }}
                        </span>
                    </div>

                    <h1 class="font-display font-extrabold text-base sm:text-xl text-white leading-snug px-2">
                        {{ store.tTitle(state.tournament) }}
                    </h1>

                    <p class="text-xs text-slate-400 font-semibold">
                        <span class="text-cyan-300">{{ state.team.team_name }}</span> •
                        {{ store.t('matchProgress', { done: state.matches.length, total: state.tournament.total_matches }) }}
                    </p>

                    <!-- Compact 4-Step Phase Stepper -->
                    <div class="grid grid-cols-4 gap-1.5 pt-2 max-w-md mx-auto">
                        <div
                            v-for="(step, idx) in phaseSteps"
                            :key="step.key"
                            class="rounded-lg px-1.5 py-1.5 text-center border transition"
                            :class="
                                idx === currentPhaseIndex
                                    ? 'bg-sky-500/20 border-sky-400/60 text-cyan-200'
                                    : idx < currentPhaseIndex
                                        ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300/80'
                                        : 'bg-[#101728] border-slate-800 text-slate-500'
                            "
                        >
                            <div class="font-display font-extrabold text-[10px] leading-none">{{ step.num }}</div>
                            <div class="text-[9px] font-bold uppercase tracking-tight truncate mt-0.5">
                                {{ step.label }}
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Desktop 2-Column Split / Mobile Stacked (Screen 3 Order) -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-5 items-start">
                    <!-- Left Column: Lobby Code, Provisional Rank & Hidden Standings -->
                    <div class="lg:col-span-5 space-y-4">
                        <!-- Private Live Lobby Code Card (Screen 3 Exact) -->
                        <section class="rounded-2xl card-esports p-4 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-slate-300">
                                    <KeyRound class="w-3.5 h-3.5 text-amber-400 shrink-0" />
                                    {{ store.t('lobbyCodeLabel') }}:
                                </span>
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-400 shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse" />
                                    LIVE
                                </span>
                            </div>

                            <div v-if="state.tournament.status === 'in_progress'" class="flex items-center justify-between gap-3 pt-0.5">
                                <div
                                    v-if="state.lobby_code"
                                    class="font-display font-black text-2xl sm:text-3xl tracking-[0.12em] text-white select-all min-w-0 truncate"
                                >
                                    {{ state.lobby_code }}
                                </div>
                                <div v-else class="text-xs text-slate-400 italic py-1">
                                    {{ store.t('lobbyWaitingAdmin') }}
                                </div>

                                <button
                                    v-if="state.lobby_code"
                                    type="button"
                                    @click="copyLobbyCode"
                                    class="shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#1d2842] hover:bg-[#273556] border border-slate-600/80 text-white text-xs font-extrabold uppercase tracking-wider cursor-pointer transition"
                                >
                                    <Check v-if="copiedLobby" class="w-3.5 h-3.5 text-emerald-400" />
                                    <Copy v-else class="w-3.5 h-3.5 text-slate-300" />
                                    {{ copiedLobby ? store.t('copied') : store.t('copy') }}
                                </button>
                            </div>
                            <p v-else class="text-xs text-slate-400 pt-0.5">
                                {{ store.t('lobbyPending') }}
                            </p>
                        </section>

                        <!-- Provisional Rank + Blurred Hidden Standings (Screen 3 Exact) -->
                        <section v-if="state.provisional" class="space-y-4">
                            <!-- Provisional Rank Card -->
                            <div class="rounded-2xl card-esports p-4 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-[10px] font-bold uppercase tracking-[0.15em] text-slate-400">
                                        {{ store.t('provisionalRankTitle') }}:
                                    </div>
                                    <div class="font-display font-black text-2xl sm:text-3xl text-cyan-400 tracking-wide leading-tight mt-0.5">
                                        {{ store.t('placeFormat', { rank: state.provisional.rank }) }}
                                    </div>
                                    <div
                                        v-if="state.provisional.is_winner"
                                        class="inline-flex items-center gap-1 text-xs font-bold text-emerald-400 mt-0.5"
                                    >
                                        {{ store.t('inPrizeZone') }} 🏆
                                    </div>
                                    <div v-else class="text-xs text-slate-400 mt-0.5">
                                        {{ store.t('outsidePrizeZone', { n: state.tournament.winning_spots }) }}
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <div class="rounded-xl bg-[#0c1220] border border-slate-800 px-3 py-2 text-center min-w-[58px]">
                                        <div class="text-[9px] font-bold uppercase text-slate-400">Kills</div>
                                        <div class="font-display font-black text-base sm:text-lg text-white tabular-nums leading-tight">
                                            {{ state.provisional.total_kills }}
                                        </div>
                                    </div>
                                    <div class="rounded-xl bg-[#0c1220] border border-emerald-500/30 px-3 py-2 text-center min-w-[66px]">
                                        <div class="text-[9px] font-bold uppercase text-emerald-400">PTS</div>
                                        <div class="font-display font-black text-base sm:text-lg text-emerald-300 tabular-nums leading-tight">
                                            {{ formatPoints(state.provisional.total_points) }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Blurred Hidden Leaderboard Teaser -->
                            <div
                                v-if="state.tournament.status !== 'final'"
                                class="rounded-2xl card-esports overflow-hidden"
                            >
                                <div class="px-3.5 py-2 text-center text-[10px] font-extrabold uppercase tracking-[0.16em] text-slate-400 border-b border-slate-800 bg-[#0d1424]">
                                    {{ store.t('hiddenStandingsTitle') }}
                                </div>
                                <div class="p-3 space-y-1.5">
                                    <div class="grid grid-cols-12 text-[10px] font-bold text-slate-500 uppercase px-2.5">
                                        <span class="col-span-2">{{ store.t('colRank') }}</span>
                                        <span class="col-span-5">{{ store.t('colTeam') }}</span>
                                        <span class="col-span-2 text-right">Kills</span>
                                        <span class="col-span-3 text-right">PTS</span>
                                    </div>

                                    <!-- Own Highlighted Row -->
                                    <div class="grid grid-cols-12 items-center px-2.5 py-2.5 rounded-xl bg-cyan-500/12 border border-cyan-400/35 text-xs font-bold text-white">
                                        <span class="col-span-2 text-cyan-300 font-display whitespace-nowrap">#{{ state.provisional.rank }}</span>
                                        <span class="col-span-5 truncate pr-1">{{ state.team.team_name }}</span>
                                        <span class="col-span-2 text-right tabular-nums whitespace-nowrap">{{ state.provisional.total_kills }}</span>
                                        <span class="col-span-3 text-right text-emerald-300 tabular-nums whitespace-nowrap">{{ formatPoints(state.provisional.total_points) }} PTS</span>
                                    </div>

                                    <!-- Blurred Opponent Rows -->
                                    <div
                                        v-for="ghost in 2"
                                        :key="ghost"
                                        aria-hidden="true"
                                        class="grid grid-cols-12 items-center px-2.5 py-2 rounded-xl bg-slate-800/30 text-xs text-slate-400 select-none blur-[5px] pointer-events-none"
                                    >
                                        <span class="col-span-2 whitespace-nowrap">#{{ state.provisional.rank + ghost }}</span>
                                        <span class="col-span-5 truncate">ViperSquad{{ ghost }}</span>
                                        <span class="col-span-2 text-right whitespace-nowrap">27</span>
                                        <span class="col-span-3 text-right whitespace-nowrap">98.2 PTS</span>
                                    </div>
                                </div>
                            </div>

                            <router-link
                                v-else
                                :to="`/t/${slug}/standings`"
                                class="w-full btn-neon rounded-xl py-3.5 px-4 font-extrabold text-xs sm:text-sm uppercase tracking-wider text-[#08101e] flex items-center justify-center gap-2"
                            >
                                <Trophy class="w-4 h-4" />
                                {{ store.t('viewFinalStandings') }}
                            </router-link>
                        </section>
                    </div>

                    <!-- Right Column: Match Reporting, Winner Discord Proof & Team Roster -->
                    <div class="lg:col-span-7 space-y-4">
                        <!-- Match Result Reporting Card (Screen 3 Exact) -->
                        <section class="rounded-2xl card-esports p-4 sm:p-5 space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold uppercase tracking-wider text-white flex items-center gap-1.5 min-w-0 truncate">
                                    <Crosshair class="w-4 h-4 text-cyan-400 shrink-0" />
                                    <span class="truncate">{{ store.t('reportMatchTitle') }} ({{ selectedMatch }}/{{ state.tournament.total_matches }})</span>
                                </h2>
                            </div>

                            <div
                                v-if="!state.can_submit_matches"
                                class="rounded-xl bg-[#0c1220] border border-slate-800 p-3.5 text-xs text-slate-300 flex items-center gap-2.5"
                            >
                                <Lock class="w-4 h-4 text-amber-400 shrink-0" />
                                <span v-if="state.tournament.status === 'open'">{{ store.t('submissionsLockedOpen') }}</span>
                                <span v-else-if="state.tournament.status === 'calculating'">{{ store.t('submissionsLockedCalc') }}</span>
                                <span v-else>{{ store.t('submissionsLockedFinal') }}</span>
                            </div>

                            <template v-else>
                                <!-- Match Selector Pills -->
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="mNum in state.tournament.total_matches"
                                        :key="mNum"
                                        type="button"
                                        @click="selectedMatch = mNum"
                                        :class="[
                                            'px-3 py-1.5 rounded-lg text-xs font-extrabold transition cursor-pointer border',
                                            selectedMatch === mNum
                                                ? 'bg-cyan-400 text-[#08101e] border-cyan-300 shadow-md shadow-cyan-400/20'
                                                : state.matches.some((m) => m.match_number === mNum)
                                                    ? 'bg-emerald-500/15 text-emerald-300 border-emerald-400/45'
                                                    : 'bg-[#0c1220] text-slate-400 border-slate-700/80 hover:text-white'
                                        ]"
                                    >
                                        M{{ mNum }}
                                    </button>
                                </div>

                                <form @submit.prevent="submitMatchResult" class="space-y-3.5">
                                    <div class="grid grid-cols-12 gap-2.5">
                                        <div class="col-span-4 space-y-1">
                                            <label class="block text-xs font-semibold text-slate-400">{{ store.t('killsLabel') }}</label>
                                            <input
                                                v-model.number="matchKills"
                                                type="number"
                                                inputmode="numeric"
                                                min="0"
                                                max="200"
                                                required
                                                class="w-full input-esports rounded-xl px-3 py-2.5 text-base font-display font-extrabold text-center tabular-nums"
                                            />
                                        </div>

                                        <div class="col-span-8 space-y-1 min-w-0">
                                            <label class="block text-xs font-semibold text-slate-400">{{ store.t('placementLabel') }}</label>
                                            <select
                                                v-model.number="matchPlacement"
                                                class="w-full min-w-0 input-esports rounded-xl px-3 py-3 text-xs sm:text-sm font-bold"
                                            >
                                                <option v-for="opt in placementOptions" :key="opt.value" :value="opt.value">
                                                    {{ opt.label }}
                                                </option>
                                            </select>
                                        </div>
                                    </div>

                                    <!-- Live Points Calculation Row -->
                                    <div class="rounded-xl bg-[#0c1220] border border-slate-800 px-3.5 py-2.5 flex items-center justify-between gap-2">
                                        <div class="text-[11px] sm:text-xs font-medium text-slate-400 truncate">
                                            {{ store.t('formulaBreakdown', { kills: matchKills || 0, mult: currentMultiplier, pts: livePreviewPoints }) }}
                                        </div>
                                        <span class="font-display font-extrabold text-sm sm:text-base text-cyan-300 tabular-nums shrink-0">
                                            {{ livePreviewPoints }} PTS
                                        </span>
                                    </div>

                                    <button
                                        type="submit"
                                        :disabled="savingMatch"
                                        class="w-full btn-neon rounded-xl py-3.5 px-4 font-extrabold text-xs sm:text-sm uppercase tracking-wider text-[#08101e] disabled:opacity-50 cursor-pointer"
                                    >
                                        {{ savingMatch
                                            ? store.t('saving')
                                            : existingMatchForSelected
                                                ? store.t('updateMatchBtn', { n: selectedMatch })
                                                : store.t('submitMatchBtn', { n: selectedMatch })
                                        }}
                                    </button>
                                </form>
                            </template>

                            <div v-if="state.matches.length" class="pt-3 border-t border-slate-800 space-y-2">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    {{ store.t('submittedMatchesTitle') }}
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <button
                                        v-for="m in state.matches"
                                        :key="m.match_number"
                                        type="button"
                                        @click="state.can_submit_matches && (selectedMatch = m.match_number)"
                                        class="rounded-xl bg-[#0c1220] border border-slate-800 px-3 py-2 flex items-center justify-between text-xs hover:border-cyan-400/45 transition text-left"
                                    >
                                        <div class="min-w-0 truncate">
                                            <span class="font-display font-extrabold text-white">M{{ m.match_number }}</span>
                                            <span class="text-slate-400 ml-1.5">{{ m.kills }}K • #{{ m.placement }} ({{ m.multiplier }}x)</span>
                                        </div>
                                        <span class="font-extrabold text-emerald-400 tabular-nums shrink-0 ml-2">{{ formatPoints(m.points) }}</span>
                                    </button>
                                </div>
                            </div>
                        </section>

                        <!-- WINNER DISCORD PROOF BUTTON (Screen 3 Bottom Card — Unlocks ONLY when Final & Winner) -->
                        <section
                            v-if="state.is_final_winner"
                            class="rounded-2xl bg-gradient-to-br from-indigo-600/30 via-violet-600/20 to-purple-900/25 border border-indigo-400/65 p-4 sm:p-5 text-center space-y-3 shadow-[0_0_32px_-6px_rgba(99,102,241,0.4)]"
                        >
                            <div class="inline-flex items-center gap-1.5 text-amber-300 font-display font-extrabold text-sm sm:text-base uppercase tracking-wider">
                                🎉 {{ store.t('winnerZoneTitle') }}
                            </div>
                            <p class="text-xs text-indigo-100/90 leading-relaxed">
                                {{ store.t('winnerZoneSubtitle', { rank: state.provisional?.rank, spots: state.tournament.winning_spots }) }}
                            </p>
                            <a
                                v-if="state.discord_proof_url"
                                :href="state.discord_proof_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="w-full inline-flex items-center justify-center gap-2 py-3 px-4 rounded-xl bg-[#5865F2] hover:bg-[#4752C4] text-white font-extrabold text-xs sm:text-sm uppercase tracking-wider shadow-lg shadow-indigo-500/35 transition"
                            >
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M20.317 4.37a19.79 19.79 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.028zM8.02 15.33c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.956-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.956 2.418-2.157 2.418zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.096 2.157 2.42 0 1.333-.946 2.418-2.157 2.418z" />
                                </svg>
                                {{ store.t('submitProofDiscord') }}
                                <ExternalLink class="w-3.5 h-3.5 shrink-0" />
                            </a>
                        </section>

                        <!-- TEAM ROSTER (Editable while Open / Auto-Locked at In Progress) -->
                        <section class="rounded-2xl card-esports p-4 sm:p-5 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold uppercase tracking-wider text-white flex items-center gap-1.5">
                                    <Users class="w-4 h-4 text-cyan-400" />
                                    {{ store.t('rosterTitle') }}
                                </h2>
                                <span
                                    v-if="state.can_edit_roster"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/15 text-emerald-300 border border-emerald-400/40"
                                >
                                    <Unlock class="w-3 h-3" />
                                    {{ store.t('rosterEditableBadge') }}
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-700/60 text-slate-300 border border-slate-600"
                                >
                                    <Lock class="w-3 h-3" />
                                    {{ store.t('rosterLockedBadge') }}
                                </span>
                            </div>

                            <p class="text-xs text-slate-400 leading-relaxed">
                                {{ state.can_edit_roster ? store.t('rosterEditHint') : store.t('rosterLockedHint') }}
                            </p>

                            <form @submit.prevent="saveRoster" class="space-y-3">
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-bold text-slate-400">{{ store.t('teamName') }}</label>
                                    <input
                                        v-model="editTeamName"
                                        @input="rosterDirty = true"
                                        :disabled="!state.can_edit_roster"
                                        type="text"
                                        required
                                        class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm disabled:opacity-60 disabled:cursor-not-allowed"
                                    />
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div
                                        v-for="(_, idx) in editPlayerIds"
                                        :key="idx"
                                        class="space-y-1"
                                    >
                                        <label class="block text-[11px] font-bold text-slate-400">
                                            {{ idx === 0 ? store.t('captainId') : store.t('teammateId', { n: idx + 1 }) }}
                                        </label>
                                        <input
                                            v-model="editPlayerIds[idx]"
                                            @input="rosterDirty = true"
                                            :disabled="!state.can_edit_roster"
                                            type="text"
                                            required
                                            class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm font-mono disabled:opacity-60 disabled:cursor-not-allowed"
                                        />
                                    </div>
                                </div>

                                <button
                                    v-if="state.can_edit_roster"
                                    type="submit"
                                    :disabled="savingRoster"
                                    class="w-full py-3 px-4 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/50 text-emerald-200 font-extrabold text-xs uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                                >
                                    {{ savingRoster ? store.t('saving') : store.t('saveRoster') }}
                                </button>
                            </form>
                        </section>
                    </div>
                </div>
            </template>
        </main>

        <RulesModal :tournament="showRules ? state?.tournament : null" @close="showRules = false" />
    </div>
</template>
