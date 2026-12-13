import axios from 'axios';

export const api = axios.create({
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
    },
});

export function adminHeaders() {
    const token = localStorage.getItem('livearena_admin_token');
    return token ? { Authorization: `Bearer ${token}` } : {};
}

export function captainHeaders(slug) {
    try {
        const sessions = JSON.parse(localStorage.getItem('livearena_captain_sessions') || '{}');
        const token = sessions[slug];
        return token ? { 'X-Captain-Token': token } : {};
    } catch {
        return {};
    }
}
