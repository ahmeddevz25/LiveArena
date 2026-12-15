import { defineStore } from 'pinia';
import { translations } from '@/i18n/translations';

const LANG_KEY = 'livearena_lang';
const SESSIONS_KEY = 'livearena_captain_sessions';
const ADMIN_TOKEN_KEY = 'livearena_admin_token';

function loadSessions() {
    try {
        return JSON.parse(localStorage.getItem(SESSIONS_KEY) || '{}');
    } catch {
        return {};
    }
}

export const useAppStore = defineStore('app', {
    state: () => ({
        lang: localStorage.getItem(LANG_KEY) || 'es',
        captainSessions: loadSessions(),
        adminToken: localStorage.getItem(ADMIN_TOKEN_KEY) || null,
        adminUser: null,
        creatorProfile: null,
        serverOffsetMs: 0,
        toast: null,
        toastTimer: null,
    }),

    getters: {
        isAdminAuthenticated: (state) => Boolean(state.adminToken),
        hasCaptainSession: (state) => (slug) => Boolean(state.captainSessions[slug]),
        getCaptainToken: (state) => (slug) => state.captainSessions[slug] || null,
    },

    actions: {
        setLang(lang) {
            this.lang = lang === 'es' ? 'es' : 'en';
            localStorage.setItem(LANG_KEY, this.lang);
        },

        syncServerTime(isoString) {
            if (!isoString) return;
            const serverMs = new Date(isoString).getTime();
            if (!Number.isNaN(serverMs)) {
                this.serverOffsetMs = serverMs - Date.now();
            }
        },

        t(key, params = {}) {
            const dict = translations[this.lang] || translations.en;
            const parts = key.split('.');
            let value = dict;
            for (const part of parts) {
                value = value?.[part];
            }
            if (typeof value !== 'string') {
                return value ?? key;
            }
            return Object.entries(params).reduce(
                (str, [k, v]) => str.replaceAll(`{${k}}`, String(v)),
                value
            );
        },

        tTitle(tournament) {
            if (!tournament) return '';
            return this.lang === 'es'
                ? (tournament.title_es || tournament.title || '')
                : (tournament.title || tournament.title_es || '');
        },

        tDesc(tournament) {
            if (!tournament) return '';
            return this.lang === 'es'
                ? (tournament.description_es || tournament.description || '')
                : (tournament.description || tournament.description_es || '');
        },

        saveCaptainSession(slug, token) {
            this.captainSessions = { ...this.captainSessions, [slug]: token };
            localStorage.setItem(SESSIONS_KEY, JSON.stringify(this.captainSessions));
        },

        clearCaptainSession(slug) {
            const next = { ...this.captainSessions };
            delete next[slug];
            this.captainSessions = next;
            localStorage.setItem(SESSIONS_KEY, JSON.stringify(next));
        },

        setAdminAuth(token, user = null) {
            this.adminToken = token;
            this.adminUser = user;
            if (token) {
                localStorage.setItem(ADMIN_TOKEN_KEY, token);
            } else {
                localStorage.removeItem(ADMIN_TOKEN_KEY);
            }
        },

        showToast(message, type = 'success', title = null) {
            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }
            this.toast = {
                id: Date.now(),
                message,
                type,
                title: title || (type === 'error' ? 'Action Failed' : 'Success'),
            };
            this.toastTimer = setTimeout(() => {
                this.toast = null;
            }, 3800);
        },

        dismissToast() {
            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }
            this.toast = null;
        },
    },
});
