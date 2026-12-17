export const MULTIPLIERS = {
    1: 3.0,
    2: 2.8,
    3: 2.6,
    4: 2.4,
    5: 2.2,
    6: 2.0,
    7: 1.8,
    8: 1.6,
    9: 1.4,
    10: 1.2,
    11: 1.0,
};

export function getMultiplier(placement) {
    const p = Number(placement) || 11;
    if (p <= 1) return 3.0;
    if (p >= 11) return 1.0;
    return MULTIPLIERS[p] ?? 1.0;
}

export function calculateMatchPoints(kills, placement) {
    const k = Math.max(0, Number(kills) || 0);
    const mult = getMultiplier(placement);
    return Math.round(k * mult * 100) / 100;
}

export function formatPoints(val) {
    const num = Number(val) || 0;
    return Number.isInteger(num) ? `${num}.0` : num.toFixed(1);
}
