<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '@/services/api';
import { useAppStore } from '@/stores/app';
import TopBar from '@/components/TopBar.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { ArrowLeft, CheckCircle2, AlertTriangle, KeyRound, ShieldAlert, FileText } from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const store = useAppStore();

const slug = computed(() => String(route.params.slug));
const loading = ref(true);
const submitting = ref(false);
const tournament = ref(null);
const recoverMode = ref(route.query.mode === 'recover');
const showRules = ref(false);

const couponCode = ref('');
const couponCheck = ref(null);
const checkingCoupon = ref(false);
let couponDebounce = null;

const teamName = ref('');
const playerIds = ref(['']);
const errorMsg = ref('');

const requiredCount = computed(() => tournament.value?.required_players || 1);

function syncPlayerFields(count) {
    const next = [...playerIds.value];
    while (next.length < count) next.push('');
    playerIds.value = next.slice(0, count);
}

async function fetchTournament() {
    loading.value = true;
    try {
        const { data } = await api.get(`/tournaments/${slug.value}`);
        tournament.value = data.tournament;
        syncPlayerFields(data.tournament.required_players || 1);

        if (data.tournament.status !== 'open') {
            recoverMode.value = true;
        }
    } catch {
        store.showToast('Tournament not found.', 'error');
        router.push('/');
    } finally {
        loading.value = false;
    }
}

watch(couponCode, (val) => {
    errorMsg.value = '';
    couponCheck.value = null;
    if (couponDebounce) clearTimeout(couponDebounce);
    const trimmed = val.trim();
    if (trimmed.length < 3) return;

    couponDebounce = setTimeout(async () => {
        checkingCoupon.value = true;
        try {
            const { data } = await api.post(`/tournaments/${slug.value}/validate-coupon`, {
                coupon_code: trimmed,
            });
            couponCheck.value = data;
        } catch {
            couponCheck.value = null;
        } finally {
            checkingCoupon.value = false;
        }
    }, 350);
});

async function handleRegister() {
    errorMsg.value = '';
    submitting.value = true;
    try {
        const { data } = await api.post(`/tournaments/${slug.value}/register`, {
            coupon_code: couponCode.value.trim().toUpperCase(),
            team_name: teamName.value.trim(),
            player_ids: playerIds.value.map((p) => p.trim()),
        });
        store.saveCaptainSession(slug.value, data.session_token);
        store.showToast(store.lang === 'es' ? '¡Inscripción confirmada!' : 'Registration confirmed!');
        router.push(`/t/${slug.value}/room`);
    } catch (err) {
        const resp = err.response?.data;
        if (resp?.recoverable) {
            recoverMode.value = true;
        }
        errorMsg.value = resp?.message || 'Registration failed. Please check your details.';
    } finally {
        submitting.value = false;
    }
}

async function handleRecover() {
    errorMsg.value = '';
    submitting.value = true;
    try {
        const { data } = await api.post(`/tournaments/${slug.value}/recover`, {
            coupon_code: couponCode.value.trim().toUpperCase(),
        });
        store.saveCaptainSession(slug.value, data.session_token);
        store.showToast(store.lang === 'es' ? '¡Sesión recuperada!' : 'Session recovered!');
        router.push(`/t/${slug.value}/room`);
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Could not recover session with this coupon.';
    } finally {
        submitting.value = false;
    }
}

onMounted(fetchTournament);
</script>

<template>
    <div class="min-h-screen pb-14">
        <TopBar
            :brand-name="store.creatorProfile?.brand_name || 'LIVEARENA'"
            :brand-subtitle="store.creatorProfile?.brand_subtitle || 'TOURNAMENTS'"
        />

        <main class="max-w-lg mx-auto px-4 pt-5 space-y-4">
            <!-- Screen 2 Exact Header: ← REGISTRO CON CUPÓN ÚNICO -->
            <div class="flex items-center gap-2.5">
                <router-link
                    to="/"
                    aria-label="Back"
                    class="w-8 h-8 rounded-lg bg-[#131a2b] border border-slate-800 inline-flex items-center justify-center text-slate-300 hover:text-cyan-300 hover:border-cyan-400/40 transition shrink-0"
                >
                    <ArrowLeft class="w-4 h-4" />
                </router-link>
                <h1 class="font-display font-extrabold text-sm sm:text-base uppercase tracking-wider text-white truncate">
                    {{ recoverMode ? store.t('recoverTitle') : store.t('registerTitle') }}
                </h1>
            </div>

            <div v-if="loading" class="h-96 rounded-2xl card-esports animate-pulse" />

            <section v-else-if="tournament" class="rounded-2xl card-esports-glow overflow-hidden">
                <!-- Banner -->
                <div v-if="tournament.banner_url" class="relative h-28 w-full overflow-hidden">
                    <img :src="tournament.banner_url" :alt="store.tTitle(tournament)" class="w-full h-full object-cover" />
                    <div class="absolute inset-0 bg-gradient-to-t from-[#111828] via-[#111828]/40 to-transparent" />
                </div>

                <div class="p-4 sm:p-5 space-y-4">
                    <!-- Tournament Header inside Card (Screen 2 Style) -->
                    <div class="space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            <h2 class="font-display font-bold text-sm sm:text-base text-white leading-snug">
                                {{ store.lang === 'es' ? 'Torneo' : 'Tournament' }}: {{ store.tTitle(tournament) }}
                            </h2>
                            <StatusBadge :status="tournament.status" />
                        </div>
                        <p class="text-xs text-slate-400">
                            {{ store.t(`modeLabels.${tournament.mode}`) }} ({{ requiredCount }} ID{{ requiredCount > 1 ? 's' : '' }})
                            • {{ tournament.total_matches }} {{ store.t('matchesUnit') }}
                        </p>
                    </div>

                    <!-- Collapsible Rules -->
                    <div v-if="store.tDesc(tournament)" class="rounded-xl bg-[#0c1220] border border-slate-800 overflow-hidden">
                        <button
                            type="button"
                            @click="showRules = !showRules"
                            class="w-full px-3.5 py-2.5 flex items-center justify-between text-xs font-bold text-cyan-300 hover:bg-slate-800/40 cursor-pointer"
                        >
                            <span class="flex items-center gap-1.5">
                                <FileText class="w-3.5 h-3.5" />
                                {{ store.t('rulesAndFormat') }}
                            </span>
                            <span>{{ showRules ? '−' : '+' }}</span>
                        </button>
                        <div v-if="showRules" class="px-3.5 pb-3 text-xs text-slate-300 whitespace-pre-line leading-relaxed border-t border-slate-800 pt-2.5">
                            {{ store.tDesc(tournament) }}
                        </div>
                    </div>

                    <!-- Compact Mode Switch Tabs (when Open) -->
                    <div v-if="tournament.status === 'open'" class="grid grid-cols-2 gap-1 p-1 rounded-xl bg-[#0b1120] border border-slate-800">
                        <button
                            type="button"
                            @click="recoverMode = false; errorMsg = ''"
                            :class="[
                                'py-2 px-2 rounded-lg text-[11px] sm:text-xs font-extrabold uppercase tracking-wide transition cursor-pointer truncate',
                                !recoverMode ? 'bg-indigo-500/25 text-cyan-200 border border-indigo-400/40' : 'text-slate-400 hover:text-white'
                            ]"
                        >
                            {{ store.t('registerWithCoupon') }}
                        </button>
                        <button
                            type="button"
                            @click="recoverMode = true; errorMsg = ''"
                            :class="[
                                'py-2 px-2 rounded-lg text-[11px] sm:text-xs font-extrabold uppercase tracking-wide transition cursor-pointer truncate',
                                recoverMode ? 'bg-indigo-500/25 text-cyan-200 border border-indigo-400/40' : 'text-slate-400 hover:text-white'
                            ]"
                        >
                            {{ store.t('recoverSession') }}
                        </button>
                    </div>

                    <!-- Registration OR Recovery Form -->
                    <form @submit.prevent="recoverMode ? handleRecover() : handleRegister()" class="space-y-3.5">
                        <!-- Coupon Input with Non-Overlapping Live Status Pill (Screen 2 Exact) -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-semibold text-slate-300">
                                {{ store.t('singleUseCoupon') }}
                            </label>
                            <div class="input-esports rounded-xl px-3.5 py-2.5 flex items-center gap-2">
                                <input
                                    v-model="couponCode"
                                    type="text"
                                    required
                                    autocomplete="off"
                                    :placeholder="store.t('couponPlaceholder')"
                                    class="flex-1 min-w-0 bg-transparent text-sm font-mono font-bold uppercase tracking-wider text-white placeholder:text-slate-500 focus:outline-none"
                                />
                                <span
                                    v-if="couponCheck?.state === 'available'"
                                    class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-emerald-500/20 text-emerald-300 border border-emerald-400/40 whitespace-nowrap"
                                >
                                    <CheckCircle2 class="w-3 h-3" />
                                    {{ store.t('couponValid') }}
                                </span>
                                <span
                                    v-else-if="couponCheck?.state === 'recoverable'"
                                    class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-cyan-500/20 text-cyan-200 border border-cyan-400/40 whitespace-nowrap"
                                >
                                    <KeyRound class="w-3 h-3" />
                                    {{ store.t('couponRecoverable') }}
                                </span>
                                <span
                                    v-else-if="couponCheck?.state === 'kicked'"
                                    class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-rose-500/20 text-rose-300 border border-rose-400/40 whitespace-nowrap"
                                >
                                    <ShieldAlert class="w-3 h-3" />
                                    {{ store.t('couponKicked') }}
                                </span>
                                <span
                                    v-else-if="couponCheck?.state === 'invalid'"
                                    class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-rose-500/15 text-rose-300 border border-rose-400/30 whitespace-nowrap"
                                >
                                    {{ store.t('couponInvalid') }}
                                </span>
                            </div>
                        </div>

                        <!-- Smart Recoverable Prompt -->
                        <div
                            v-if="!recoverMode && couponCheck?.state === 'recoverable'"
                            class="rounded-xl bg-cyan-500/10 border border-cyan-400/35 p-3.5 space-y-2.5"
                        >
                            <p class="text-xs text-cyan-200 leading-relaxed">
                                {{ store.t('recoverFoundBanner', { team: couponCheck.team_name }) }}
                            </p>
                            <button
                                type="button"
                                @click="handleRecover"
                                :disabled="submitting"
                                class="w-full py-2.5 rounded-lg bg-cyan-400 text-slate-950 font-extrabold text-xs uppercase tracking-wider hover:bg-cyan-300 transition cursor-pointer"
                            >
                                {{ store.t('recoverButton') }}
                            </button>
                        </div>

                        <!-- Registration-Only Fields -->
                        <template v-if="!recoverMode">
                            <div class="space-y-1.5">
                                <label class="block text-xs font-semibold text-slate-300">
                                    {{ store.t('teamName') }}
                                </label>
                                <input
                                    v-model="teamName"
                                    type="text"
                                    required
                                    :placeholder="store.t('teamNamePlaceholder')"
                                    class="w-full input-esports rounded-xl px-3.5 py-3 text-sm"
                                />
                            </div>

                            <!-- Dynamic Roster Inputs -->
                            <div
                                v-for="(_, index) in playerIds"
                                :key="index"
                                class="space-y-1.5"
                            >
                                <label class="block text-xs font-semibold text-slate-300">
                                    {{ index === 0 ? store.t('captainId') : store.t('teammateId', { n: index + 1 }) }}
                                </label>
                                <input
                                    v-model="playerIds[index]"
                                    type="text"
                                    required
                                    :placeholder="store.t('playerIdPlaceholder')"
                                    class="w-full input-esports rounded-xl px-3.5 py-3 text-sm font-mono"
                                />
                            </div>

                            <p class="text-[11px] text-slate-400 text-center pt-0.5">
                                {{ store.t('couponLockNotice') }}
                            </p>
                        </template>

                        <p v-else class="text-xs text-slate-400 leading-relaxed">
                            {{ store.t('recoverHint') }}
                        </p>

                        <!-- Error Banner -->
                        <div
                            v-if="errorMsg || couponCheck?.state === 'kicked'"
                            class="rounded-xl bg-rose-500/15 border border-rose-500/40 px-3.5 py-2.5 flex items-start gap-2 text-xs text-rose-200"
                        >
                            <AlertTriangle class="w-4 h-4 text-rose-400 shrink-0 mt-0.5" />
                            <span>{{ errorMsg || couponCheck?.message }}</span>
                        </div>

                        <button
                            type="submit"
                            :disabled="submitting || couponCheck?.state === 'kicked'"
                            class="w-full btn-neon rounded-xl py-3.5 px-4 font-extrabold text-xs sm:text-sm tracking-wider text-[#08101e] uppercase disabled:opacity-50 cursor-pointer"
                        >
                            {{ submitting ? store.t('saving') : (recoverMode ? store.t('recoverButton') : store.t('confirmRegistration')) }}
                        </button>
                    </form>
                </div>
            </section>
        </main>
    </div>
</template>
