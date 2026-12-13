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
    ShieldAlert, FileText, LogOut, ExternalLink, RefreshCw, Users, Crosshair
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

// Roster Editing State (Client Req #1: Editable while Open, auto-locks at In Progress)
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
    return Array.from({ length: 10 }, (_, i) => {
        const place = i + 1;
        const mult = MULTIPLIERS[place].toFixed(1);
        return {
            value: place,
            label: place === 10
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
        state.value = data;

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
        store.showToast(store.lang === 'es' ? `Código copiado: ${state.value.lobby_code}` : `Lobby code copied: ${state.value.lobby_code}`);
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
        store.showToast(store.t('rosterSaved'));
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
                placement: Number(matchPlacement.value) || 10,
            },
            { headers: captainHeaders(slug.value) }
        );
        store.showToast(store.t('matchSubmitted', { n: selectedMatch.value }));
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
    pollTimer = setInterval(() => fetchLiveState(true), 5000);
});

onUnmounted(() => {
    if (pollTimer) clearInterval(pollTimer);
});
</script>

<template>
    <div class="min-h-screen pb-16">
        <TopBar />

        <!-- Mobile: Single column (Mockup Screen 3) | Desktop (lg): Clean 2-column Live Dashboard -->
        <main class="max-w-lg lg:max-w-6xl mx-auto px-4 sm:px-6 pt-6 space-y-6">
            <div class="flex items-center justify-between">
                <router-link
                    to="/"
                    class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-slate-400 hover:text-cyan-300 transition"
                >
                    <ArrowLeft class="w-4 h-4" />
                    {{ store.t('back') }}
                </router-link>

                <div class="flex items-center gap-2">
                    <button
                        v-if="state?.tournament?.description"
                        type="button"
                        @click="showRules = true"
                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-800/80 border border-slate-700 text-xs font-bold text-cyan-300 hover:bg-slate-800 cursor-pointer"
                    >
                        <FileText class="w-3.5 h-3.5" />
                        {{ store.t('viewRules') }}
                    </button>
                    <button
                        type="button"
                        @click="signOutSession"
                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-800/70 border border-slate-700/80 text-xs font-semibold text-slate-400 hover:text-rose-300 cursor-pointer"
                    >
                        <LogOut class="w-3.5 h-3.5" />
                        {{ store.t('switchDeviceLogout') }}
                    </button>
                </div>
            </div>

            <div v-if="loading" class="space-y-4">
                <div class="h-36 rounded-2xl card-esports animate-pulse" />
                <div class="h-52 rounded-2xl card-esports animate-pulse" />
            </div>

            <!-- CLIENT REQ #3: IMMEDIATE KICKED / DISQUALIFIED BLOCKED SCREEN -->
            <section
                v-else-if="state?.is_kicked"
                class="rounded-3xl bg-rose-950/40 border-2 border-rose-500/65 p-8 text-center space-y-4 shadow-[0_0_50px_rgba(244,63,94,0.25)]"
            >
                <div class="w-16 h-16 mx-auto rounded-2xl bg-rose-500/20 border border-rose-400/50 flex items-center justify-center">
                    <ShieldAlert class="w-9 h-9 text-rose-400" />
                </div>
                <div class="space-y-2">
                    <h1 class="font-display font-extrabold text-xl text-rose-300 tracking-wide">
                        {{ store.t('kickedTitle') }}
                    </h1>
                    <p class="text-sm text-rose-100/85 leading-relaxed max-w-md mx-auto">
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

            <!-- ACTIVE CAPTAIN ROOM -->
            <template v-else-if="state">
                <!-- Tournament Hero Header + 4-Step Phase Progress Stepper -->
                <section class="rounded-3xl card-esports-glow p-5 space-y-4">
                    <div class="text-center space-y-2">
                        <div class="flex items-center justify-center gap-2">
                            <StatusBadge :status="state.tournament.status" size="md" />
                            <span
                                v-if="state.tournament.status === 'in_progress'"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-500/20 border border-rose-400/50 text-rose-300 text-[11px] font-extrabold uppercase tracking-wider"
                            >
                                ● {{ store.t('liveBadge') }}
                            </span>
                        </div>
                        <h1 class="font-display font-black text-lg sm:text-xl text-white tracking-wide">
                            {{ state.tournament.title }}
                        </h1>
                        <p class="text-xs text-slate-300 font-semibold">
                            <span class="text-cyan-300">{{ state.team.team_name }}</span> •
                            {{ store.t('matchProgress', { done: state.matches.length, total: state.tournament.total_matches }) }}
                        </p>
                    </div>

                    <!-- Visual 4-Step Tournament Phase Stepper -->
                    <div class="grid grid-cols-4 gap-1.5 pt-1">
                        <div
                            v-for="(step, idx) in phaseSteps"
                            :key="step.key"
                            class="rounded-xl px-2 py-2 text-center border transition"
                            :class="
                                idx === currentPhaseIndex
                                    ? 'bg-cyan-500/20 border-cyan-400/60 text-cyan-200 shadow-[0_0_15px_rgba(34,211,238,0.2)]'
                                    : idx < currentPhaseIndex
                                        ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300/80'
                                        : 'bg-[#0a0f1d] border-slate-800 text-slate-500'
                            "
                        >
                            <div class="font-display font-extrabold text-[11px]">{{ step.num }}</div>
                            <div class="text-[9px] sm:text-[10px] font-bold uppercase tracking-wider truncate mt-0.5">
                                {{ step.label }}
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Desktop 2-Column Split / Mobile Stacked -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <!-- Left Column: Lobby Code, Winner Proof & Provisional Rank -->
                    <div class="lg:col-span-5 space-y-5">
                        <!-- Tactical Private Live Lobby Code Keycard -->
                <section class="rounded-2xl bg-gradient-to-r from-[#131d38] via-[#10182e] to-[#112438] border border-cyan-400/45 p-4 sm:p-5 space-y-2.5 shadow-[0_0_30px_-10px_rgba(34,211,238,0.3)]">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-extrabold uppercase tracking-wider">
                        <span class="flex items-center gap-1.5 text-amber-300">
                            <KeyRound class="w-4 h-4" />
                            {{ store.t('lobbyCodeLabel') }}
                        </span>
                        <span class="inline-flex items-center gap-1 text-[10px] text-cyan-300/90 bg-cyan-500/10 border border-cyan-400/25 px-2.5 py-0.5 rounded-full">
                            <RefreshCw class="w-3 h-3" />
                            {{ store.t('lobbyAutoSync') }}
                        </span>
                    </div>

                    <div v-if="state.tournament.status === 'in_progress'" class="flex items-center justify-between gap-3 pt-1">
                        <div
                            v-if="state.lobby_code"
                            class="font-display font-black text-2xl sm:text-3xl tracking-[0.16em] text-white select-all drop-shadow-[0_0_12px_rgba(34,211,238,0.4)]"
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
                            class="shrink-0 inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-cyan-400 hover:bg-cyan-300 text-slate-950 text-xs font-extrabold tracking-wider cursor-pointer transition shadow-lg shadow-cyan-400/20"
                        >
                            <Check v-if="copiedLobby" class="w-4 h-4" />
                            <Copy v-else class="w-4 h-4" />
                            {{ copiedLobby ? store.t('copied') : store.t('copy') }}
                        </button>
                    </div>
                    <p v-else class="text-xs text-slate-400 pt-0.5">
                        {{ store.t('lobbyPending') }}
                    </p>
                </section>

                <!-- WINNER DISCORD PROOF BUTTON (Unlocks ONLY when Final & inside winning spots) -->
                <section
                    v-if="state.is_final_winner"
                    class="rounded-3xl bg-gradient-to-br from-indigo-600/35 via-violet-600/25 to-cyan-500/20 border-2 border-indigo-400/75 p-5 text-center space-y-3 shadow-[0_0_40px_rgba(99,102,241,0.38)]"
                >
                    <div class="inline-flex items-center gap-1.5 text-amber-300 font-display font-black text-base uppercase tracking-wider">
                        <Trophy class="w-5 h-5" />
                        {{ store.t('winnerZoneTitle') }}
                    </div>
                    <p class="text-xs sm:text-sm text-indigo-100 leading-relaxed">
                        {{ store.t('winnerZoneSubtitle', { rank: state.provisional?.rank, spots: state.tournament.winning_spots }) }}
                    </p>
                    <a
                        v-if="state.discord_proof_url"
                        :href="state.discord_proof_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="w-full inline-flex items-center justify-center gap-2 py-3.5 px-5 rounded-xl bg-[#5865F2] hover:bg-[#4752C4] text-white font-extrabold text-xs sm:text-sm uppercase tracking-wider shadow-xl shadow-indigo-500/40 transition"
                    >
                        {{ store.t('submitProofDiscord') }}
                        <ExternalLink class="w-4 h-4" />
                    </a>
                </section>

                <!-- Private Provisional Rank + Blurred Hidden Standings Teaser -->
                <section v-if="state.provisional" class="rounded-2xl card-esports p-5 space-y-4">
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-4 bg-[#0a101f] border border-slate-800 rounded-2xl p-4">
                        <div class="text-center sm:text-left">
                            <div class="text-[10px] font-extrabold uppercase tracking-[0.2em] text-slate-400">
                                {{ store.t('provisionalRankTitle') }}
                            </div>
                            <div class="font-display font-black text-3xl text-transparent bg-gradient-to-r from-cyan-300 to-violet-300 bg-clip-text tracking-wider mt-0.5">
                                {{ store.t('placeFormat', { rank: state.provisional.rank }) }}
                            </div>
                            <div
                                v-if="state.provisional.is_winner"
                                class="inline-flex items-center gap-1 text-xs font-extrabold text-emerald-400 mt-0.5"
                            >
                                🏆 {{ store.t('inPrizeZone') }}
                            </div>
                            <div v-else class="text-xs text-slate-400 mt-0.5">
                                {{ store.t('outsidePrizeZone', { n: state.tournament.winning_spots }) }}
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 w-full sm:w-auto">
                            <div class="rounded-xl bg-[#121c33] border border-slate-700/70 px-4 py-2.5 text-center">
                                <div class="text-[10px] font-bold uppercase text-slate-400">Kills</div>
                                <div class="font-display font-black text-xl text-white tabular-nums">{{ state.provisional.total_kills }}</div>
                            </div>
                            <div class="rounded-xl bg-[#121c33] border border-emerald-400/35 px-4 py-2.5 text-center">
                                <div class="text-[10px] font-bold uppercase text-emerald-300">{{ store.t('colPoints') }}</div>
                                <div class="font-display font-black text-xl text-emerald-300 tabular-nums">{{ formatPoints(state.provisional.total_points) }}</div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="state.tournament.status !== 'final'"
                        class="rounded-xl bg-[#0a101f] border border-slate-800 overflow-hidden"
                    >
                        <div class="px-3.5 py-2 text-center text-[10px] font-extrabold uppercase tracking-[0.18em] text-slate-400 border-b border-slate-800 bg-slate-900/60">
                            🔒 {{ store.t('hiddenStandingsTitle') }}
                        </div>
                        <div class="p-3 space-y-2 text-xs">
                            <div class="grid grid-cols-12 text-[10px] font-bold text-slate-500 uppercase px-2">
                                <span class="col-span-2">{{ store.t('colRank') }}</span>
                                <span class="col-span-5">{{ store.t('colTeam') }}</span>
                                <span class="col-span-2 text-right">Kills</span>
                                <span class="col-span-3 text-right">{{ store.t('colPoints') }}</span>
                            </div>

                            <div class="grid grid-cols-12 items-center px-3 py-2.5 rounded-xl bg-cyan-500/15 border border-cyan-400/40 font-bold text-white">
                                <span class="col-span-2 text-cyan-300 font-display">#{{ state.provisional.rank }}</span>
                                <span class="col-span-5 truncate">{{ state.team.team_name }}</span>
                                <span class="col-span-2 text-right tabular-nums">{{ state.provisional.total_kills }}</span>
                                <span class="col-span-3 text-right text-emerald-300 tabular-nums">{{ formatPoints(state.provisional.total_points) }} PTS</span>
                            </div>

                            <div
                                v-for="ghost in 2"
                                :key="ghost"
                                aria-hidden="true"
                                class="grid grid-cols-12 items-center px-3 py-2 rounded-xl bg-slate-800/40 text-slate-400 select-none blur-[5px] pointer-events-none"
                            >
                                <span class="col-span-2">#{{ state.provisional.rank + ghost }}</span>
                                <span class="col-span-5">HiddenSquad{{ ghost }}</span>
                                <span class="col-span-2 text-right">24</span>
                                <span class="col-span-3 text-right">84.0 PTS</span>
                            </div>
                        </div>
                    </div>

                    <router-link
                        v-else
                        :to="`/t/${slug}/standings`"
                        class="w-full btn-neon rounded-xl py-3.5 px-4 font-extrabold text-xs uppercase tracking-wider text-slate-950 flex items-center justify-center gap-2"
                    >
                        <Trophy class="w-4 h-4" />
                        {{ store.t('viewFinalStandings') }}
                    </router-link>
                </section>
                    </div>

                    <!-- Right Column: Match Reporting & Team Roster -->
                    <div class="lg:col-span-7 space-y-5">
                <!-- Match Result Reporting Card -->
                <section class="rounded-2xl card-esports p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-xs font-extrabold uppercase tracking-[0.16em] text-white flex items-center gap-1.5">
                            <Crosshair class="w-4 h-4 text-cyan-400" />
                            {{ store.t('reportMatchTitle') }}
                        </h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-cyan-500/15 border border-cyan-400/35 text-[11px] font-extrabold text-cyan-300">
                            {{ store.t('matchUnit') }} {{ selectedMatch }}/{{ state.tournament.total_matches }}
                        </span>
                    </div>

                    <div
                        v-if="!state.can_submit_matches"
                        class="rounded-xl bg-[#0a101f] border border-slate-700/80 p-4 text-xs text-slate-300 flex items-center gap-2.5"
                    >
                        <Lock class="w-4 h-4 text-amber-400 shrink-0" />
                        <span v-if="state.tournament.status === 'open'">{{ store.t('submissionsLockedOpen') }}</span>
                        <span v-else-if="state.tournament.status === 'calculating'">{{ store.t('submissionsLockedCalc') }}</span>
                        <span v-else>{{ store.t('submissionsLockedFinal') }}</span>
                    </div>

                    <template v-else>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="mNum in state.tournament.total_matches"
                                :key="mNum"
                                type="button"
                                @click="selectedMatch = mNum"
                                :class="[
                                    'px-3.5 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer border',
                                    selectedMatch === mNum
                                        ? 'bg-cyan-400 text-slate-950 border-cyan-300 shadow-lg shadow-cyan-400/20'
                                        : state.matches.some((m) => m.match_number === mNum)
                                            ? 'bg-emerald-500/15 text-emerald-300 border-emerald-400/45'
                                            : 'bg-[#0a101f] text-slate-400 border-slate-700 hover:text-white'
                                ]"
                            >
                                M{{ mNum }}
                            </button>
                        </div>

                        <form @submit.prevent="submitMatchResult" class="space-y-4">
                            <div class="grid grid-cols-12 gap-3">
                                <div class="col-span-4 space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-300">{{ store.t('killsLabel') }}</label>
                                    <input
                                        v-model.number="matchKills"
                                        type="number"
                                        min="0"
                                        max="200"
                                        required
                                        class="w-full input-esports rounded-xl px-3.5 py-3 text-lg font-display font-extrabold text-center tabular-nums"
                                    />
                                </div>

                                <div class="col-span-8 space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-300">{{ store.t('placementLabel') }}</label>
                                    <select
                                        v-model.number="matchPlacement"
                                        class="w-full input-esports rounded-xl px-3.5 py-3.5 text-sm font-bold"
                                    >
                                        <option v-for="opt in placementOptions" :key="opt.value" :value="opt.value">
                                            {{ opt.label }}
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <!-- Visual Live Formula Breakdown -->
                            <div class="rounded-xl bg-gradient-to-r from-[#0a101f] to-[#111c33] border border-cyan-400/30 px-4 py-3 flex items-center justify-between gap-2">
                                <div class="text-xs font-semibold text-slate-300">
                                    {{ store.t('formulaBreakdown', { kills: matchKills || 0, mult: currentMultiplier, pts: livePreviewPoints }) }}
                                </div>
                                <span class="font-display font-black text-lg text-cyan-300 tabular-nums shrink-0">
                                    {{ livePreviewPoints }} PTS
                                </span>
                            </div>

                            <button
                                type="submit"
                                :disabled="savingMatch"
                                class="w-full btn-neon rounded-xl py-3.5 px-4 font-extrabold text-xs sm:text-sm uppercase tracking-wider text-slate-950 disabled:opacity-50 cursor-pointer"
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
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                            {{ store.t('submittedMatchesTitle') }}
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <button
                                v-for="m in state.matches"
                                :key="m.match_number"
                                type="button"
                                @click="state.can_submit_matches && (selectedMatch = m.match_number)"
                                class="rounded-xl bg-[#0a101f] border border-slate-800 px-3.5 py-2.5 flex items-center justify-between text-xs hover:border-cyan-400/45 transition text-left"
                            >
                                <div>
                                    <span class="font-display font-extrabold text-white">M{{ m.match_number }}</span>
                                    <span class="text-slate-400 ml-2">{{ m.kills }}K • #{{ m.placement }} ({{ m.multiplier }}x)</span>
                                </div>
                                <span class="font-extrabold text-emerald-400 tabular-nums">{{ formatPoints(m.points) }}</span>
                            </button>
                        </div>
                    </div>
                </section>

                <!-- CLIENT REQ #1: EDITABLE TEAMMATE IDs WHILE OPEN / AUTO-LOCKED AT IN PROGRESS -->
                <section class="rounded-2xl card-esports p-5 space-y-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-xs font-extrabold uppercase tracking-[0.16em] text-white flex items-center gap-1.5">
                            <Users class="w-4 h-4 text-cyan-400" />
                            {{ store.t('rosterTitle') }}
                        </h2>
                        <span
                            v-if="state.can_edit_roster"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-emerald-500/15 text-emerald-300 border border-emerald-400/40"
                        >
                            <Unlock class="w-3 h-3" />
                            {{ store.t('rosterEditableBadge') }}
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-slate-700/60 text-slate-300 border border-slate-600"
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

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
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
