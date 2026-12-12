/**
 * Dizoora ERP - Dashboard Charts Engine (dependency-free, canvas)
 * - Reads the active theme colours from CSS variables
 * - Crisp on HiDPI screens, redraws on resize (no cumulative scaling)
 * - Hover tooltips on every chart
 *
 * API
 *   DizooraCharts.drawLineChart(id, labels, data, data2?, {name, name2, color, color2})
 *   DizooraCharts.drawBarChart(id, labels, [{name, color, data}])
 *   DizooraCharts.drawHBarChart(id, [{label, value, color}], {currency})
 *   DizooraCharts.drawDonutChart(id, [{label, value, color}], {currency, centerLabel})
 */
(function () {
    const PALETTE = ['#0EA5E9', '#10B981', '#8B5CF6', '#F59E0B', '#F43F5E', '#0D9488'];
    const registry = {};
    let tip = null;
    let resizeTimer = null;

    /* ---------- helpers ---------- */
    const cssVar = (name, fallback) =>
        getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;

    function theme() {
        return {
            accent: cssVar('--color-accent', '#0EA5E9'),
            teal: cssVar('--color-accent-teal', '#10B981'),
            sub: cssVar('--color-text-subtle', '#64748B'),
            main: cssVar('--color-text-main', '#0F172A'),
            grid: cssVar('--color-border', '#E2E8F0'),
            card: cssVar('--color-card', '#FFFFFF')
        };
    }

    function rgba(color, a) {
        let c = (color || '').trim();
        if (c[0] !== '#') return c;
        if (c.length === 4) c = '#' + c[1] + c[1] + c[2] + c[2] + c[3] + c[3];
        const n = parseInt(c.slice(1), 16);
        return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
    }

    // The workspace currency comes from the page (see includes/footer.php).
    const CURRENCY = (typeof window !== 'undefined' && window.DIZOORA_CURRENCY) ? String(window.DIZOORA_CURRENCY) : 'PKR';
    const money = v => CURRENCY + ' ' + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function short(v, currency) {
        const p = currency ? CURRENCY + ' ' : '';
        if (v >= 1e6) return p + (v / 1e6).toFixed(1).replace(/\.0$/, '') + 'M';
        if (v >= 1e3) return p + (v / 1e3).toFixed(v >= 1e4 ? 0 : 1).replace(/\.0$/, '') + 'k';
        return p + Math.round(v);
    }

    // Max is always 4 x a "nice" step, so the 4 grid lines land on clean values
    function niceMax(v) {
        if (v <= 0) return 4;
        const raw = v / 4;
        const pow = Math.pow(10, Math.floor(Math.log10(raw)));
        const f = raw / pow;
        const steps = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10];
        const nice = steps.find(x => x >= f - 1e-9) || 10;
        return nice * pow * 4;
    }

    function setup(id) {
        const canvas = document.getElementById(id);
        if (!canvas) return null;
        const rect = canvas.getBoundingClientRect();
        if (!rect.width || !rect.height) return null;
        const dpr = window.devicePixelRatio || 1;
        canvas.width = Math.round(rect.width * dpr);
        canvas.height = Math.round(rect.height * dpr);
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, rect.width, rect.height);
        return { canvas, ctx, w: rect.width, h: rect.height };
    }

    function showTip(html, x, y) {
        if (!tip) {
            tip = document.createElement('div');
            tip.className = 'dz-tooltip';
            document.body.appendChild(tip);
        }
        if (html === null) { tip.style.opacity = 0; return; }
        tip.innerHTML = html;
        tip.style.opacity = 1;
        const r = tip.getBoundingClientRect();
        let left = x + 14, top = y - r.height - 10;
        if (left + r.width > window.innerWidth - 8) left = x - r.width - 14;
        if (top < 8) top = y + 16;
        tip.style.left = left + 'px';
        tip.style.top = top + 'px';
    }

    const dot = c => `<span class="dz-dot" style="background:${c}"></span>`;

    function emptyState(s, t, text) {
        s.ctx.fillStyle = t.sub;
        s.ctx.font = '500 12px Inter, sans-serif';
        s.ctx.textAlign = 'center';
        s.ctx.textBaseline = 'middle';
        s.ctx.fillText(text || 'No data yet', s.w / 2, s.h / 2);
    }

    /** Wires a render(s, hoverIdx) -> {hit(x,y)} function to a canvas. */
    function mount(id, render) {
        const probe = document.getElementById(id);
        if (!probe) return;
        const state = { hover: -1, geo: null };

        const draw = () => {
            const s = setup(id);
            if (!s) return;
            state.geo = render(s, state.hover) || {};
        };

        registry[id] = draw;
        draw();

        probe.onmousemove = e => {
            if (!state.geo || !state.geo.hit) return;
            const r = probe.getBoundingClientRect();
            const hit = state.geo.hit(e.clientX - r.left, e.clientY - r.top);
            const idx = hit ? hit.idx : -1;
            if (idx !== state.hover) { state.hover = idx; draw(); }
            hit ? showTip(hit.html, e.clientX, e.clientY) : showTip(null);
        };
        probe.onmouseleave = () => {
            if (state.hover !== -1) { state.hover = -1; draw(); }
            showTip(null);
        };
    }

    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => Object.values(registry).forEach(fn => fn()), 120);
    });

    function roundedTopBar(ctx, x, y, w, h, r) {
        r = Math.min(r, w / 2, h);
        ctx.beginPath();
        ctx.moveTo(x, y + h);
        ctx.lineTo(x, y + r);
        ctx.quadraticCurveTo(x, y, x + r, y);
        ctx.lineTo(x + w - r, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + r);
        ctx.lineTo(x + w, y + h);
        ctx.closePath();
    }

    function drawAxes(s, t, labels, max, pad, currency) {
        const { ctx, w, h } = s;
        ctx.font = '500 10.5px Inter, sans-serif';
        ctx.lineWidth = 1;
        const steps = 4;
        for (let i = 0; i <= steps; i++) {
            const y = h - pad.b - (i * (h - pad.t - pad.b)) / steps;
            ctx.strokeStyle = t.grid;
            ctx.setLineDash(i === 0 ? [] : [3, 4]);
            ctx.beginPath();
            ctx.moveTo(pad.l, y);
            ctx.lineTo(w - pad.r, y);
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.fillStyle = t.sub;
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            ctx.fillText(short((i * max) / steps, currency), pad.l - 8, y);
        }
    }

    /* ---------- LINE / AREA ---------- */
    function drawLineChart(id, labels, data, data2, opts) {
        opts = opts || {};
        mount(id, (s, hover) => {
            const t = theme();
            const { ctx, w, h } = s;
            const series = [
                { name: opts.name || 'Primary', color: opts.color || t.accent, data: data }
            ];
            if (data2) series.push({ name: opts.name2 || 'Secondary', color: opts.color2 || '#8B5CF6', data: data2 });

            const all = series.flatMap(x => x.data);
            const max = niceMax(Math.max(...all, 0));
            // Room on the left for labels such as "PKR 250k".
            const pad = { l: Math.max(40, CURRENCY.length * 9 + 34), r: 12, t: 10, b: 24 };
            const n = labels.length;
            const stepX = n > 1 ? (w - pad.l - pad.r) / (n - 1) : 0;
            const xAt = i => (n > 1 ? pad.l + i * stepX : (pad.l + w - pad.r) / 2);
            const yAt = v => h - pad.b - (v / max) * (h - pad.t - pad.b);

            drawAxes(s, t, labels, max, pad, true);

            ctx.font = '500 10.5px Inter, sans-serif';
            ctx.fillStyle = t.sub;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'alphabetic';
            labels.forEach((l, i) => ctx.fillText(l, xAt(i), h - 7));

            if (hover >= 0) {
                ctx.strokeStyle = rgba(t.sub, 0.45);
                ctx.setLineDash([3, 3]);
                ctx.beginPath();
                ctx.moveTo(xAt(hover), pad.t);
                ctx.lineTo(xAt(hover), h - pad.b);
                ctx.stroke();
                ctx.setLineDash([]);
            }

            // secondary first so the primary sits on top
            series.slice().reverse().forEach(sr => {
                const pts = sr.data.map((v, i) => ({ x: xAt(i), y: yAt(v) }));
                const curve = () => {
                    ctx.moveTo(pts[0].x, pts[0].y);
                    for (let i = 0; i < pts.length - 1; i++) {
                        const mx = (pts[i].x + pts[i + 1].x) / 2;
                        ctx.bezierCurveTo(mx, pts[i].y, mx, pts[i + 1].y, pts[i + 1].x, pts[i + 1].y);
                    }
                };

                if (pts.length > 1) {
                    ctx.beginPath();
                    curve();
                    ctx.lineTo(pts[pts.length - 1].x, h - pad.b);
                    ctx.lineTo(pts[0].x, h - pad.b);
                    ctx.closePath();
                    const g = ctx.createLinearGradient(0, pad.t, 0, h - pad.b);
                    g.addColorStop(0, rgba(sr.color, 0.30));
                    g.addColorStop(1, rgba(sr.color, 0.02));
                    ctx.fillStyle = g;
                    ctx.fill();

                    ctx.beginPath();
                    curve();
                    ctx.strokeStyle = sr.color;
                    ctx.lineWidth = 2.5;
                    ctx.lineJoin = 'round';
                    ctx.stroke();
                }

                pts.forEach((p, i) => {
                    const active = i === hover;
                    ctx.beginPath();
                    ctx.arc(p.x, p.y, active ? 5.5 : 3.5, 0, Math.PI * 2);
                    ctx.fillStyle = t.card;
                    ctx.fill();
                    ctx.lineWidth = 2;
                    ctx.strokeStyle = sr.color;
                    ctx.stroke();
                });
            });

            return {
                hit: (x, y) => {
                    if (y < 0 || y > h) return null;
                    let idx = n > 1 ? Math.round((x - pad.l) / stepX) : 0;
                    idx = Math.max(0, Math.min(n - 1, idx));
                    if (Math.abs(x - xAt(idx)) > Math.max(stepX / 2, 20)) return null;
                    const rows = series.map(sr => `${dot(sr.color)}${sr.name}: <b>${money(sr.data[idx])}</b>`).join('<br>');
                    return { idx, html: `<b>${labels[idx]}</b><br>${rows}` };
                }
            };
        });
    }

    /* ---------- GROUPED BARS ---------- */
    function drawBarChart(id, labels, seriesList, opts) {
        opts = opts || {};
        // Count charts pass { currency: false }.
        const currency = opts.currency !== false;
        mount(id, (s, hover) => {
            const t = theme();
            const { ctx, w, h } = s;
            const all = seriesList.flatMap(x => x.data);
            const max = niceMax(Math.max(...all, 0));
            // Room on the left for labels such as "PKR 250k".
            const pad = { l: currency ? Math.max(40, CURRENCY.length * 9 + 34) : 40, r: 10, t: 10, b: 24 };
            const n = labels.length;
            const groupW = (w - pad.l - pad.r) / n;
            const barW = Math.min(24, (groupW * 0.68) / seriesList.length);
            const gap = 4;
            const yAt = v => h - pad.b - (v / max) * (h - pad.t - pad.b);

            drawAxes(s, t, labels, max, pad, currency);

            labels.forEach((l, i) => {
                const gx = pad.l + i * groupW;
                if (i === hover) {
                    ctx.fillStyle = rgba(t.accent, 0.07);
                    ctx.fillRect(gx + 2, pad.t, groupW - 4, h - pad.t - pad.b);
                }
                const totalW = seriesList.length * barW + (seriesList.length - 1) * gap;
                let x = gx + (groupW - totalW) / 2;
                seriesList.forEach(sr => {
                    const v = sr.data[i];
                    const top = yAt(v);
                    const bh = Math.max(h - pad.b - top, v > 0 ? 2 : 0);
                    if (bh > 0) {
                        const g = ctx.createLinearGradient(0, top, 0, h - pad.b);
                        g.addColorStop(0, sr.color);
                        g.addColorStop(1, rgba(sr.color, 0.55));
                        ctx.fillStyle = g;
                        roundedTopBar(ctx, x, h - pad.b - bh, barW, bh, 5);
                        ctx.fill();
                    }
                    x += barW + gap;
                });
                ctx.fillStyle = t.sub;
                ctx.font = '500 10.5px Inter, sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'alphabetic';
                ctx.fillText(l, gx + groupW / 2, h - 7);
            });

            return {
                hit: (x, y) => {
                    if (y < 0 || y > h || x < pad.l || x > w - pad.r) return null;
                    const idx = Math.min(n - 1, Math.floor((x - pad.l) / groupW));
                    const rows = seriesList.map(sr => `${dot(sr.color)}${sr.name}: <b>${currency ? money(sr.data[idx]) : Number(sr.data[idx]).toLocaleString()}</b>`).join('<br>');
                    return { idx, html: `<b>${labels[idx]}</b><br>${rows}` };
                }
            };
        });
    }

    /* ---------- HORIZONTAL BARS (rankings) ---------- */
    function drawHBarChart(id, items, opts) {
        opts = opts || {};
        mount(id, (s, hover) => {
            const t = theme();
            const { ctx, w, h } = s;
            if (!items.length || items.every(i => !i.value)) { emptyState(s, t, opts.empty || 'No data yet'); return {}; }

            const max = Math.max(...items.map(i => i.value), 1);
            const rowH = h / items.length;
            const barH = 8;
            const fmt = v => (opts.currency ? money(v) : Number(v).toLocaleString());

            items.forEach((it, i) => {
                const color = it.color || PALETTE[i % PALETTE.length];
                const top = i * rowH;
                const labelY = top + rowH * 0.34;
                const barY = top + rowH * 0.34 + 8;
                const trackW = w - 4;

                ctx.textBaseline = 'middle';
                ctx.textAlign = 'left';
                ctx.font = (i === hover ? '700' : '600') + ' 11.5px Inter, sans-serif';
                ctx.fillStyle = t.main;
                let label = it.label;
                // Keep space for the amount on the right, and for "PKR" in it.
                const maxLabel = Math.max(12, Math.floor(w / 8.2) - 8 - (opts.currency ? CURRENCY.length * 2 + 4 : 0));
                if (label.length > maxLabel) label = label.slice(0, Math.max(maxLabel - 1, 3)) + '…';
                ctx.fillText(label, 2, labelY);

                ctx.textAlign = 'right';
                ctx.font = '700 11px Inter, sans-serif';
                ctx.fillStyle = t.sub;
                ctx.fillText(short(it.value, opts.currency), w - 2, labelY);

                ctx.fillStyle = rgba(t.sub, 0.14);
                roundedTopBar(ctx, 2, barY, trackW, barH, 4);
                ctx.fill();

                const bw = Math.max((it.value / max) * trackW, 6);
                const g = ctx.createLinearGradient(2, 0, 2 + bw, 0);
                g.addColorStop(0, rgba(color, 0.65));
                g.addColorStop(1, color);
                ctx.fillStyle = g;
                roundedTopBar(ctx, 2, barY, bw, barH, 4);
                ctx.fill();
            });

            return {
                hit: (x, y) => {
                    const idx = Math.floor(y / rowH);
                    if (idx < 0 || idx >= items.length) return null;
                    const c = items[idx].color || PALETTE[idx % PALETTE.length];
                    return { idx, html: `${dot(c)}<b>${items[idx].label}</b><br>${fmt(items[idx].value)}` };
                }
            };
        });
    }

    /* ---------- DONUT ---------- */
    function drawDonutChart(id, items, opts) {
        opts = opts || {};
        mount(id, (s, hover) => {
            const t = theme();
            const { ctx, w, h } = s;
            const cx = w / 2, cy = h / 2;
            const R = Math.min(w, h) / 2 - 6;
            const r = R * 0.66;
            const total = items.reduce((a, b) => a + b.value, 0);
            const fmt = v => (opts.currency ? money(v) : Number(v).toLocaleString());

            if (!total) {
                ctx.beginPath();
                ctx.arc(cx, cy, R, 0, Math.PI * 2);
                ctx.arc(cx, cy, r, Math.PI * 2, 0, true);
                ctx.fillStyle = rgba(t.sub, 0.15);
                ctx.fill();
                emptyState(s, t, 'No data yet');
                return {};
            }

            let a0 = -Math.PI / 2;
            const arcs = [];
            items.forEach((it, i) => {
                const a1 = a0 + (it.value / total) * Math.PI * 2;
                arcs.push({ a0, a1 });
                if (it.value > 0) {
                    const rr = i === hover ? R + 4 : R;
                    ctx.beginPath();
                    ctx.arc(cx, cy, rr, a0, a1);
                    ctx.arc(cx, cy, r, a1, a0, true);
                    ctx.closePath();
                    ctx.fillStyle = it.color || PALETTE[i % PALETTE.length];
                    ctx.fill();
                    ctx.lineWidth = 2;
                    ctx.strokeStyle = t.card;
                    ctx.stroke();
                }
                a0 = a1;
            });

            const center = hover >= 0 ? items[hover].value : total;
            const label = hover >= 0 ? items[hover].label : (opts.centerLabel || 'TOTAL');
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillStyle = t.main;
            ctx.font = '800 ' + (opts.currency ? 17 : 22) + 'px Inter, sans-serif';
            ctx.fillText(opts.currency ? short(center, true) : center, cx, cy - 6);
            ctx.fillStyle = t.sub;
            ctx.font = '600 9.5px Inter, sans-serif';
            ctx.fillText(String(label).toUpperCase(), cx, cy + 12);

            return {
                hit: (x, y) => {
                    const dx = x - cx, dy = y - cy;
                    const d = Math.sqrt(dx * dx + dy * dy);
                    if (d < r || d > R + 6) return null;
                    let a = Math.atan2(dy, dx);
                    if (a < -Math.PI / 2) a += Math.PI * 2;
                    const idx = arcs.findIndex((ar, i) => items[i].value > 0 && a >= ar.a0 && a < ar.a1);
                    if (idx < 0) return null;
                    const pct = Math.round((items[idx].value / total) * 100);
                    const c = items[idx].color || PALETTE[idx % PALETTE.length];
                    return { idx, html: `${dot(c)}<b>${items[idx].label}</b><br>${fmt(items[idx].value)} · ${pct}%` };
                }
            };
        });
    }

    window.DizooraCharts = { drawLineChart, drawBarChart, drawHBarChart, drawDonutChart, palette: PALETTE };
})();
