<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { useRouter } from 'vue-router';
import { api, adminHeaders } from '@/services/api';
import { useAppStore } from '@/stores/app';
import { formatPoints, MULTIPLIERS } from '@/utils/scoring';
import { generateStandingsPng } from '@/utils/pngGenerator';
import {
    Settings, Plus, Copy, Check, Trash2, Edit3, Users, Ticket,
    UserCircle, Shield, LogOut, Trophy, Download,
    RotateCcw, Ban, ExternalLink, Upload, X, RefreshCw, Link2, Lock, Unlock
} from 'lucide-vue-next';

const router = useRouter();
const store = useAppStore();

const activeTab = ref('tournaments'); // tournaments | profile | security
const loading = ref(true);

// Tournaments state
const tournaments = ref([]);
const selectedTournamentId = ref(null);
const selectedTournament = computed(() =>
    tournaments.value.find((t) => t.id === selectedTournamentId.value) || null
);

// Live Lobby Code input
const lobbyCodeInput = ref('');
const updatingLobby = ref(false);
const updatingStatus = ref(false);

// Coupons state
const coupons = ref([]);
const unusedCodes = ref([]);
const couponSummary = ref({ total: 0, used: 0, available: 0 });
const genCount = ref(10);
const genPrefix = ref('CQ');
const generatingCoupons = ref(false);
const copiedUnused = ref(false);
const copiedSingleCode = ref(null);
const copiedRegLink = ref(false);

// Teams & Scores state
const activeTeams = ref([]);
const kickedTeams = ref([]);
const scoreModalTeam = ref(null);
const editMatchNum = ref(1);
const editKills = ref(0);
const editPlacement = ref(1);
const savingScore = ref(false);
let adminPollTimer = null;
const liveSyncInitialized = ref(false);

// Tournament Create/Edit Modal
const showTournamentModal = ref(false);
const editingTournamentId = ref(null);
const savingTournament = ref(false);
const bannerFile = ref(null);
const bannerPreview = ref(null);
const removeBannerFlag = ref(false);
const tForm = ref(defaultTournamentForm());

function defaultTournamentForm() {
    return {
        title: '',
        title_es: '',
        game_label: 'BATTLE ROYALE',
        mode: 'solo',
        total_matches: 5,
        winning_spots: 3,
        max_slots: 100,
        prize_pool: '',
        description: '',
        description_es: '',
        starts_at: '',
        status: 'open',
        lobby_code: '',
        discord_proof_url: '',
    };
}

// Creator Profile state
const profile = ref({
    brand_name: 'LIVEARENA',
    brand_subtitle: 'TOURNAMENTS',
    handle: '@livearena',
    display_name: 'LiveArena Esports',
    verified_badge: true,
    bio_en: '',
    bio_es: '',
    avatar_url: null,
    social_links: {
        tiktok: '', twitch: '', kick: '', youtube: '', instagram: '', facebook: '', x: '', discord: '', clan: '',
    },
});
const avatarFile = ref(null);
const avatarPreview = ref(null);
const removeAvatarFlag = ref(false);
const savingProfile = ref(false);

// Security (Owner-Only Master Verification + Admin Email & Password)
const masterEmailRequired = ref(false);
const masterUnlocked = ref(false);
const masterAuth = ref({ master_email: '', master_pin: '' });
const verifyingMaster = ref(false);
const credForm = ref({ email: '', current_password: '', new_password: '', new_password_confirmation: '' });
const savingCreds = ref(false);

const socialPlaceholders = {
    tiktok: 'https://tiktok.com/@username',
    twitch: 'https://twitch.tv/username',
    kick: 'https://kick.com/username',
    youtube: 'https://youtube.com/@username',
    instagram: 'https://instagram.com/username',
    facebook: 'https://facebook.com/username',
    x: 'https://x.com/username',
    discord: 'https://discord.gg/invite',
    clan: 'https://your-clan-link.com',
};

const statuses = [
    { key: 'open', label: 'Open' },
    { key: 'in_progress', label: 'In Progress' },
    { key: 'calculating', label: 'Calculating' },
    { key: 'final', label: 'Final' },
];

async function handleApiError(err, fallback = 'Action failed.') {
    if (err.response?.status === 401) {
        store.setAdminAuth(null, null);
        router.replace('/admin/login');
        return;
    }
    store.showToast(err.response?.data?.message || fallback, 'error');
}

async function fetchInitial() {
    loading.value = true;
    try {
        const [tRes, pRes, meRes] = await Promise.all([
            api.get('/admin/tournaments', { headers: adminHeaders() }),
            api.get('/admin/profile', { headers: adminHeaders() }),
            api.get('/admin/me', { headers: adminHeaders() }),
        ]);
        tournaments.value = tRes.data.tournaments || [];
        hydrateProfile(pRes.data.profile);
        if (meRes.data?.user) {
            store.adminUser = meRes.data.user;
            credForm.value.email = meRes.data.user.email || '';
        }
        masterEmailRequired.value = Boolean(meRes.data?.master_email_required);

        if (tournaments.value.length && !selectedTournamentId.value) {
            selectedTournamentId.value = tournaments.value[0].id;
        }
    } catch (err) {
        await handleApiError(err, 'Failed to load admin data.');
    } finally {
        loading.value = false;
    }
}

function hydrateProfile(p) {
    if (!p) return;
    store.creatorProfile = p;
    profile.value = {
        brand_name: p.brand_name || 'LIVEARENA',
        brand_subtitle: p.brand_subtitle || 'TOURNAMENTS',
        handle: p.handle || '@livearena',
        display_name: p.display_name || '',
        verified_badge: p.verified_badge !== false,
        bio_en: p.bio_en || '',
        bio_es: p.bio_es || '',
        avatar_url: p.avatar_url || null,
        social_links: {
            tiktok: p.social_links?.tiktok || '',
            twitch: p.social_links?.twitch || '',
            kick: p.social_links?.kick || '',
            youtube: p.social_links?.youtube || '',
            instagram: p.social_links?.instagram || '',
            facebook: p.social_links?.facebook || '',
            x: p.social_links?.x || '',
            discord: p.social_links?.discord || '',
            clan: p.social_links?.clan || '',
        },
    };
    avatarPreview.value = p.avatar_url || null;
    avatarFile.value = null;
    removeAvatarFlag.value = false;
}

async function loadSelectedTournamentDetails(options = {}) {
    const { silent = false, notifyChanges = false } = options;
    if (!selectedTournamentId.value) return;
    const t = selectedTournament.value;
    if (t && !silent) {
        lobbyCodeInput.value = t.lobby_code || '';
    }
    try {
        const [cRes, teamRes] = await Promise.all([
            api.get(`/admin/tournaments/${selectedTournamentId.value}/coupons`, { headers: adminHeaders() }),
            api.get(`/admin/tournaments/${selectedTournamentId.value}/teams`, { headers: adminHeaders() }),
        ]);

        const nextActiveTeams = teamRes.data.active_teams || [];

        // Detect live player registrations & match score updates for real-time Admin alerts
        if (notifyChanges && liveSyncInitialized.value) {
            const prevIds = new Set(activeTeams.value.map((tm) => tm.team_id));
            const newlyJoined = nextActiveTeams.filter((tm) => !prevIds.has(tm.team_id));

            if (newlyJoined.length === 1) {
                store.showToast(
                    `Team "${newlyJoined[0].team_name}" redeemed coupon ${newlyJoined[0].coupon_code}!`,
                    'success',
                    'New Team Joined Live'
                );
            } else if (newlyJoined.length > 1) {
                store.showToast(
                    `${newlyJoined.length} new teams just registered!`,
                    'success',
                    'New Registrations Live'
                );
            } else {
                // Check if any existing team submitted/updated a match score
                const prevScoreMap = new Map(
                    activeTeams.value.map((tm) => [
                        tm.team_id,
                        `${tm.total_points}|${tm.total_kills}|${(tm.matches || []).length}`,
                    ])
                );
                const updatedTeam = nextActiveTeams.find((tm) => {
                    const prevSig = prevScoreMap.get(tm.team_id);
                    const nextSig = `${tm.total_points}|${tm.total_kills}|${(tm.matches || []).length}`;
                    return prevSig !== undefined && prevSig !== nextSig;
                });
                if (updatedTeam) {
                    store.showToast(
                        `"${updatedTeam.team_name}" updated scores — now #${updatedTeam.rank} (${formatPoints(updatedTeam.total_points)} PTS)`,
                        'success',
                        'Live Score Update'
                    );
                }
            }
        }

        coupons.value = cRes.data.coupons || [];
        unusedCodes.value = cRes.data.unused_codes || [];
        couponSummary.value = cRes.data.summary || { total: 0, used: 0, available: 0 };
        activeTeams.value = nextActiveTeams;
        kickedTeams.value = teamRes.data.kicked_teams || [];
        liveSyncInitialized.value = true;
    } catch (err) {
        if (!silent) {
            await handleApiError(err, 'Failed to load tournament details.');
        }
    }
}

watch(activeTab, async (tab) => {
    if (tab !== 'security') {
        masterUnlocked.value = false;
        masterAuth.value.master_pin = '';
    } else {
        try {
            const meRes = await api.get('/admin/me', { headers: adminHeaders() });
            if (meRes.data?.user) {
                store.adminUser = meRes.data.user;
                credForm.value.email = meRes.data.user.email || '';
            }
            masterEmailRequired.value = Boolean(meRes.data?.master_email_required);
        } catch {
            // Non-blocking
        }
    }
});

watch(selectedTournamentId, () => {
    liveSyncInitialized.value = false;
    loadSelectedTournamentDetails();
});

async function copyRegistrationUrl() {
    if (!selectedTournament.value) return;
    const url = `${window.location.origin}/t/${selectedTournament.value.slug}/register`;
    try {
        await navigator.clipboard.writeText(url);
        copiedRegLink.value = true;
        store.showToast('Registration link copied!');
        setTimeout(() => { copiedRegLink.value = false; }, 2000);
    } catch {
        store.showToast('Could not copy link.', 'error');
    }
}

async function copySingleCoupon(code) {
    try {
        await navigator.clipboard.writeText(code);
        copiedSingleCode.value = code;
        store.showToast(`Copied ${code}`);
        setTimeout(() => { copiedSingleCode.value = null; }, 1600);
    } catch {
        store.showToast('Copy failed.', 'error');
    }
}

async function switchStatus(newStatus) {
    if (!selectedTournament.value || selectedTournament.value.status === newStatus) return;
    updatingStatus.value = true;
    try {
        const { data } = await api.patch(
            `/admin/tournaments/${selectedTournament.value.id}/status`,
            { status: newStatus },
            { headers: adminHeaders() }
        );
        const idx = tournaments.value.findIndex((t) => t.id === selectedTournament.value.id);
        if (idx !== -1) tournaments.value[idx] = { ...tournaments.value[idx], ...data.tournament };
        store.showToast(`Status updated to ${newStatus.replace('_', ' ').toUpperCase()}`);
    } catch (err) {
        await handleApiError(err, 'Failed to update status.');
    } finally {
        updatingStatus.value = false;
    }
}

async function saveLobbyCode() {
    if (!selectedTournament.value) return;
    updatingLobby.value = true;
    try {
        const { data } = await api.patch(
            `/admin/tournaments/${selectedTournament.value.id}/lobby-code`,
            { lobby_code: lobbyCodeInput.value.trim() },
            { headers: adminHeaders() }
        );
        const idx = tournaments.value.findIndex((t) => t.id === selectedTournament.value.id);
        if (idx !== -1) tournaments.value[idx] = { ...tournaments.value[idx], ...data.tournament };
        lobbyCodeInput.value = data.tournament.lobby_code || '';
        store.showToast('Lobby code updated live!');
    } catch (err) {
        await handleApiError(err, 'Failed to update lobby code.');
    } finally {
        updatingLobby.value = false;
    }
}

function openCreateTournament() {
    editingTournamentId.value = null;
    tForm.value = defaultTournamentForm();
    bannerFile.value = null;
    bannerPreview.value = null;
    removeBannerFlag.value = false;
    showTournamentModal.value = true;
}

function openEditTournament(t) {
    editingTournamentId.value = t.id;
    let formattedDate = '';
    if (t.starts_at) {
        const d = new Date(t.starts_at);
        if (!Number.isNaN(d.getTime())) {
            const pad = (n) => String(n).padStart(2, '0');
            formattedDate = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
        }
    }
    tForm.value = {
        title: t.title || '',
        title_es: t.title_es || '',
        game_label: t.game_label || 'BATTLE ROYALE',
        mode: t.mode || 'solo',
        total_matches: t.total_matches || 5,
        winning_spots: t.winning_spots || 3,
        max_slots: t.max_slots ?? '',
        prize_pool: t.prize_pool || '',
        description: t.description || '',
        description_es: t.description_es || '',
        starts_at: formattedDate,
        status: t.status || 'open',
        lobby_code: t.lobby_code || '',
        discord_proof_url: t.discord_proof_url || '',
    };
    bannerFile.value = null;
    bannerPreview.value = t.banner_url || null;
    removeBannerFlag.value = false;
    showTournamentModal.value = true;
}

function onBannerSelected(e) {
    const file = e.target.files?.[0];
    if (!file) return;
    bannerFile.value = file;
    removeBannerFlag.value = false;
    bannerPreview.value = URL.createObjectURL(file);
}

async function saveTournament() {
    savingTournament.value = true;
    try {
        const fd = new FormData();
        fd.append('title', tForm.value.title);
        fd.append('title_es', tForm.value.title_es || '');
        fd.append('game_label', tForm.value.game_label || 'BATTLE ROYALE');
        fd.append('mode', tForm.value.mode);
        fd.append('total_matches', String(tForm.value.total_matches));
        fd.append('winning_spots', String(tForm.value.winning_spots));
        if (tForm.value.max_slots !== '' && tForm.value.max_slots !== null) {
            fd.append('max_slots', String(tForm.value.max_slots));
        }
        if (tForm.value.prize_pool) fd.append('prize_pool', tForm.value.prize_pool);
        fd.append('description', tForm.value.description || '');
        fd.append('description_es', tForm.value.description_es || '');
        if (tForm.value.starts_at) {
            fd.append('starts_at', new Date(tForm.value.starts_at).toISOString());
        }
        fd.append('status', tForm.value.status);
        fd.append('lobby_code', tForm.value.lobby_code || '');
        if (tForm.value.discord_proof_url) {
            fd.append('discord_proof_url', tForm.value.discord_proof_url);
        }
        if (bannerFile.value) fd.append('banner', bannerFile.value);
        if (removeBannerFlag.value) fd.append('remove_banner', '1');

        const url = editingTournamentId.value
            ? `/admin/tournaments/${editingTournamentId.value}`
            : '/admin/tournaments';

        const { data } = await api.post(url, fd, { headers: adminHeaders() });

        if (editingTournamentId.value) {
            const idx = tournaments.value.findIndex((t) => t.id === editingTournamentId.value);
            if (idx !== -1) tournaments.value[idx] = data.tournament;
            store.showToast('Tournament updated!');
        } else {
            tournaments.value.unshift(data.tournament);
            selectedTournamentId.value = data.tournament.id;
            store.showToast('Tournament created!');
        }

        showTournamentModal.value = false;
        await loadSelectedTournamentDetails();
    } catch (err) {
        await handleApiError(err, 'Failed to save tournament.');
    } finally {
        savingTournament.value = false;
    }
}

async function deleteTournamentById(t) {
    if (!confirm(`Delete "${t.title}" and all its teams & scores?`)) return;
    try {
        await api.delete(`/admin/tournaments/${t.id}`, { headers: adminHeaders() });
        tournaments.value = tournaments.value.filter((item) => item.id !== t.id);
        if (selectedTournamentId.value === t.id) {
            selectedTournamentId.value = tournaments.value[0]?.id || null;
        }
        store.showToast('Tournament deleted.');
    } catch (err) {
        await handleApiError(err, 'Failed to delete tournament.');
    }
}

async function deleteSelectedTournament() {
    if (!selectedTournament.value) return;
    await deleteTournamentById(selectedTournament.value);
}

async function generateBulkCoupons() {
    if (!selectedTournament.value) return;
    generatingCoupons.value = true;
    try {
        const { data } = await api.post(
            `/admin/tournaments/${selectedTournament.value.id}/coupons/generate`,
            { count: Number(genCount.value) || 10, prefix: genPrefix.value.trim() || 'LA' },
            { headers: adminHeaders() }
        );
        store.showToast(data.message || 'Coupons generated!');
        await loadSelectedTournamentDetails();
    } catch (err) {
        await handleApiError(err, 'Failed to generate coupons.');
    } finally {
        generatingCoupons.value = false;
    }
}

async function copyAllUnusedCoupons() {
    if (!unusedCodes.value.length) return;
    try {
        await navigator.clipboard.writeText(unusedCodes.value.join('\n'));
        copiedUnused.value = true;
        store.showToast(`Copied ${unusedCodes.value.length} unused codes!`);
        setTimeout(() => { copiedUnused.value = false; }, 2200);
    } catch {
        store.showToast('Copy failed.', 'error');
    }
}

async function deleteUnusedCoupon(couponId) {
    if (!selectedTournament.value) return;
    try {
        await api.delete(`/admin/tournaments/${selectedTournament.value.id}/coupons/${couponId}`, {
            headers: adminHeaders(),
        });
        store.showToast('Unused coupon deleted.');
        await loadSelectedTournamentDetails();
    } catch (err) {
        await handleApiError(err, 'Could not delete coupon.');
    }
}

function openScoreModal(team) {
    scoreModalTeam.value = team;
    editMatchNum.value = 1;
    syncScoreFieldsForMatch(team, 1);
}

function syncScoreFieldsForMatch(team, mNum) {
    const found = (team?.matches || []).find((m) => m.match_number === mNum);
    editKills.value = found ? found.kills : 0;
    editPlacement.value = found ? found.placement : 1;
}

watch(editMatchNum, (mNum) => {
    if (scoreModalTeam.value) {
        syncScoreFieldsForMatch(scoreModalTeam.value, mNum);
    }
});

async function saveAdminMatchScore() {
    if (!scoreModalTeam.value) return;
    savingScore.value = true;
    try {
        await api.put(
            `/admin/teams/${scoreModalTeam.value.team_id}/matches`,
            {
                match_number: editMatchNum.value,
                kills: Number(editKills.value) || 0,
                placement: Number(editPlacement.value) || 11,
            },
            { headers: adminHeaders() }
        );
        store.showToast(`Updated Match ${editMatchNum.value} for ${scoreModalTeam.value.team_name}`);
        await loadSelectedTournamentDetails();
        scoreModalTeam.value = activeTeams.value.find((t) => t.team_id === scoreModalTeam.value.team_id) || null;
    } catch (err) {
        await handleApiError(err, 'Failed to save score.');
    } finally {
        savingScore.value = false;
    }
}

async function kickTeam(team) {
    if (!confirm(`Kick "${team.team_name}"? They will lose dashboard & lobby access immediately.`)) return;
    try {
        const { data } = await api.post(`/admin/teams/${team.team_id}/kick`, {}, { headers: adminHeaders() });
        store.showToast(data.message || 'Team kicked.');
        await loadSelectedTournamentDetails();
    } catch (err) {
        await handleApiError(err, 'Failed to kick team.');
    }
}

async function restoreTeam(team) {
    try {
        const { data } = await api.post(`/admin/teams/${team.team_id}/restore`, {}, { headers: adminHeaders() });
        store.showToast(data.message || 'Team restored.');
        await loadSelectedTournamentDetails();
    } catch (err) {
        await handleApiError(err, 'Failed to restore team.');
    }
}

async function downloadFinalPngFromAdmin() {
    if (!selectedTournament.value || !activeTeams.value.length) return;
    const png = await generateStandingsPng({
        tournament: selectedTournament.value,
        standings: activeTeams.value,
        profile: profile.value,
        lang: 'en',
    });
    const link = document.createElement('a');
    link.href = png;
    link.download = `${selectedTournament.value.slug}-official-standings.png`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    store.showToast('Official PNG downloaded!');
}

function onAvatarSelected(e) {
    const file = e.target.files?.[0];
    if (!file) return;
    avatarFile.value = file;
    removeAvatarFlag.value = false;
    avatarPreview.value = URL.createObjectURL(file);
}

async function saveCreatorProfile() {
    savingProfile.value = true;
    try {
        const fd = new FormData();
        fd.append('brand_name', profile.value.brand_name);
        fd.append('brand_subtitle', profile.value.brand_subtitle || '');
        fd.append('handle', profile.value.handle);
        fd.append('display_name', profile.value.display_name);
        fd.append('verified_badge', profile.value.verified_badge ? '1' : '0');
        fd.append('bio_en', profile.value.bio_en || '');
        fd.append('bio_es', profile.value.bio_es || '');
        fd.append('social_links', JSON.stringify(profile.value.social_links));
        if (avatarFile.value) fd.append('avatar', avatarFile.value);
        if (removeAvatarFlag.value) fd.append('remove_avatar', '1');

        const { data } = await api.post('/admin/profile', fd, { headers: adminHeaders() });
        hydrateProfile(data.profile);
        store.showToast('Creator profile updated!');
    } catch (err) {
        await handleApiError(err, 'Failed to update profile.');
    } finally {
        savingProfile.value = false;
    }
}

async function verifyMasterAccess() {
    verifyingMaster.value = true;
    try {
        const payload = { master_pin: masterAuth.value.master_pin.trim() };
        if (masterEmailRequired.value) {
            payload.master_email = masterAuth.value.master_email.trim();
        }
        await api.post('/admin/verify-master', payload, { headers: adminHeaders() });
        masterUnlocked.value = true;
        store.showToast('Master Security unlocked!', 'success', 'Owner Verified');
    } catch (err) {
        masterUnlocked.value = false;
        if (err.response?.data?.errors?.master_email) {
            masterEmailRequired.value = true;
        }
        await handleApiError(err, 'Invalid Master Security credentials.');
    } finally {
        verifyingMaster.value = false;
    }
}

function lockMasterSecurity() {
    masterUnlocked.value = false;
    masterAuth.value.master_pin = '';
    credForm.value.current_password = '';
    credForm.value.new_password = '';
    credForm.value.new_password_confirmation = '';
}

async function updateCredentials() {
    savingCreds.value = true;
    try {
        const payload = {
            master_pin: masterAuth.value.master_pin.trim(),
            email: credForm.value.email.trim(),
            current_password: credForm.value.current_password,
        };
        if (masterEmailRequired.value) {
            payload.master_email = masterAuth.value.master_email.trim();
        }
        if (credForm.value.new_password) {
            payload.new_password = credForm.value.new_password;
            payload.new_password_confirmation = credForm.value.new_password_confirmation;
        }
        const { data } = await api.post('/admin/update-credentials', payload, { headers: adminHeaders() });
        if (data.user) {
            store.adminUser = data.user;
            credForm.value.email = data.user.email;
        }
        credForm.value.current_password = '';
        credForm.value.new_password = '';
        credForm.value.new_password_confirmation = '';
        store.showToast(data.message || 'Admin credentials updated!');
    } catch (err) {
        if (err.response?.status === 403) {
            masterUnlocked.value = false;
        }
        await handleApiError(err, 'Failed to update admin credentials.');
    } finally {
        savingCreds.value = false;
    }
}

async function logoutAdmin() {
    try {
        await api.post('/admin/logout', {}, { headers: adminHeaders() });
    } catch {
        // ignore
    }
    store.setAdminAuth(null, null);
    router.push('/admin/login');
}

onMounted(() => {
    fetchInitial();
    // Auto-sync registrations, coupons, and live match scores every 5 seconds
    adminPollTimer = setInterval(() => {
        if (activeTab.value === 'tournaments' && selectedTournamentId.value && !showTournamentModal.value) {
            loadSelectedTournamentDetails({ silent: true, notifyChanges: true });
        }
    }, 5000);
});

onUnmounted(() => {
    if (adminPollTimer) clearInterval(adminPollTimer);
});
</script>

<template>
    <div class="min-h-screen pb-16">
        <!-- Clean Top Header: Mobile-First & Wide on Desktop (Mockup Screen 5) -->
        <header class="sticky top-0 z-40 bg-[#0b0f1a]/95 backdrop-blur-md border-b border-slate-800/80">
            <div class="max-w-lg lg:max-w-7xl mx-auto px-4 sm:px-6 h-14 sm:h-16 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-[#131a2b] border border-slate-700/80 flex items-center justify-center overflow-hidden shrink-0">
                        <Settings class="w-4 h-4 sm:w-5 sm:h-5 text-cyan-400" />
                    </div>
                    <h1 class="font-display font-extrabold text-sm sm:text-lg uppercase tracking-wider text-white truncate">
                        Control Panel — Admin
                    </h1>
                </div>

                <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                    <router-link
                        to="/"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-2 rounded-xl bg-[#131a2b] border border-slate-700 text-xs font-semibold text-slate-200 hover:border-cyan-400/60 transition"
                    >
                        <ExternalLink class="w-3.5 h-3.5 text-cyan-400" />
                        <span class="hidden sm:inline">Player Site</span>
                    </router-link>
                    <button
                        type="button"
                        @click="logoutAdmin"
                        class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-2 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs font-semibold text-rose-300 hover:bg-rose-500/20 cursor-pointer transition"
                    >
                        <LogOut class="w-3.5 h-3.5" />
                        <span class="hidden sm:inline">Logout</span>
                    </button>
                </div>
            </div>
        </header>

        <!-- Mobile: Clean Single-Column (Screen 5) | Desktop (lg): Clean Wide 2-Column Dashboard -->
        <main class="max-w-lg lg:max-w-7xl mx-auto px-4 sm:px-6 pt-4 sm:pt-6 space-y-5">
            <!-- Simple 3-Tab Switcher (Mobile-Friendly Horizontal Fit) -->
            <div class="grid grid-cols-3 sm:inline-flex items-center gap-1 p-1 rounded-xl bg-[#131a2b] border border-slate-800 w-full sm:w-auto">
                <button
                    type="button"
                    @click="activeTab = 'tournaments'"
                    :class="[
                        'inline-flex items-center justify-center gap-1 sm:gap-2 px-2 sm:px-4 py-2 rounded-lg text-[11px] sm:text-sm font-bold transition cursor-pointer whitespace-nowrap',
                        activeTab === 'tournaments' ? 'bg-sky-500 text-white shadow' : 'text-slate-400 hover:text-white'
                    ]"
                >
                    <Trophy class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0" />
                    Tournaments
                </button>
                <button
                    type="button"
                    @click="activeTab = 'profile'"
                    :class="[
                        'inline-flex items-center justify-center gap-1 sm:gap-2 px-2 sm:px-4 py-2 rounded-lg text-[11px] sm:text-sm font-bold transition cursor-pointer whitespace-nowrap',
                        activeTab === 'profile' ? 'bg-sky-500 text-white shadow' : 'text-slate-400 hover:text-white'
                    ]"
                >
                    <UserCircle class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0" />
                    Profile
                </button>
                <button
                    type="button"
                    @click="activeTab = 'security'"
                    :class="[
                        'inline-flex items-center justify-center gap-1 sm:gap-2 px-2 sm:px-4 py-2 rounded-lg text-[11px] sm:text-sm font-bold transition cursor-pointer whitespace-nowrap',
                        activeTab === 'security' ? 'bg-sky-500 text-white shadow' : 'text-slate-400 hover:text-white'
                    ]"
                >
                    <Shield class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0" />
                    Security
                </button>
            </div>

            <div v-if="loading" class="h-64 rounded-2xl card-esports animate-pulse" />

            <!-- ==================== TAB 1: TOURNAMENTS (ALL CARDS + SELECTED CONTROL) ==================== -->
            <template v-else-if="activeTab === 'tournaments'">
                <!-- All Tournaments Visual Cards Grid (Click any card to Manage or Edit directly!) -->
                <section class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-display text-sm sm:text-base font-bold text-white truncate">
                            All Tournaments ({{ tournaments.length }})
                        </h2>
                        <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                            <button
                                v-if="selectedTournament"
                                type="button"
                                @click="loadSelectedTournamentDetails()"
                                title="Refresh live data"
                                class="p-2 sm:p-2.5 rounded-xl bg-[#131a2b] hover:bg-slate-800 border border-slate-700 text-slate-300 hover:text-white cursor-pointer"
                            >
                                <RefreshCw class="w-4 h-4" />
                            </button>
                            <button
                                type="button"
                                @click="openCreateTournament"
                                class="btn-neon px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl text-xs sm:text-sm font-extrabold text-[#08101e] inline-flex items-center gap-1 cursor-pointer shrink-0"
                            >
                                <Plus class="w-4 h-4" />
                                New
                                <span class="hidden sm:inline">Tournament</span>
                            </button>
                        </div>
                    </div>

                    <div v-if="tournaments.length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div
                            v-for="t in tournaments"
                            :key="t.id"
                            @click="selectedTournamentId = t.id"
                            class="rounded-2xl p-4 border transition cursor-pointer flex flex-col justify-between gap-3"
                            :class="
                                selectedTournamentId === t.id
                                    ? 'bg-[#172136] border-sky-400 shadow-lg shadow-sky-500/15'
                                    : 'bg-[#141b2b] border-slate-800 hover:border-slate-600'
                            "
                        >
                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span
                                        class="px-2 py-0.5 rounded-md text-[11px] font-bold uppercase"
                                        :class="
                                            t.status === 'open' ? 'bg-emerald-500/15 text-emerald-400' :
                                            t.status === 'in_progress' ? 'bg-sky-500/20 text-sky-300' :
                                            t.status === 'calculating' ? 'bg-amber-500/15 text-amber-300' :
                                            'bg-slate-700/70 text-slate-300'
                                        "
                                    >
                                        {{ t.status.replace('_', ' ') }}
                                    </span>
                                    <span class="text-xs font-semibold text-slate-400 uppercase">{{ t.mode }}</span>
                                </div>
                                <div class="font-display font-bold text-sm text-white leading-snug line-clamp-2">
                                    {{ t.title }}
                                </div>
                                <div class="text-xs text-slate-400">
                                    {{ t.registered_teams_count || 0 }} Teams • {{ t.total_matches }} Matches
                                    <span v-if="t.prize_pool" class="text-emerald-400 font-semibold">• {{ t.prize_pool }}</span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 pt-2 border-t border-slate-800/80" @click.stop>
                                <button
                                    type="button"
                                    @click="selectedTournamentId = t.id"
                                    class="flex-1 py-1.5 px-2.5 rounded-lg text-xs font-bold transition cursor-pointer"
                                    :class="selectedTournamentId === t.id ? 'bg-sky-500 text-white' : 'bg-slate-800 text-slate-300 hover:text-white'"
                                >
                                    {{ selectedTournamentId === t.id ? 'Managing' : 'Manage' }}
                                </button>
                                <button
                                    type="button"
                                    @click="selectedTournamentId = t.id; openEditTournament(t)"
                                    class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-bold text-cyan-300 inline-flex items-center gap-1 cursor-pointer"
                                >
                                    <Edit3 class="w-3.5 h-3.5" />
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    @click="deleteTournamentById(t)"
                                    title="Delete tournament"
                                    class="p-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/25 text-rose-400 cursor-pointer"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <div v-if="!selectedTournament" class="rounded-2xl card-esports p-10 text-center space-y-4">
                    <p class="text-slate-400">Create your first tournament to generate coupons and run matches.</p>
                    <button
                        type="button"
                        @click="openCreateTournament"
                        class="btn-neon px-6 py-3 rounded-xl text-sm font-bold text-slate-950 cursor-pointer"
                    >
                        + Create Tournament
                    </button>
                </div>

                <template v-else>
                    <!-- CARD 1: STATUS BAR + SETTINGS + LIVE LOBBY CODE (Exact Mockup Screen 5 Top Card) -->
                    <section class="rounded-2xl card-esports p-4 sm:p-6 space-y-4 sm:space-y-5">
                        <!-- 4-Pill Status Switcher (Single-Row Screen 5 Style) -->
                        <div class="grid grid-cols-4 gap-1 p-1 rounded-xl bg-[#0c1220] border border-slate-800">
                            <button
                                v-for="st in statuses"
                                :key="st.key"
                                type="button"
                                :disabled="updatingStatus"
                                @click="switchStatus(st.key)"
                                :class="[
                                    'py-2 px-1 sm:px-3 rounded-lg text-[10px] sm:text-xs font-extrabold uppercase tracking-tight transition cursor-pointer text-center leading-tight',
                                    selectedTournament.status === st.key
                                        ? 'bg-sky-500 text-white shadow-md shadow-sky-500/30'
                                        : 'text-slate-400 hover:text-white'
                                ]"
                            >
                                {{ st.label }}
                            </button>
                        </div>

                        <!-- Clean Info Row: Mode / Matches / Top Winners -->
                        <div class="grid grid-cols-3 gap-2 sm:gap-3">
                            <div class="rounded-xl bg-[#0c1220] border border-slate-800 px-2.5 py-2.5 sm:px-4 sm:py-3 min-w-0">
                                <div class="text-[10px] sm:text-xs text-slate-400 truncate">Mode</div>
                                <div class="text-xs sm:text-base font-extrabold text-white uppercase mt-0.5 truncate">{{ selectedTournament.mode }}</div>
                            </div>
                            <div class="rounded-xl bg-[#0c1220] border border-slate-800 px-2.5 py-2.5 sm:px-4 sm:py-3 min-w-0">
                                <div class="text-[10px] sm:text-xs text-slate-400 truncate">Matches</div>
                                <div class="text-xs sm:text-base font-extrabold text-white mt-0.5 whitespace-nowrap">
                                    {{ selectedTournament.total_matches }} <span class="text-[10px] sm:text-xs font-normal text-slate-500">(1–10)</span>
                                </div>
                            </div>
                            <div class="rounded-xl bg-[#0c1220] border border-slate-800 px-2.5 py-2.5 sm:px-4 sm:py-3 min-w-0">
                                <div class="text-[10px] sm:text-xs text-slate-400 truncate">Top Winners</div>
                                <div class="text-xs sm:text-base font-extrabold text-white mt-0.5 whitespace-nowrap">Top 1–{{ selectedTournament.winning_spots }}</div>
                            </div>
                        </div>

                        <!-- Lobby Code Input + Update Live Side-by-Side (Screen 5 Exact) -->
                        <div class="space-y-1.5">
                            <label class="block text-xs sm:text-sm font-semibold text-slate-300">
                                Live Private Lobby Code
                            </label>
                            <div class="flex items-center gap-2">
                                <input
                                    v-model="lobbyCodeInput"
                                    type="text"
                                    placeholder="e.g. CHIZ-8842"
                                    class="flex-1 min-w-0 input-esports rounded-xl px-3.5 py-2.5 sm:py-3 text-sm sm:text-base font-mono font-bold uppercase tracking-wider"
                                />
                                <button
                                    type="button"
                                    @click="saveLobbyCode"
                                    :disabled="updatingLobby"
                                    class="px-3.5 sm:px-5 py-2.5 sm:py-3 rounded-xl bg-[#1d2842] hover:bg-[#273556] border border-slate-600/80 text-[11px] sm:text-xs font-extrabold uppercase tracking-wider text-white transition cursor-pointer disabled:opacity-50 shrink-0 whitespace-nowrap"
                                >
                                    {{ updatingLobby ? 'Updating...' : 'Update Live' }}
                                </button>
                            </div>
                            <button
                                v-if="selectedTournament.status === 'final'"
                                type="button"
                                @click="downloadFinalPngFromAdmin"
                                class="w-full sm:w-auto mt-2 px-5 py-2.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 text-xs sm:text-sm font-extrabold uppercase tracking-wider inline-flex items-center justify-center gap-2 cursor-pointer"
                            >
                                <Download class="w-4 h-4" />
                                Download Official PNG
                            </button>
                        </div>

                        <!-- Quick Utility Links -->
                        <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-800 text-sm">
                            <div class="flex flex-wrap items-center gap-4">
                                <button
                                    type="button"
                                    @click="copyRegistrationUrl"
                                    class="inline-flex items-center gap-1.5 font-semibold text-cyan-400 hover:text-cyan-300 cursor-pointer"
                                >
                                    <Check v-if="copiedRegLink" class="w-4 h-4 text-emerald-400" />
                                    <Link2 v-else class="w-4 h-4" />
                                    {{ copiedRegLink ? 'Copied Join Link!' : 'Copy Registration Link' }}
                                </button>
                                <router-link
                                    :to="`/t/${selectedTournament.slug}/standings`"
                                    target="_blank"
                                    class="inline-flex items-center gap-1 font-semibold text-amber-300 hover:text-amber-200"
                                >
                                    Public Standings ↗
                                </router-link>
                            </div>
                            <button
                                type="button"
                                @click="deleteSelectedTournament"
                                class="text-rose-400 hover:text-rose-300 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                                Delete
                            </button>
                        </div>
                    </section>

                    <!-- Mobile: Stacked | Desktop (lg): Clean 2-Column Split (Coupons Left, Teams Right) -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <!-- CARD 2: UNIQUE COUPON GENERATOR (Exact Mockup Screen 5 Middle Card) -->
                    <section class="lg:col-span-5 rounded-2xl card-esports p-4 sm:p-6 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-display text-sm sm:text-base font-extrabold uppercase tracking-wider text-white flex items-center gap-1.5">
                                <Ticket class="w-4 h-4 text-cyan-400 shrink-0" />
                                Unique Coupon Generator
                            </h2>
                            <span class="text-xs text-slate-400">
                                <strong class="text-emerald-400">{{ couponSummary.available }}</strong> avail •
                                <strong class="text-rose-400">{{ couponSummary.used }}</strong> used
                            </span>
                        </div>

                        <!-- Clean 2-Row Controls: Inputs on Top, Full-Width Action Buttons Below (Zero Wrapping) -->
                        <div class="space-y-2.5">
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Code Prefix</label>
                                    <input
                                        v-model="genPrefix"
                                        type="text"
                                        maxlength="10"
                                        class="w-full input-esports rounded-xl px-3 py-2.5 text-sm font-mono font-bold uppercase"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Quantity (1–200)</label>
                                    <input
                                        v-model.number="genCount"
                                        type="number"
                                        min="1"
                                        max="200"
                                        class="w-full input-esports rounded-xl px-3 py-2.5 text-sm font-bold tabular-nums"
                                    />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="generateBulkCoupons"
                                    :disabled="generatingCoupons"
                                    class="btn-neon py-3 px-4 rounded-xl text-xs sm:text-sm font-extrabold uppercase tracking-wider text-[#08101e] whitespace-nowrap cursor-pointer disabled:opacity-50"
                                >
                                    {{ generatingCoupons ? 'Generating...' : '+ Generate Coupons' }}
                                </button>
                                <button
                                    type="button"
                                    @click="copyAllUnusedCoupons"
                                    :disabled="!unusedCodes.length"
                                    title="Copy all unused coupon codes"
                                    class="py-2.5 sm:py-3 px-4 rounded-xl bg-[#0c1220] hover:bg-slate-800 border border-slate-700 text-xs sm:text-sm font-bold text-cyan-300 inline-flex items-center justify-center gap-2 whitespace-nowrap cursor-pointer disabled:opacity-40"
                                >
                                    <Check v-if="copiedUnused" class="w-4 h-4 text-emerald-400" />
                                    <Copy v-else class="w-4 h-4" />
                                    {{ copiedUnused ? 'Copied!' : 'Copy All Unused' }}
                                </button>
                            </div>
                        </div>

                        <!-- Clean 2-Column Table Matching Screen 5 -->
                        <div class="rounded-xl bg-[#0c1220] border border-slate-800 overflow-hidden">
                            <div class="grid grid-cols-12 px-3.5 py-2 border-b border-slate-800 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                <span class="col-span-7">Code</span>
                                <span class="col-span-5 text-right">Status</span>
                            </div>

                            <div class="max-h-72 overflow-y-auto divide-y divide-slate-800/80">
                                <div v-if="!coupons.length" class="p-6 text-center text-xs sm:text-sm text-slate-500">
                                    No coupons generated yet.
                                </div>
                                <div
                                    v-for="c in coupons"
                                    :key="c.id"
                                    class="grid grid-cols-12 items-center px-3.5 py-2.5 text-xs sm:text-sm hover:bg-slate-800/30 transition gap-2"
                                >
                                    <div class="col-span-7 flex items-center gap-2 min-w-0">
                                        <span class="font-mono font-bold text-slate-100 select-all whitespace-nowrap">{{ c.code }}</span>
                                        <button
                                            v-if="!c.is_used"
                                            type="button"
                                            @click="copySingleCoupon(c.code)"
                                            class="text-slate-500 hover:text-cyan-300 cursor-pointer shrink-0"
                                        >
                                            <Check v-if="copiedSingleCode === c.code" class="w-3.5 h-3.5 text-emerald-400" />
                                            <Copy v-else class="w-3.5 h-3.5" />
                                        </button>
                                        <span v-if="c.team" class="text-[11px] text-slate-400 truncate">
                                            {{ c.team.team_name }}
                                        </span>
                                    </div>

                                    <div class="col-span-5 flex items-center justify-end gap-2.5 shrink-0">
                                        <span
                                            class="text-xs sm:text-sm font-bold whitespace-nowrap"
                                            :class="c.is_used ? 'text-rose-400' : 'text-emerald-400'"
                                        >
                                            {{ c.is_used ? 'Used' : 'Available' }}
                                        </span>
                                        <button
                                            v-if="!c.is_used"
                                            type="button"
                                            @click="deleteUnusedCoupon(c.id)"
                                            class="text-slate-500 hover:text-rose-400 cursor-pointer shrink-0"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- CARD 3: REGISTERED TEAMS (Exact Mockup Screen 5 Bottom Card) -->
                    <section class="lg:col-span-7 rounded-2xl card-esports p-4 sm:p-6 space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="font-display text-sm sm:text-base font-extrabold uppercase tracking-wider text-white flex items-center gap-1.5 min-w-0 truncate">
                                <Users class="w-4 h-4 text-cyan-400 shrink-0" />
                                <span class="truncate">Registered Teams ({{ activeTeams.length }})</span>
                            </h2>
                            <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-400 bg-emerald-500/10 border border-emerald-500/25 px-2.5 py-1 rounded-full shrink-0 whitespace-nowrap">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse" />
                                Live Sync
                            </span>
                        </div>

                        <div v-if="!activeTeams.length" class="rounded-xl bg-[#0c1220] border border-slate-800 p-8 text-center text-sm text-slate-500">
                            No teams registered yet.
                        </div>

                        <div v-else class="space-y-2.5 max-h-[540px] overflow-y-auto pr-1">
                            <div
                                v-for="team in activeTeams"
                                :key="team.team_id"
                                class="rounded-xl bg-[#0c1220] border border-slate-800 p-3.5 sm:p-4 space-y-2.5"
                            >
                                <div class="flex items-start justify-between gap-2.5">
                                    <div class="space-y-0.5 min-w-0 flex-1">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span class="text-sm sm:text-base font-extrabold text-cyan-400 tabular-nums shrink-0">{{ team.rank }}.</span>
                                            <span class="text-sm sm:text-base font-bold text-white truncate">{{ team.team_name }}</span>
                                            <span
                                                v-if="team.is_winner"
                                                class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-500/15 text-emerald-400 shrink-0 whitespace-nowrap"
                                            >
                                                Top {{ selectedTournament.winning_spots }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-slate-400 font-mono truncate">
                                            {{ (team.player_ids || []).join(' • ') }}
                                        </div>
                                        <div class="text-xs sm:text-sm text-slate-300">
                                            {{ team.total_kills }} Kills •
                                            <strong class="text-emerald-400">{{ formatPoints(team.total_points) }} PTS</strong>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button
                                            type="button"
                                            @click="openScoreModal(team)"
                                            class="px-2.5 sm:px-3.5 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px] sm:text-xs font-bold text-slate-200 inline-flex items-center gap-1 cursor-pointer whitespace-nowrap"
                                        >
                                            <Edit3 class="w-3.5 h-3.5" />
                                            <span>Scores</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="kickTeam(team)"
                                            class="px-2.5 sm:px-3.5 py-2 rounded-lg bg-rose-500/15 hover:bg-rose-500/25 border border-rose-500/45 text-[11px] sm:text-xs font-extrabold uppercase text-rose-300 inline-flex items-center gap-1 cursor-pointer whitespace-nowrap"
                                        >
                                            <span>Kick</span>
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </div>

                                <div v-if="team.matches?.length" class="flex flex-wrap gap-1.5 pt-2 border-t border-slate-800/80">
                                    <span
                                        v-for="m in team.matches"
                                        :key="m.match_number"
                                        class="px-2 py-0.5 rounded-md bg-[#131a2b] text-[11px] font-mono text-slate-300"
                                    >
                                        M{{ m.match_number }}: {{ m.kills }}K / #{{ m.placement }} ({{ formatPoints(m.points) }})
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Kicked Teams -->
                        <div v-if="kickedTeams.length" class="pt-4 border-t border-slate-800 space-y-2.5">
                            <div class="text-xs font-bold uppercase tracking-wider text-rose-400">
                                Kicked Teams ({{ kickedTeams.length }})
                            </div>
                            <div
                                v-for="kt in kickedTeams"
                                :key="kt.team_id"
                                class="rounded-xl bg-rose-950/20 border border-rose-500/30 px-4 py-3 flex items-center justify-between gap-3 text-sm"
                            >
                                <div class="min-w-0">
                                    <div class="font-semibold text-rose-200 line-through">{{ kt.team_name }}</div>
                                    <div class="text-xs text-rose-300/70 font-mono truncate">{{ (kt.player_ids || []).join(' • ') }}</div>
                                </div>
                                <button
                                    type="button"
                                    @click="restoreTeam(kt)"
                                    class="px-3.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-200 inline-flex items-center gap-1.5 cursor-pointer shrink-0"
                                >
                                    <RotateCcw class="w-3.5 h-3.5" />
                                    Restore
                                </button>
                            </div>
                        </div>
                    </section>
                    </div>
                </template>
            </template>

            <!-- ==================== TAB 2: CREATOR PROFILE ==================== -->
            <section v-else-if="activeTab === 'profile'" class="rounded-2xl card-esports p-6 space-y-6">
                <div>
                    <h2 class="font-display text-lg font-bold text-white">Creator Profile & Social Links</h2>
                    <p class="text-sm text-slate-400 mt-1">Updates your avatar, bio, and social channels on the Home Page.</p>
                </div>

                <form @submit.prevent="saveCreatorProfile" class="space-y-5">
                    <div class="flex flex-wrap items-center gap-4">
                        <div class="w-20 h-20 rounded-full overflow-hidden bg-[#0d1320] border-2 border-cyan-400/50 flex items-center justify-center shrink-0">
                            <img v-if="avatarPreview" :src="avatarPreview" alt="Avatar" class="w-full h-full object-cover" />
                            <span v-else class="font-display font-bold text-xl text-cyan-300">{{ (profile.brand_name || 'LA').slice(0, 2) }}</span>
                        </div>
                        <div class="space-y-2">
                            <label class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-sm font-semibold text-white cursor-pointer">
                                <Upload class="w-4 h-4 text-cyan-300" />
                                Upload Avatar
                                <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onAvatarSelected" />
                            </label>
                            <button
                                v-if="avatarPreview"
                                type="button"
                                @click="avatarPreview = null; avatarFile = null; removeAvatarFlag = true"
                                class="ml-3 text-sm text-rose-400 hover:underline cursor-pointer"
                            >
                                Remove
                            </button>
                            <p class="text-xs text-slate-500">JPG, PNG, or WEBP (Max 4MB)</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Brand Name</label>
                            <input v-model="profile.brand_name" type="text" required class="w-full input-esports rounded-xl px-4 py-2.5 text-sm" />
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Brand Subtitle</label>
                            <input v-model="profile.brand_subtitle" type="text" class="w-full input-esports rounded-xl px-4 py-2.5 text-sm" />
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Creator Handle</label>
                            <input v-model="profile.handle" type="text" required class="w-full input-esports rounded-xl px-4 py-2.5 text-sm" />
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Display Name</label>
                            <input v-model="profile.display_name" type="text" required class="w-full input-esports rounded-xl px-4 py-2.5 text-sm" />
                        </div>
                    </div>

                    <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-300 cursor-pointer">
                        <input v-model="profile.verified_badge" type="checkbox" class="rounded bg-slate-800 border-slate-600" />
                        Show Verified Blue Checkmark
                    </label>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Bio (English)</label>
                            <textarea v-model="profile.bio_en" rows="3" class="w-full input-esports rounded-xl px-4 py-2.5 text-sm" />
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Bio (Spanish)</label>
                            <textarea v-model="profile.bio_es" rows="3" class="w-full input-esports rounded-xl px-4 py-2.5 text-sm" />
                        </div>
                    </div>

                    <div class="space-y-3 pt-3 border-t border-slate-800">
                        <div>
                            <h3 class="text-sm font-bold text-white">Social & Streaming Links</h3>
                            <p class="text-xs text-slate-400 mt-0.5">Any platform with a link automatically shows its icon on your public Creator Profile (including Twitch, Kick, Facebook & CLAN).</p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div v-for="plat in ['tiktok', 'twitch', 'kick', 'youtube', 'instagram', 'facebook', 'x', 'discord', 'clan']" :key="plat" class="space-y-1">
                                <label class="text-xs font-semibold uppercase text-slate-400">
                                    {{ plat === 'clan' ? 'CLAN (Custom Button URL)' : plat }}
                                </label>
                                <input
                                    v-model="profile.social_links[plat]"
                                    type="text"
                                    inputmode="url"
                                    :placeholder="socialPlaceholders[plat]"
                                    class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm"
                                />
                            </div>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="savingProfile"
                        class="btn-neon px-6 py-3 rounded-xl font-bold text-sm text-slate-950 cursor-pointer disabled:opacity-50"
                    >
                        {{ savingProfile ? 'Saving...' : 'Save Creator Profile' }}
                    </button>
                </form>
            </section>

            <!-- ==================== TAB 3: SECURITY (OWNER-ONLY MASTER LOCK + ADMIN CREDENTIALS) ==================== -->
            <section v-else-if="activeTab === 'security'" class="rounded-2xl card-esports p-5 sm:p-6 max-w-md space-y-5">
                <!-- LOCKED STATE: Requires Owner Master PIN (and Master Email if configured in .env) -->
                <template v-if="!masterUnlocked">
                    <div class="space-y-2">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-500/15 border border-amber-400/35 text-amber-300 text-[11px] font-extrabold uppercase tracking-wider">
                            <Lock class="w-3.5 h-3.5" />
                            Owner-Only Protected Area
                        </div>
                        <h2 class="font-display text-lg font-bold text-white">Master Security Verification</h2>
                        <p class="text-xs sm:text-sm text-slate-400 leading-relaxed">
                            This section is protected with your separate Master Security credentials so helpers can manage tournaments without being able to change the admin email or password.
                        </p>
                    </div>

                    <form @submit.prevent="verifyMasterAccess" class="space-y-4">
                        <div v-if="masterEmailRequired" class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Master Owner Email *</label>
                            <input
                                v-model="masterAuth.master_email"
                                type="email"
                                required
                                placeholder="owner@yourdomain.com"
                                class="w-full input-esports rounded-xl px-4 py-2.5 text-sm"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Master Security PIN *</label>
                            <input
                                v-model="masterAuth.master_pin"
                                type="password"
                                required
                                autocomplete="off"
                                placeholder="Enter Owner Master PIN"
                                class="w-full input-esports rounded-xl px-4 py-2.5 text-sm font-mono tracking-widest"
                            />
                        </div>
                        <button
                            type="submit"
                            :disabled="verifyingMaster"
                            class="w-full btn-neon py-3 rounded-xl font-extrabold text-sm uppercase tracking-wider text-[#08101e] cursor-pointer disabled:opacity-50 inline-flex items-center justify-center gap-2"
                        >
                            <Unlock class="w-4 h-4" />
                            {{ verifyingMaster ? 'Verifying...' : 'Unlock Security Settings' }}
                        </button>
                    </form>
                </template>

                <!-- UNLOCKED STATE: Update Admin Email & Password -->
                <template v-else>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="inline-flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-emerald-400 mb-1">
                                <Unlock class="w-3.5 h-3.5" />
                                Owner Access Unlocked
                            </div>
                            <h2 class="font-display text-lg font-bold text-white">Admin Login Credentials</h2>
                            <p class="text-xs sm:text-sm text-slate-400 mt-0.5">
                                Update your admin email and/or password anytime. Stored securely encrypted in your database.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="lockMasterSecurity"
                            title="Lock Security Tab"
                            class="p-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-300 hover:text-amber-300 cursor-pointer shrink-0"
                        >
                            <Lock class="w-4 h-4" />
                        </button>
                    </div>

                    <form @submit.prevent="updateCredentials" class="space-y-4">
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Admin Email *</label>
                            <input
                                v-model="credForm.email"
                                type="email"
                                required
                                placeholder="admin@yourdomain.com"
                                class="w-full input-esports rounded-xl px-4 py-2.5 text-sm"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-sm font-semibold text-slate-300">Current Password *</label>
                            <input
                                v-model="credForm.current_password"
                                type="password"
                                required
                                placeholder="Required to confirm changes"
                                class="w-full input-esports rounded-xl px-4 py-2.5 text-sm"
                            />
                        </div>
                        <div class="pt-2 border-t border-slate-800 space-y-4">
                            <div class="space-y-1.5">
                                <label class="text-sm font-semibold text-slate-300">New Password <span class="text-xs font-normal text-slate-500">(optional, min 8 chars)</span></label>
                                <input
                                    v-model="credForm.new_password"
                                    type="password"
                                    minlength="8"
                                    placeholder="Leave blank to keep current password"
                                    class="w-full input-esports rounded-xl px-4 py-2.5 text-sm"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-sm font-semibold text-slate-300">Confirm New Password</label>
                                <input
                                    v-model="credForm.new_password_confirmation"
                                    type="password"
                                    :required="Boolean(credForm.new_password)"
                                    minlength="8"
                                    placeholder="Repeat new password"
                                    class="w-full input-esports rounded-xl px-4 py-2.5 text-sm"
                                />
                            </div>
                        </div>
                        <button
                            type="submit"
                            :disabled="savingCreds"
                            class="w-full btn-neon py-3 rounded-xl font-extrabold text-sm uppercase tracking-wider text-[#08101e] cursor-pointer disabled:opacity-50"
                        >
                            {{ savingCreds ? 'Updating...' : 'Save Admin Credentials' }}
                        </button>
                    </form>
                </template>
            </section>
        </main>

        <!-- ==================== CREATE / EDIT TOURNAMENT MODAL (MOBILE SHEET + STICKY FOOTER) ==================== -->
        <div
            v-if="showTournamentModal"
            class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-4 bg-black/80 backdrop-blur-sm"
            @click.self="showTournamentModal = false"
        >
            <div class="w-full max-w-xl rounded-t-3xl sm:rounded-2xl card-esports-glow max-h-[90dvh] flex flex-col overflow-hidden">
                <!-- Pinned Header -->
                <div class="shrink-0 px-5 sm:px-6 py-4 border-b border-slate-800 flex items-center justify-between">
                    <h3 class="font-display font-bold text-base text-white">
                        {{ editingTournamentId ? 'Edit Tournament' : 'Create Tournament' }}
                    </h3>
                    <button type="button" @click="showTournamentModal = false" class="p-2 rounded-xl bg-slate-800 text-slate-300 hover:text-white cursor-pointer">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Scrollable Form Body + Pinned Sticky Footer -->
                <form @submit.prevent="saveTournament" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                    <div class="flex-1 overflow-y-auto overscroll-contain p-5 sm:p-6 space-y-4">
                        <div class="space-y-2">
                            <label class="block text-xs sm:text-sm font-semibold text-slate-200">Tournament Banner Image</label>
                            <div v-if="bannerPreview" class="relative h-32 sm:h-36 rounded-xl overflow-hidden border border-slate-700">
                                <img :src="bannerPreview" alt="Banner Preview" class="w-full h-full object-cover" />
                                <button
                                    type="button"
                                    @click="bannerPreview = null; bannerFile = null; removeBannerFlag = true"
                                    class="absolute top-2 right-2 px-3 py-1 rounded-lg bg-black/80 text-xs font-semibold text-rose-300 cursor-pointer"
                                >
                                    Remove
                                </button>
                            </div>
                            <label class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs sm:text-sm font-semibold text-white cursor-pointer">
                                <Upload class="w-4 h-4 text-cyan-300" />
                                {{ bannerPreview ? 'Change Banner' : 'Upload Banner' }}
                                <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onBannerSelected" />
                            </label>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Tournament Title (English) *</label>
                                <input v-model="tForm.title" type="text" required placeholder="e.g. Warzone - Chizqueado Cup" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Tournament Title (Spanish)</label>
                                <input v-model="tForm.title_es" type="text" placeholder="e.g. Warzone - Copa Chizqueado" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                            </div>
                        </div>

                        <!-- Compact 2-Column Pairs on BOTH Mobile & Desktop -->
                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Game Label</label>
                                <input v-model="tForm.game_label" type="text" placeholder="BATTLE ROYALE" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Mode *</label>
                                <select v-model="tForm.mode" class="w-full input-esports rounded-xl px-3 py-2.5 text-sm font-semibold">
                                    <option value="solo">Solo (1 ID)</option>
                                    <option value="duo">Duo (2 IDs)</option>
                                    <option value="trio">Trio (3 IDs)</option>
                                    <option value="squad">Squad (4 IDs)</option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Matches (1–10) *</label>
                                <input v-model.number="tForm.total_matches" type="number" min="1" max="10" required class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm tabular-nums" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Winning Spots *</label>
                                <input v-model.number="tForm.winning_spots" type="number" min="1" max="50" required class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm tabular-nums" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Prize Pool</label>
                                <input v-model="tForm.prize_pool" type="text" placeholder="$1,200 USD" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Max Slots</label>
                                <input v-model="tForm.max_slots" type="number" min="2" max="500" placeholder="120" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm tabular-nums" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Start Date & Time</label>
                                <input v-model="tForm.starts_at" type="datetime-local" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Initial Lobby Code</label>
                                <input v-model="tForm.lobby_code" type="text" placeholder="CHIZ-8842" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm font-mono uppercase" />
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label class="text-xs sm:text-sm font-semibold text-slate-300">Discord Proof Channel Link</label>
                            <input v-model="tForm.discord_proof_url" type="url" placeholder="https://discord.gg/..." class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Description / Rules (English)</label>
                                <textarea v-model="tForm.description" rows="4" placeholder="Enter tournament format and rules in English..." class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs sm:text-sm font-semibold text-slate-300">Description / Rules (Spanish)</label>
                                <textarea v-model="tForm.description_es" rows="4" placeholder="Ingresa el formato y las reglas en español..." class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm" />
                            </div>
                        </div>
                    </div>

                    <!-- Pinned Sticky Bottom Action Bar (Always Visible on Mobile!) -->
                    <div class="shrink-0 px-5 sm:px-6 py-3.5 border-t border-slate-800 bg-[#141b2b] flex items-center justify-end gap-2.5">
                        <button type="button" @click="showTournamentModal = false" class="flex-1 sm:flex-none px-5 py-3 rounded-xl bg-slate-800 text-sm font-semibold text-slate-300 hover:text-white cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" :disabled="savingTournament" class="flex-[2] sm:flex-none btn-neon px-6 py-3 rounded-xl text-sm font-bold text-slate-950 cursor-pointer disabled:opacity-50">
                            {{ savingTournament ? 'Saving...' : (editingTournamentId ? 'Save Changes' : 'Create Tournament') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ==================== EDIT TEAM SCORES MODAL ==================== -->
        <div
            v-if="scoreModalTeam && selectedTournament"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm"
            @click.self="scoreModalTeam = null"
        >
            <div class="w-full max-w-md rounded-2xl card-esports-glow overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-semibold text-cyan-400">Edit Match Score</div>
                        <h3 class="font-bold text-base text-white">{{ scoreModalTeam.team_name }}</h3>
                    </div>
                    <button type="button" @click="scoreModalTeam = null" class="p-1.5 rounded-lg bg-slate-800 text-slate-300 hover:text-white cursor-pointer">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form @submit.prevent="saveAdminMatchScore" class="p-5 space-y-4">
                    <div class="space-y-2">
                        <label class="text-sm font-semibold text-slate-300">Select Match</label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="mNum in selectedTournament.total_matches"
                                :key="mNum"
                                type="button"
                                @click="editMatchNum = mNum"
                                :class="[
                                    'px-3.5 py-2 rounded-xl text-xs font-bold border cursor-pointer',
                                    editMatchNum === mNum
                                        ? 'bg-sky-500 text-white border-sky-400'
                                        : 'bg-[#0d1320] text-slate-400 border-slate-700'
                                ]"
                            >
                                Match {{ mNum }}
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <label class="text-sm font-semibold text-slate-300">Kills</label>
                            <input v-model.number="editKills" type="number" min="0" max="200" required class="w-full input-esports rounded-xl px-4 py-2.5 text-sm font-bold tabular-nums" />
                        </div>
                        <div class="space-y-1">
                            <label class="text-sm font-semibold text-slate-300">Placement</label>
                            <select v-model.number="editPlacement" class="w-full input-esports rounded-xl px-3.5 py-2.5 text-sm font-semibold">
                                <option v-for="p in 11" :key="p" :value="p">
                                    {{ p === 11 ? '11th+ (1.0x)' : `#${p} (${MULTIPLIERS[p].toFixed(1)}x)` }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="savingScore"
                        class="w-full btn-neon py-3 rounded-xl font-bold text-sm text-slate-950 cursor-pointer disabled:opacity-50"
                    >
                        {{ savingScore ? 'Saving...' : `Save Match ${editMatchNum}` }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
