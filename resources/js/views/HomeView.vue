<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { api } from '@/services/api';
import { useAppStore } from '@/stores/app';
import TopBar from '@/components/TopBar.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import CountdownTimer from '@/components/CountdownTimer.vue';
import SocialIcons from '@/components/SocialIcons.vue';
import RulesModal from '@/components/RulesModal.vue';
import { BadgeCheck, Trophy, FileText, KeyRound, ChevronRight } from 'lucide-vue-next';

const store = useAppStore();
const boot = window.__INITIAL_HOME__?.tournaments ? window.__INITIAL_HOME__ : null;
if (boot) {
    store.creatorProfile = boot.profile;
    store.syncServerTime(boot.server_time);
    delete window.__INITIAL_HOME__;
}

const loading = ref(!boot);
const profile = ref(boot?.profile || store.creatorProfile || null);
const tournaments = ref(boot?.tournaments || []);
const rulesTournament = ref(null);
let homePollTimer = null;

const activeTournaments = computed(() =>
    tournaments.value.filter((t) => t.status !== 'final')
);

const pastTournaments = computed(() =>
    tournaments.value.filter((t) => t.status === 'final')
);

const bioText = computed(() => {
    if (!profile.value) return '';
    return store.lang === 'es'
        ? (profile.value.bio_es || profile.value.bio_en || '')
        : (profile.value.bio_en || profile.value.bio_es || '');
});

const avatarSrc = computed(() => profile.value?.avatar_url || '/images/creator-dp.png');

function slotPercentage(t) {
    if (!t.max_slots) return 0;
    return Math.min(100, Math.round(((t.registered_teams_count || 0) / t.max_slots) * 100));
}

async function fetchHome(silent = false) {
    if (!silent) loading.value = true;
    try {
        const { data } = await api.get('/home');
        store.syncServerTime(data.server_time);
        const nextTournaments = data.tournaments || [];

        if (silent && tournaments.value.length) {
            const prevById = new Map(tournaments.value.map((t) => [t.id, t]));
            const statusText = {
                open: 'OPEN',
                in_progress: 'IN PROGRESS',
                calculating: 'CALCULATING',
                final: 'FINAL',
            };
            let notified = false;

            for (const nt of nextTournaments) {
                const prev = prevById.get(nt.id);
                if (!prev) {
                    store.showToast(
                        `New tournament available: "${nt.title}"!`,
                        'success',
                        'New Tournament'
                    );
                    notified = true;
                    break;
                }
                if (prev.status !== nt.status) {
                    store.showToast(
                        `"${nt.title}" is now ${statusText[nt.status] || nt.status.toUpperCase()}`,
                        'success',
                        'Live Status Update'
                    );
                    notified = true;
                    break;
                }
            }

            if (!notified && tournaments.value.length > nextTournaments.length) {
                store.showToast(
                    'Tournament list updated live.',
                    'success',
                    'Live Update'
                );
            }
        }

        profile.value = data.profile;
        store.creatorProfile = data.profile;
        tournaments.value = nextTournaments;
        if (rulesTournament.value) {
            const updated = tournaments.value.find((t) => t.id === rulesTournament.value.id);
            if (updated) rulesTournament.value = updated;
        }
    } catch {
        if (!silent) {
            store.showToast('Failed to load tournaments.', 'error');
        }
    } finally {
        if (!silent) loading.value = false;
    }
}

onMounted(() => {
    if (!boot) {
        fetchHome(false);
    }
    homePollTimer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            fetchHome(true);
        }
    }, 5000);
});

onUnmounted(() => {
    if (homePollTimer) clearInterval(homePollTimer);
});
</script>

<template>
    <div class="min-h-screen pb-14">
        <TopBar
            :brand-name="profile?.brand_name || 'LIVEARENA'"
            :brand-subtitle="profile?.brand_subtitle || 'TOURNAMENTS'"
        />

        <!-- Mobile: Exact Mockup Screen 1 Single-Column | Desktop (lg): Clean 2-Column Hub -->
        <main class="max-w-lg lg:max-w-6xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
                <!-- Creator Profile Section (Screen 1 Hero) -->
                <aside class="lg:col-span-4 lg:sticky lg:top-24">
                    <section class="text-center lg:rounded-2xl lg:card-esports lg:p-7 space-y-2.5">
                        <div class="inline-block">
                            <div class="w-24 h-24 rounded-full p-[3px] avatar-neon-ring">
                                <div class="w-full h-full rounded-full overflow-hidden bg-[#0e1526] flex items-center justify-center">
                                    <img
                                        v-if="profile || !loading"
                                        :src="avatarSrc"
                                        :alt="profile?.display_name || profile?.brand_name || 'Creator Avatar'"
                                        width="96"
                                        height="96"
                                        fetchpriority="high"
                                        decoding="async"
                                        class="w-full h-full object-cover"
                                    />
                                </div>
                            </div>
                        </div>

                        <div class="pt-0.5">
                            <div class="flex items-center justify-center gap-1.5">
                                <h1 class="font-display text-xl sm:text-2xl font-extrabold text-white tracking-tight">
                                    {{ profile?.handle || '@livearena' }}
                                </h1>
                                <BadgeCheck
                                    v-if="profile?.verified_badge !== false"
                                    class="w-5 h-5 text-sky-400 fill-sky-500/25 shrink-0"
                                />
                            </div>
                        </div>

                        <!-- Minimal Monochrome Brand Social Icons Row (Fixed min-height prevents CLS) -->
                        <div class="min-h-[36px] flex items-center justify-center">
                            <SocialIcons :links="profile?.social_links || {}" />
                        </div>

                        <p v-if="bioText" class="text-xs sm:text-sm text-slate-400 max-w-xs mx-auto leading-relaxed pt-0.5">
                            {{ bioText }}
                        </p>
                    </section>
                </aside>

                <!-- Main Feed: Active & Past Tournaments -->
                <div class="lg:col-span-8 space-y-6">
                    <!-- Loading Skeleton -->
                    <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div v-for="i in 2" :key="i" class="h-72 rounded-2xl card-esports animate-pulse" />
                    </div>

                    <!-- Active Tournaments -->
                    <section v-else class="space-y-4">
                        <div v-if="!activeTournaments.length" class="rounded-2xl card-esports p-8 text-center text-slate-400 text-sm">
                            {{ store.t('noTournaments') }}
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-5">
                            <article
                                v-for="(t, idx) in activeTournaments"
                                :key="t.id"
                                class="rounded-2xl card-esports-glow overflow-hidden flex flex-col justify-between"
                            >
                                <div>
                                    <!-- Optional Custom Tournament Banner -->
                                    <div v-if="t.banner_url" class="relative h-40 w-full overflow-hidden bg-[#0e1526]">
                                        <img
                                            :src="t.banner_url"
                                            :alt="store.tTitle(t)"
                                            width="640"
                                            height="360"
                                            :loading="idx === 0 ? 'eager' : 'lazy'"
                                            :fetchpriority="idx === 0 ? 'high' : 'auto'"
                                            decoding="async"
                                            class="w-full h-full object-cover"
                                        />
                                        <div class="absolute inset-0 bg-gradient-to-t from-[#151d2f] via-[#151d2f]/30 to-transparent" />
                                    </div>

                                    <div class="p-4 sm:p-5 space-y-3.5">
                                        <!-- Top Row: Live/Status Pill + Game Label + Rules -->
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <StatusBadge :status="t.status" size="md" />
                                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 truncate">
                                                    {{ t.game_label }}
                                                </span>
                                            </div>

                                            <button
                                                v-if="store.tDesc(t)"
                                                type="button"
                                                @click="rulesTournament = t"
                                                class="inline-flex items-center gap-1 text-[11px] font-bold text-cyan-300 hover:text-cyan-200 cursor-pointer shrink-0"
                                            >
                                                <FileText class="w-3.5 h-3.5" />
                                                {{ store.t('viewRules') }}
                                            </button>
                                        </div>

                                        <!-- Title & Metadata -->
                                        <div class="space-y-1">
                                            <h2 class="font-display text-lg sm:text-xl font-extrabold uppercase text-white leading-snug tracking-tight">
                                                {{ store.tTitle(t) }}
                                            </h2>
                                            <p class="text-xs sm:text-[13px] text-slate-400 leading-snug">
                                                {{ store.lang === 'es' ? 'Modalidad' : 'Mode' }}: {{ store.t(`modeLabels.${t.mode}`) }} • {{ t.total_matches }} {{ store.t('matchesUnit') }} • {{ store.t('topWinners', { n: t.winning_spots }) }}
                                            </p>
                                        </div>

                                        <!-- Prize Highlight -->
                                        <div v-if="t.prize_pool" class="text-base sm:text-lg font-extrabold text-emerald-400 tracking-tight">
                                            {{ store.t('prize') }}: {{ t.prize_pool }}
                                        </div>

                                        <!-- Sleek Centered Countdown Box (Screen 1 Exact) -->
                                        <CountdownTimer :starts-at="t.starts_at" :status="t.status" />

                                        <!-- Slots & Glowing Progress Bar -->
                                        <div class="space-y-1.5 pt-0.5">
                                            <div class="flex items-center justify-between text-xs">
                                                <span class="text-slate-400 font-medium">
                                                    {{ store.t('spotsUnit') }}:
                                                    <strong class="text-white font-bold tabular-nums ml-0.5">
                                                        {{ t.registered_teams_count || 0 }}<template v-if="t.max_slots">/{{ t.max_slots }}</template>
                                                    </strong>
                                                </span>
                                                <span v-if="t.max_slots" class="text-[11px] font-semibold text-slate-400 tabular-nums">
                                                    {{ slotPercentage(t) }}%
                                                </span>
                                            </div>
                                            <div v-if="t.max_slots" class="h-1.5 rounded-full bg-slate-800/90 overflow-hidden">
                                                <div
                                                    class="h-full rounded-full bg-gradient-to-r from-violet-500 via-indigo-400 to-cyan-400 transition-all duration-500"
                                                    :style="{ width: `${slotPercentage(t)}%` }"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Primary CTA Button -->
                                <div class="px-4 sm:px-5 pb-4 sm:pb-5">
                                    <router-link
                                        v-if="store.hasCaptainSession(t.slug)"
                                        :to="`/t/${t.slug}/room`"
                                        class="w-full btn-neon rounded-xl py-3.5 px-4 text-center font-extrabold text-xs sm:text-sm tracking-wider text-[#08101e] uppercase flex items-center justify-center gap-1.5"
                                    >
                                        {{ store.t('enterCaptainRoom') }}
                                        <ChevronRight class="w-4 h-4" />
                                    </router-link>

                                    <router-link
                                        v-else-if="t.status === 'open'"
                                        :to="`/t/${t.slug}/register`"
                                        class="w-full btn-neon rounded-xl py-3.5 px-4 text-center font-extrabold text-xs sm:text-sm tracking-wider text-[#08101e] uppercase block"
                                    >
                                        {{ store.t('registerWithCoupon') }}
                                    </router-link>

                                    <router-link
                                        v-else
                                        :to="`/t/${t.slug}/register?mode=recover`"
                                        class="w-full rounded-xl py-3.5 px-4 text-center font-extrabold text-xs sm:text-sm tracking-wider text-cyan-200 bg-cyan-500/15 border border-cyan-400/40 hover:bg-cyan-500/25 transition uppercase flex items-center justify-center gap-2"
                                    >
                                        <KeyRound class="w-4 h-4" />
                                        {{ store.t('recoverSession') }}
                                    </router-link>

                                    <p v-if="t.status === 'calculating'" class="mt-2 text-center text-xs text-amber-300 font-medium">
                                        {{ store.t('calculatingHint') }}
                                    </p>
                                </div>
                            </article>
                        </div>
                    </section>

                    <!-- Past / Final Tournaments -->
                    <section v-if="!loading && pastTournaments.length" class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-[11px] font-extrabold uppercase tracking-[0.18em] text-slate-400">
                                {{ store.t('pastTournaments') }}
                            </h2>
                            <span class="text-xs font-semibold text-slate-500">{{ pastTournaments.length }}</span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                            <article
                                v-for="t in pastTournaments"
                                :key="t.id"
                                class="rounded-2xl card-esports p-4 flex flex-col justify-between gap-3.5"
                            >
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-2">
                                        <StatusBadge :status="t.status" />
                                        <span class="text-xs text-slate-400 truncate">
                                            {{ store.t(`modeLabels.${t.mode}`) }} • {{ t.total_matches }} {{ store.t('matchesUnit') }}
                                        </span>
                                    </div>
                                    <h3 class="font-display font-bold text-sm sm:text-base text-white leading-snug">{{ store.tTitle(t) }}</h3>
                                    <div v-if="t.prize_pool" class="text-xs sm:text-sm font-bold text-emerald-400">{{ t.prize_pool }}</div>
                                </div>

                                <router-link
                                    :to="`/t/${t.slug}/standings`"
                                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-amber-400/15 border border-amber-400/40 text-amber-300 hover:bg-amber-400/25 text-xs font-extrabold uppercase tracking-wider transition"
                                >
                                    <Trophy class="w-4 h-4" />
                                    {{ store.t('viewFinalStandings') }}
                                </router-link>
                            </article>
                        </div>
                    </section>
                </div>
            </div>
        </main>

        <RulesModal :tournament="rulesTournament" @close="rulesTournament = null" />
    </div>
</template>
