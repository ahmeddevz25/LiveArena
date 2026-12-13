<script setup>
import { ref, computed, onMounted } from 'vue';
import { api } from '@/services/api';
import { useAppStore } from '@/stores/app';
import TopBar from '@/components/TopBar.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import CountdownTimer from '@/components/CountdownTimer.vue';
import SocialIcons from '@/components/SocialIcons.vue';
import RulesModal from '@/components/RulesModal.vue';
import { BadgeCheck, Trophy, Users, FileText, KeyRound, ChevronRight } from 'lucide-vue-next';

const store = useAppStore();
const loading = ref(true);
const profile = ref(null);
const tournaments = ref([]);
const rulesTournament = ref(null);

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

function slotPercentage(t) {
    if (!t.max_slots) return 0;
    return Math.min(100, Math.round(((t.registered_teams_count || 0) / t.max_slots) * 100));
}

async function fetchHome() {
    loading.value = true;
    try {
        const { data } = await api.get('/home');
        profile.value = data.profile;
        store.creatorProfile = data.profile;
        tournaments.value = data.tournaments || [];
    } catch {
        store.showToast('Failed to load tournaments.', 'error');
    } finally {
        loading.value = false;
    }
}

onMounted(fetchHome);
</script>

<template>
    <div class="min-h-screen pb-16">
        <TopBar
            :brand-name="profile?.brand_name || 'LIVEARENA'"
            :brand-subtitle="profile?.brand_subtitle || 'TOURNAMENTS'"
        />

        <!-- Mobile: Centered single column (Mockup Screen 1) | Desktop (lg): Clean 2-column Hub -->
        <main class="max-w-lg lg:max-w-6xl mx-auto px-4 sm:px-6 pt-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                <!-- Left Column on Desktop / Top Section on Mobile: Creator Profile -->
                <aside class="lg:col-span-4 lg:sticky lg:top-24">
                    <section class="text-center lg:rounded-2xl lg:card-esports lg:p-7 space-y-4">
                        <div class="inline-block">
                            <div class="w-24 h-24 rounded-full p-[3px] bg-gradient-to-tr from-violet-500 via-indigo-400 to-cyan-400 shadow-lg shadow-indigo-500/25">
                                <div class="w-full h-full rounded-full overflow-hidden bg-[#141b2b] flex items-center justify-center">
                                    <img
                                        v-if="profile?.avatar_url"
                                        :src="profile.avatar_url"
                                        :alt="profile.display_name"
                                        class="w-full h-full object-cover"
                                    />
                                    <span v-else class="font-display font-extrabold text-2xl text-cyan-300">
                                        {{ (profile?.brand_name || 'LA').slice(0, 2) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div>
                            <div class="flex items-center justify-center gap-1.5">
                                <h1 class="font-display text-2xl font-extrabold text-white">
                                    {{ profile?.handle || '@livearena' }}
                                </h1>
                                <BadgeCheck
                                    v-if="profile?.verified_badge !== false"
                                    class="w-5 h-5 text-sky-400 fill-sky-400/20"
                                />
                            </div>
                            <p v-if="bioText" class="mt-2 text-sm text-slate-400 max-w-sm mx-auto leading-relaxed">
                                {{ bioText }}
                            </p>
                        </div>

                        <SocialIcons :links="profile?.social_links || {}" />
                    </section>
                </aside>

                <!-- Right Column on Desktop / Main Feed on Mobile: Active & Past Tournaments -->
                <div class="lg:col-span-8 space-y-8">
                    <!-- Loading Skeleton -->
                    <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div v-for="i in 2" :key="i" class="h-72 rounded-2xl card-esports animate-pulse" />
                    </div>

                    <!-- Active Tournaments -->
                    <section v-else class="space-y-4">
                        <div class="flex items-center justify-between">
                            <h2 class="text-xs font-bold uppercase tracking-widest text-slate-400">
                                {{ store.t('activeTournaments') }}
                            </h2>
                            <span class="text-xs font-semibold text-slate-500">{{ activeTournaments.length }}</span>
                        </div>

                        <div v-if="!activeTournaments.length" class="rounded-2xl card-esports p-8 text-center text-slate-400 text-sm">
                            {{ store.t('noTournaments') }}
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <article
                                v-for="t in activeTournaments"
                                :key="t.id"
                                class="rounded-2xl card-esports-glow overflow-hidden flex flex-col justify-between"
                            >
                                <div>
                                    <!-- Optional Custom Tournament Banner -->
                                    <div v-if="t.banner_url" class="relative h-44 w-full overflow-hidden">
                                        <img :src="t.banner_url" :alt="t.title" class="w-full h-full object-cover" />
                                        <div class="absolute inset-0 bg-gradient-to-t from-[#151d2f] via-[#151d2f]/30 to-transparent" />
                                    </div>

                                    <div class="p-6 space-y-4">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <StatusBadge :status="t.status" size="md" />
                                                <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                                                    {{ t.game_label }}
                                                </span>
                                            </div>

                                            <button
                                                v-if="t.description"
                                                type="button"
                                                @click="rulesTournament = t"
                                                class="inline-flex items-center gap-1 text-xs font-semibold text-cyan-300 hover:text-cyan-200 cursor-pointer shrink-0"
                                            >
                                                <FileText class="w-3.5 h-3.5" />
                                                {{ store.t('viewRules') }}
                                            </button>
                                        </div>

                                        <div class="space-y-1">
                                            <h3 class="font-display text-lg sm:text-xl font-extrabold text-white leading-snug">
                                                {{ t.title }}
                                            </h3>
                                            <p class="text-sm text-slate-400">
                                                {{ store.t(`modeLabels.${t.mode}`) }} • {{ t.total_matches }} {{ store.t('matchesUnit') }} • {{ store.t('topWinners', { n: t.winning_spots }) }}
                                            </p>
                                        </div>

                                        <div v-if="t.prize_pool" class="text-lg font-extrabold text-emerald-400">
                                            {{ store.t('prize') }}: {{ t.prize_pool }}
                                        </div>

                                        <CountdownTimer :starts-at="t.starts_at" :status="t.status" />

                                        <div class="space-y-2">
                                            <div class="flex items-center justify-between text-sm">
                                                <span class="text-slate-400 flex items-center gap-1.5 font-medium">
                                                    <Users class="w-4 h-4 text-cyan-400" />
                                                    {{ store.t('spotsUnit') }}:
                                                    <strong class="text-white tabular-nums">
                                                        {{ t.registered_teams_count || 0 }}<template v-if="t.max_slots">/{{ t.max_slots }}</template>
                                                    </strong>
                                                </span>
                                                <span v-if="t.max_slots" class="text-xs font-semibold text-slate-400 tabular-nums">{{ slotPercentage(t) }}%</span>
                                            </div>
                                            <div v-if="t.max_slots" class="h-2 rounded-full bg-slate-800 overflow-hidden">
                                                <div
                                                    class="h-full rounded-full bg-gradient-to-r from-violet-500 to-cyan-400 transition-all duration-500"
                                                    :style="{ width: `${slotPercentage(t)}%` }"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="px-6 pb-6">
                                    <router-link
                                        v-if="store.hasCaptainSession(t.slug)"
                                        :to="`/t/${t.slug}/room`"
                                        class="w-full btn-neon rounded-xl py-3.5 px-5 text-center font-bold text-sm tracking-wide text-slate-950 uppercase flex items-center justify-center gap-2"
                                    >
                                        {{ store.t('enterCaptainRoom') }}
                                        <ChevronRight class="w-4 h-4" />
                                    </router-link>

                                    <router-link
                                        v-else-if="t.status === 'open'"
                                        :to="`/t/${t.slug}/register`"
                                        class="w-full btn-neon rounded-xl py-3.5 px-5 text-center font-bold text-sm tracking-wide text-slate-950 uppercase block"
                                    >
                                        {{ store.t('registerWithCoupon') }}
                                    </router-link>

                                    <router-link
                                        v-else
                                        :to="`/t/${t.slug}/register?mode=recover`"
                                        class="w-full rounded-xl py-3.5 px-5 text-center font-bold text-sm tracking-wide text-cyan-200 bg-cyan-500/15 border border-cyan-400/40 hover:bg-cyan-500/25 transition uppercase flex items-center justify-center gap-2"
                                    >
                                        <KeyRound class="w-4 h-4" />
                                        {{ store.t('recoverSession') }}
                                    </router-link>

                                    <p v-if="t.status === 'calculating'" class="mt-2.5 text-center text-xs text-amber-300 font-medium">
                                        {{ store.t('calculatingHint') }}
                                    </p>
                                </div>
                            </article>
                        </div>
                    </section>

                    <!-- Past / Final Tournaments -->
                    <section v-if="!loading && pastTournaments.length" class="space-y-4">
                        <h2 class="text-xs font-bold uppercase tracking-widest text-slate-400">
                            {{ store.t('pastTournaments') }}
                        </h2>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <article
                                v-for="t in pastTournaments"
                                :key="t.id"
                                class="rounded-2xl card-esports p-5 flex flex-col justify-between gap-4"
                            >
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-2">
                                        <StatusBadge :status="t.status" />
                                        <span class="text-xs text-slate-400">
                                            {{ store.t(`modeLabels.${t.mode}`) }} • {{ t.total_matches }} {{ store.t('matchesUnit') }}
                                        </span>
                                    </div>
                                    <h3 class="font-display font-bold text-base text-white">{{ t.title }}</h3>
                                    <div v-if="t.prize_pool" class="text-sm font-semibold text-emerald-400">{{ t.prize_pool }}</div>
                                </div>

                                <router-link
                                    :to="`/t/${t.slug}/standings`"
                                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-amber-400/15 border border-amber-400/40 text-amber-300 hover:bg-amber-400/25 text-xs font-bold uppercase tracking-wide transition"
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
