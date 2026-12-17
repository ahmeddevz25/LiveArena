import { formatPoints } from './scoring';

function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
}

function truncateText(ctx, text, maxWidth) {
    if (!text) return '';
    if (ctx.measureText(text).width <= maxWidth) return text;
    let out = text;
    while (out.length > 0 && ctx.measureText(`${out}...`).width > maxWidth) {
        out = out.slice(0, -1);
    }
    return `${out}...`;
}

function formatParticipants(row) {
    if (!row) return '';
    const ids = Array.isArray(row.player_ids)
        ? row.player_ids.map((id) => String(id).trim()).filter(Boolean)
        : [];
    if (ids.length) return ids.join(' • ');
    return row.captain_id ? String(row.captain_id).trim() : '';
}

/**
 * Generates a crisp, shareable dark esports PNG image of final standings
 * including participant names/IDs alongside every team & podium card.
 * Returns a data URL (image/png).
 */
export async function generateStandingsPng({ tournament, standings, profile, lang = 'en' }) {
    const width = 1080;
    const rowsToShow = standings.slice(0, 12);
    const rowHeight = 68;
    const rowStride = 76;
    const height = Math.max(1320, 650 + rowsToShow.length * rowStride + 120);

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');

    // 1. Background dark gradient + ambient glow
    const bgGrad = ctx.createLinearGradient(0, 0, 0, height);
    bgGrad.addColorStop(0, '#0b1020');
    bgGrad.addColorStop(0.5, '#090d16');
    bgGrad.addColorStop(1, '#0d1324');
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, width, height);

    // Top radial purple glow
    const glow1 = ctx.createRadialGradient(width * 0.5, 80, 10, width * 0.5, 80, 560);
    glow1.addColorStop(0, 'rgba(139, 92, 246, 0.28)');
    glow1.addColorStop(1, 'rgba(139, 92, 246, 0)');
    ctx.fillStyle = glow1;
    ctx.fillRect(0, 0, width, 640);

    // Subtle cyan side glow
    const glow2 = ctx.createRadialGradient(width * 0.85, 340, 10, width * 0.85, 340, 420);
    glow2.addColorStop(0, 'rgba(34, 211, 238, 0.16)');
    glow2.addColorStop(1, 'rgba(34, 211, 238, 0)');
    ctx.fillStyle = glow2;
    ctx.fillRect(0, 0, width, 800);

    // Top accent neon line
    const topBarGrad = ctx.createLinearGradient(0, 0, width, 0);
    topBarGrad.addColorStop(0, '#8b5cf6');
    topBarGrad.addColorStop(0.5, '#6366f1');
    topBarGrad.addColorStop(1, '#22d3ee');
    ctx.fillStyle = topBarGrad;
    ctx.fillRect(0, 0, width, 8);

    // 2. Brand Header
    const brandName = (profile?.brand_name || 'CHIZQUEADO').toUpperCase();
    const handle = profile?.handle || '@chizqueado';

    ctx.textAlign = 'center';
    ctx.fillStyle = '#22d3ee';
    ctx.font = '800 24px Inter, sans-serif';
    ctx.fillText(`${brandName}  •  ${handle}`, width / 2, 68);

    // Title
    const localizedTitle = lang === 'es'
        ? (tournament?.title_es || tournament?.title || 'TORNEO')
        : (tournament?.title || tournament?.title_es || 'TOURNAMENT');
    ctx.fillStyle = '#ffffff';
    ctx.font = '900 44px Inter, sans-serif';
    ctx.fillText(truncateText(ctx, localizedTitle.toUpperCase(), width - 120), width / 2, 130);

    // Subtitle badge
    const modeStr = (tournament?.mode || 'solo').toUpperCase();
    const matchStr = `${tournament?.total_matches || 0} ${lang === 'es' ? 'PARTIDAS' : 'MATCHES'}`;
    const prizeStr = tournament?.prize_pool ? `  •  ${tournament.prize_pool}` : '';
    const subtitle = `${modeStr}  •  ${matchStr}${prizeStr}`;

    ctx.fillStyle = '#94a3b8';
    ctx.font = '600 22px Inter, sans-serif';
    ctx.fillText(subtitle, width / 2, 172);

    // "FINAL STANDINGS" pill
    const pillLabel = lang === 'es' ? 'TABLA FINAL OFICIAL' : 'OFFICIAL FINAL STANDINGS';
    roundRect(ctx, width / 2 - 190, 194, 380, 42, 21);
    ctx.fillStyle = 'rgba(34, 211, 238, 0.14)';
    ctx.fill();
    ctx.strokeStyle = 'rgba(34, 211, 238, 0.45)';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    ctx.fillStyle = '#67e8f9';
    ctx.font = '800 18px Inter, sans-serif';
    ctx.fillText(pillLabel, width / 2, 221);

    // 3. Top 3 Podium Showcase Box (with Participant IDs)
    const podiumX = 64;
    const podiumY = 262;
    const podiumW = width - 128;
    const podiumH = 294;

    roundRect(ctx, podiumX, podiumY, podiumW, podiumH, 24);
    const podBg = ctx.createLinearGradient(podiumX, podiumY, podiumX, podiumY + podiumH);
    podBg.addColorStop(0, 'rgba(30, 38, 60, 0.92)');
    podBg.addColorStop(1, 'rgba(17, 23, 38, 0.95)');
    ctx.fillStyle = podBg;
    ctx.fill();
    ctx.strokeStyle = 'rgba(245, 158, 11, 0.45)';
    ctx.lineWidth = 2;
    ctx.stroke();

    const top1 = standings[0];
    const top2 = standings[1];
    const top3 = standings[2];

    const podiumCards = [
        { team: top2, rank: 2, x: podiumX + 32, y: podiumY + 52, w: 280, h: 214, accent: '#cbd5e1', bg: 'rgba(148, 163, 184, 0.16)', border: 'rgba(203, 213, 225, 0.45)' },
        { team: top1, rank: 1, x: podiumX + 336, y: podiumY + 24, w: 280, h: 242, accent: '#fbbf24', bg: 'rgba(251, 191, 36, 0.18)', border: 'rgba(251, 191, 36, 0.72)' },
        { team: top3, rank: 3, x: podiumX + 640, y: podiumY + 62, w: 280, h: 204, accent: '#fb923c', bg: 'rgba(251, 146, 60, 0.16)', border: 'rgba(251, 146, 60, 0.45)' },
    ];

    for (const card of podiumCards) {
        roundRect(ctx, card.x, card.y, card.w, card.h, 18);
        ctx.fillStyle = card.bg;
        ctx.fill();
        ctx.strokeStyle = card.border;
        ctx.lineWidth = card.rank === 1 ? 2.5 : 1.5;
        ctx.stroke();

        // Medal circle
        const cx = card.x + card.w / 2;
        const cy = card.y + 44;
        ctx.beginPath();
        ctx.arc(cx, cy, 25, 0, Math.PI * 2);
        ctx.fillStyle = card.accent;
        ctx.fill();

        ctx.fillStyle = '#090d16';
        ctx.font = '900 23px Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(`#${card.rank}`, cx, cy + 8);

        if (card.team) {
            ctx.fillStyle = '#ffffff';
            ctx.font = card.rank === 1 ? '800 24px Inter, sans-serif' : '700 21px Inter, sans-serif';
            ctx.fillText(truncateText(ctx, card.team.team_name, card.w - 28), cx, cy + 62);

            const playersText = formatParticipants(card.team);
            if (playersText) {
                ctx.fillStyle = '#94a3b8';
                ctx.font = '500 14px Inter, sans-serif';
                ctx.fillText(truncateText(ctx, playersText, card.w - 24), cx, cy + 86);
            }

            ctx.fillStyle = card.accent;
            ctx.font = '900 25px Inter, sans-serif';
            ctx.fillText(`${formatPoints(card.team.total_points)} PTS`, cx, cy + 120);

            ctx.fillStyle = '#cbd5e1';
            ctx.font = '600 16px Inter, sans-serif';
            ctx.fillText(`${card.team.total_kills} KILLS`, cx, cy + 146);
        } else {
            ctx.fillStyle = '#64748b';
            ctx.font = '600 20px Inter, sans-serif';
            ctx.fillText('—', cx, cy + 84);
        }
    }

    // 4. Standings Table (Team + Participant Names/IDs)
    const tableX = 64;
    let tableY = 592;
    const tableW = width - 128;

    // Header row
    ctx.fillStyle = '#64748b';
    ctx.font = '700 17px Inter, sans-serif';
    ctx.textAlign = 'left';
    ctx.fillText('#', tableX + 24, tableY);
    ctx.fillText(lang === 'es' ? 'EQUIPO / PARTICIPANTES' : 'TEAM / PARTICIPANTS', tableX + 100, tableY);
    ctx.textAlign = 'right';
    ctx.fillText('KILLS', tableX + tableW - 220, tableY);
    ctx.fillText(lang === 'es' ? 'PUNTOS' : 'POINTS', tableX + tableW - 24, tableY);

    tableY += 18;

    rowsToShow.forEach((row, idx) => {
        const y = tableY + idx * rowStride;
        const isWinner = row.is_winner;

        roundRect(ctx, tableX, y, tableW, rowHeight, 12);
        if (row.rank === 1) {
            ctx.fillStyle = 'rgba(251, 191, 36, 0.14)';
            ctx.strokeStyle = 'rgba(251, 191, 36, 0.45)';
        } else if (row.rank === 2) {
            ctx.fillStyle = 'rgba(203, 213, 225, 0.11)';
            ctx.strokeStyle = 'rgba(203, 213, 225, 0.35)';
        } else if (row.rank === 3) {
            ctx.fillStyle = 'rgba(251, 146, 60, 0.11)';
            ctx.strokeStyle = 'rgba(251, 146, 60, 0.35)';
        } else if (isWinner) {
            ctx.fillStyle = 'rgba(34, 211, 238, 0.08)';
            ctx.strokeStyle = 'rgba(34, 211, 238, 0.28)';
        } else {
            ctx.fillStyle = 'rgba(20, 28, 46, 0.85)';
            ctx.strokeStyle = 'rgba(51, 65, 85, 0.4)';
        }
        ctx.fill();
        ctx.lineWidth = 1.2;
        ctx.stroke();

        // Rank
        ctx.textAlign = 'left';
        ctx.fillStyle = row.rank === 1 ? '#fbbf24' : row.rank === 2 ? '#e2e8f0' : row.rank === 3 ? '#fb923c' : isWinner ? '#38bdf8' : '#94a3b8';
        ctx.font = '800 22px Inter, sans-serif';
        ctx.fillText(`#${row.rank}`, tableX + 22, y + 42);

        // Team Name + Participant Names/IDs
        const participants = formatParticipants(row);
        ctx.fillStyle = '#f8fafc';
        ctx.font = '700 21px Inter, sans-serif';
        ctx.fillText(
            truncateText(ctx, row.team_name, 520),
            tableX + 100,
            participants ? y + 30 : y + 42
        );

        if (participants) {
            ctx.fillStyle = '#94a3b8';
            ctx.font = '500 15px Inter, sans-serif';
            ctx.fillText(truncateText(ctx, participants, 530), tableX + 100, y + 54);
        }

        // Kills
        ctx.textAlign = 'right';
        ctx.fillStyle = '#cbd5e1';
        ctx.font = '700 21px Inter, sans-serif';
        ctx.fillText(`${row.total_kills}`, tableX + tableW - 220, y + 42);

        // Points
        ctx.fillStyle = isWinner ? '#34d399' : '#f1f5f9';
        ctx.font = '800 22px Inter, sans-serif';
        ctx.fillText(`${formatPoints(row.total_points)} PTS`, tableX + tableW - 24, y + 42);
    });

    // 5. Footer
    ctx.textAlign = 'center';
    ctx.fillStyle = '#64748b';
    ctx.font = '600 18px Inter, sans-serif';
    const footerText = lang === 'es'
        ? `${brandName} • Tabla Oficial Publicada • Top ${tournament?.winning_spots || 3} Ganadores`
        : `${brandName} • Official Standings Published • Top ${tournament?.winning_spots || 3} Winners`;
    ctx.fillText(footerText, width / 2, height - 38);

    return canvas.toDataURL('image/png');
}
