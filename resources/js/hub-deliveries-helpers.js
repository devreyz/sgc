/**
 * SGC Hub — Helpers puros de navegação mensal e geometria de gráficos de linha.
 */

export function shiftMonthKey(monthKey, delta = 0) {
    const match = /^(\d{4})-(\d{2})$/.exec(String(monthKey ?? '').trim());
    if (!match) return null;
    const year = Number(match[1]);
    const monthIndex = Number(match[2]) - 1;
    if (monthIndex < 0 || monthIndex > 11) return null;

    const totalMonths = year * 12 + monthIndex + Math.trunc(Number(delta) || 0);
    if (totalMonths < 12 * 1000 || totalMonths > 12 * 9998 + 11) return null;

    const nextYear = Math.floor(totalMonths / 12);
    const nextMonth = (totalMonths % 12) + 1;
    return `${String(nextYear).padStart(4, '0')}-${String(nextMonth).padStart(2, '0')}`;
}

export function isCacheStale(fetchedAt, ttlMs = 20000, now = Date.now()) {
    if (!Number.isFinite(fetchedAt) || fetchedAt <= 0) return true;
    return now - fetchedAt >= ttlMs;
}

/**
 * Constrói pontos normalizados, path cúbico suave, área fechada e ticks horizontais
 * para um gráfico SVG de linhas responsivo.
 */
export function buildLineChartGeometry(items = [], options = {}) {
    const {
        width = 360,
        height = 160,
        padTop = 22,
        padRight = 18,
        padBottom = 28,
        padLeft = 28,
    } = options;

    const safeItems = Array.isArray(items) ? items : [];
    const innerW = Math.max(1, width - padLeft - padRight);
    const innerH = Math.max(1, height - padTop - padBottom);
    const baselineY = padTop + innerH;

    const rawMax = Math.max(0, ...safeItems.map((i) => Math.max(0, Number(i?.count || 0))));
    const maxVal = rawMax > 0 ? rawMax : 1;

    const yTicks = [0, 0.5, 1].map((ratio) => {
        const value = Math.round(maxVal * ratio);
        const y = Number((baselineY - ratio * innerH).toFixed(2));
        return { ratio, value, y };
    });

    if (!safeItems.length) {
        return { points: [], linePath: '', areaPath: '', baselineY, maxVal, yTicks };
    }

    const points = safeItems.map((item, idx) => {
        const count = Math.max(0, Number(item?.count || 0));
        const quantity = Number(item?.quantity || 0);
        const x = safeItems.length === 1
            ? padLeft + innerW / 2
            : padLeft + (idx / (safeItems.length - 1)) * innerW;
        const y = rawMax === 0
            ? baselineY
            : baselineY - (count / maxVal) * innerH;
        return {
            index: idx,
            label: String(item?.label ?? ''),
            count,
            quantity,
            x: Number(x.toFixed(2)),
            y: Number(y.toFixed(2)),
        };
    });

    let linePath = `M ${points[0].x} ${points[0].y}`;
    if (points.length === 1) {
        linePath = `M ${padLeft} ${points[0].y} L ${width - padRight} ${points[0].y}`;
    } else {
        for (let i = 0; i < points.length - 1; i++) {
            const p0 = points[i];
            const p1 = points[i + 1];
            const midX = Number(((p0.x + p1.x) / 2).toFixed(2));
            linePath += ` C ${midX} ${p0.y}, ${midX} ${p1.y}, ${p1.x} ${p1.y}`;
        }
    }

    const firstX = points.length === 1 ? padLeft : points[0].x;
    const lastX = points.length === 1 ? width - padRight : points[points.length - 1].x;
    const areaPath = `${linePath} L ${lastX} ${baselineY} L ${firstX} ${baselineY} Z`;

    return { points, linePath, areaPath, baselineY, maxVal, yTicks };
}
