/**
 * Shared Chart.js (4.x) helpers for the dashboard (home.php) and W.O. Analysis.
 *
 * Charts only draw: every number arrives pre-computed from PHP
 * (config/wo_analysis_functions.php / config/dashboard_functions.php).
 *
 * Colours are the validated categorical slots (blue, orange, green) plus a neutral for the
 * remainder - checked for colour-blind separation (ΔE >= 9.2 light / 9.4 dark). The
 * tables' red/green group colours fail that check, so charts don't reuse them.
 */
window.WOCharts = (function () {
    function theme() {
        const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        return dark
            ? { blue: '#3987e5', orange: '#d95926', green: '#199e70', neutral: '#4a4a46', surface: '#1a1a19', ink: '#ffffff', muted: '#c3c2b7', grid: '#383835', tip: '#2b2b29' }
            : { blue: '#2a78d6', orange: '#eb6834', green: '#1baf7a', neutral: '#d9d8d3', surface: '#ffffff', ink: '#0b0b0b', muted: '#52514e', grid: '#ecebe8', tip: '#ffffff' };
    }

    // Indian digit grouping: 1245980 -> 12,45,980 (tooltips); short form for axes.
    function inrFull(n) {
        n = Math.round(n);
        const s = Math.abs(n).toString();
        const last3 = s.slice(-3);
        const rest = s.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');
        return (n < 0 ? '-' : '') + (rest ? rest + ',' : '') + last3;
    }
    function inrShort(n) {
        const a = Math.abs(n);
        if (a >= 1e7) return (n / 1e7).toFixed(1).replace(/\.0$/, '') + ' Cr';
        if (a >= 1e5) return (n / 1e5).toFixed(1).replace(/\.0$/, '') + ' L';
        if (a >= 1e3) return Math.round(n / 1e3) + 'K';
        return String(Math.round(n));
    }

    // Round only the data end of a stacked bar: the outer edge of its last non-empty segment.
    function dataEndRadius(horizontal) {
        return function (ctx) {
            const sets = ctx.chart.data.datasets;
            for (let k = sets.length - 1; k > ctx.datasetIndex; k--) {
                if (ctx.chart.isDatasetVisible(k) && sets[k].data[ctx.dataIndex] > 0) return 0;
            }
            return horizontal
                ? { topLeft: 0, bottomLeft: 0, topRight: 4, bottomRight: 4 }
                : { topLeft: 4, topRight: 4, bottomLeft: 0, bottomRight: 0 };
        };
    }

    function segment(C, label, values, color, horizontal, thickness) {
        return {
            label: label,
            data: values,
            backgroundColor: color,
            borderColor: C.surface,      // 2px surface gap between stacked segments
            borderWidth: 2,
            borderSkipped: false,
            borderRadius: dataEndRadius(horizontal),
            maxBarThickness: thickness
        };
    }

    function legend(C) {
        return {
            position: 'top',
            align: 'start',
            labels: { color: C.ink, usePointStyle: true, pointStyle: 'rectRounded', boxWidth: 10, boxHeight: 10, padding: 16, font: { size: 12 } }
        };
    }

    // Shorten a label line with "…" so it fits maxPx (Chart.js lets long axis labels run off the canvas).
    function fitText(chart, text, maxPx, font) {
        text = String(text);
        const ctx = chart.ctx;
        ctx.save();
        ctx.font = font;
        let out = text;
        if (ctx.measureText(out).width > maxPx) {
            while (out.length > 1 && ctx.measureText(out + '…').width > maxPx) out = out.slice(0, -1);
            out = out.trimEnd() + '…';
        }
        ctx.restore();
        return out;
    }

    function tooltip(C, callbacks) {
        return {
            backgroundColor: C.tip, titleColor: C.ink, bodyColor: C.ink, footerColor: C.ink,
            borderColor: C.grid, borderWidth: 1, padding: 10, boxPadding: 4,
            callbacks: callbacks
        };
    }

    /**
     * Horizontal stacked bar: Billed | Ready to Bill | Not Yet Done per row.
     * data: { labels, sub?, billed, ready, not_done, entitlement?, links? }
     * A row with a link opens it on click.
     */
    function renderStackedBar(canvas, data) {
        if (!canvas || typeof Chart === 'undefined') return null;
        const C = theme();
        const labels = data.labels.map((l, i) => data.sub && data.sub[i] ? [l, data.sub[i]] : l);
        return new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    segment(C, 'Billed', data.billed, C.blue, true, 20),
                    segment(C, 'Ready to Bill', data.ready, C.orange, true, 20),
                    segment(C, 'Not Yet Done', data.not_done, C.neutral, true, 20)
                ]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 300 },
                interaction: { mode: 'index', axis: 'y', intersect: false },
                scales: {
                    x: { stacked: true, beginAtZero: true, border: { display: false }, grid: { color: C.grid },
                         ticks: { color: C.muted, font: { size: 11 }, callback: v => '₹ ' + inrShort(v) } },
                    y: { stacked: true, grid: { display: false }, border: { color: C.grid },
                         ticks: { color: C.ink, font: { size: 12 },
                                  // Labels get at most ~40% of the chart width, re-fitted on resize
                                  callback: function (value, i) {
                                      const maxPx = Math.max(90, this.chart.width * 0.4);
                                      const font = '12px ' + Chart.defaults.font.family;
                                      const lab = labels[i];
                                      return Array.isArray(lab) ? lab.map(t => fitText(this.chart, t, maxPx, font)) : fitText(this.chart, lab, maxPx, font);
                                  } } }
                },
                plugins: {
                    legend: legend(C),
                    tooltip: tooltip(C, {
                        // Full text here, since the axis label may be shortened
                        title: items => labels[items[0].dataIndex],
                        label: item => ' ' + item.dataset.label + ': ₹ ' + inrFull(item.raw),
                        footer: items => {
                            const i = items[0].dataIndex;
                            const lines = ['Total: ₹ ' + inrFull(data.billed[i] + data.ready[i] + data.not_done[i])];
                            if (data.entitlement) lines.push('Entitlement: ₹ ' + inrFull(data.entitlement[i]));
                            return lines;
                        }
                    })
                },
                onClick: (evt, els) => {
                    if (!data.links || !els.length) return;
                    const url = data.links[els[0].index];
                    if (url) window.location.href = url;
                },
                onHover: (evt, els) => {
                    const clickable = data.links && els.length && data.links[els[0].index];
                    evt.native.target.style.cursor = clickable ? 'pointer' : 'default';
                }
            }
        });
    }

    /**
     * Vertical stacked columns per month: Work Order bills | Direct bills | Scrap bills, one ₹ axis.
     * data: { labels, wo, direct, scrap }
     */
    function renderMonthlyColumns(canvas, data) {
        if (!canvas || typeof Chart === 'undefined') return null;
        const C = theme();
        return new Chart(canvas, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [
                    segment(C, 'Work Order Bills', data.wo, C.blue, false, 36),
                    segment(C, 'Direct Bills', data.direct, C.orange, false, 36),
                    segment(C, 'Scrap Bills', data.scrap, C.green, false, 36)
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 300 },
                interaction: { mode: 'index', axis: 'x', intersect: false },
                scales: {
                    x: { stacked: true, grid: { display: false }, border: { color: C.grid },
                         ticks: { color: C.muted, font: { size: 11 } } },
                    y: { stacked: true, beginAtZero: true, border: { display: false }, grid: { color: C.grid },
                         ticks: { color: C.muted, font: { size: 11 }, callback: v => '₹ ' + inrShort(v) } }
                },
                plugins: {
                    legend: legend(C),
                    tooltip: tooltip(C, {
                        label: item => ' ' + item.dataset.label + ': ₹ ' + inrFull(item.raw),
                        footer: items => 'Total: ₹ ' + inrFull(data.wo[items[0].dataIndex] + data.direct[items[0].dataIndex] + data.scrap[items[0].dataIndex])
                    })
                }
            }
        });
    }

    /** Keeps a "Hide chart / Show chart" toggle label in step with its collapse target. */
    function bindCollapseToggle(collapseSelector) {
        if (typeof $ === 'undefined') return;
        $(collapseSelector).on('shown.bs.collapse hidden.bs.collapse', function (e) {
            if (e.target !== this) return;
            $('[data-bs-target="' + collapseSelector + '"]').text(e.type === 'shown' ? 'Hide chart' : 'Show chart');
        });
    }

    return { inrFull, inrShort, renderStackedBar, renderMonthlyColumns, bindCollapseToggle };
})();
