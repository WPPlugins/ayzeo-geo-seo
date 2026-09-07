/**
 * Shared Chart.js styling defaults for Ayzeo analytics line charts.
 *
 * Centralises the "professional" look used across the AI Visibility,
 * AI Traffic, and Tag analytics dashboards so the styling lives in one
 * place instead of being copy-pasted per page:
 *   - hidden data points (a dot only appears on hover)
 *   - smooth, non-overshooting monotone curves
 *   - vertical gradient area fills
 *   - thinned x-axis ticks + soft, brand-tinted horizontal gridlines
 *
 * Plain browser global (no ES module) so it can be shared by the existing
 * `<script src>` page bundles. Exposes `window.AyzeoCharts`.
 *
 * Also the home of the cross-page analytics visuals that are NOT Chart.js
 * options but must still look identical everywhere: the competitor colour
 * palette, the pill legend, and the stacked sentiment bar. Kept in this module
 * (rather than a fourth tiny script) because every page that renders them
 * already loads chart-defaults.js.
 */
(function (window) {
    'use strict';

    var DEFAULT_ACCENT_RGB = { r: 2, g: 82, b: 89 }; // --app-accent (#025259)

    // Read a CSS custom property off :root, with a fallback if unavailable.
    function cssVar(name, fallback) {
        try {
            var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
            return v || fallback;
        } catch (e) {
            return fallback;
        }
    }

    // Parse '#rgb' / '#rrggbb' / 'rgb(...)' / 'rgba(...)' into {r,g,b}. Returns null if unrecognised.
    function parseColor(color) {
        if (!color || typeof color !== 'string') return null;
        var c = color.trim();

        var hex = c.replace(/^#/, '');
        if (/^[0-9a-fA-F]{3}$/.test(hex)) {
            return {
                r: parseInt(hex[0] + hex[0], 16),
                g: parseInt(hex[1] + hex[1], 16),
                b: parseInt(hex[2] + hex[2], 16)
            };
        }
        if (/^[0-9a-fA-F]{6}$/.test(hex)) {
            return {
                r: parseInt(hex.slice(0, 2), 16),
                g: parseInt(hex.slice(2, 4), 16),
                b: parseInt(hex.slice(4, 6), 16)
            };
        }

        var m = c.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i);
        if (m) {
            return { r: +m[1], g: +m[2], b: +m[3] };
        }
        return null;
    }

    /**
     * Returns a scriptable Chart.js `backgroundColor` value painting a vertical
     * gradient: `topAlpha` at the top of the plot area, fading to `bottomAlpha`
     * at the bottom. Falls back to a flat fill before the chart area has been
     * laid out (first frame) or if the colour can't be parsed.
     *
     * @param {string} color      base colour (hex or rgb/rgba)
     * @param {number} [topAlpha=0.18]
     * @param {number} [bottomAlpha=0]
     */
    function areaGradient(color, topAlpha, bottomAlpha) {
        var top = topAlpha == null ? 0.18 : topAlpha;
        var bottom = bottomAlpha == null ? 0 : bottomAlpha;
        var rgb = parseColor(color) || DEFAULT_ACCENT_RGB;
        var prefix = rgb.r + ', ' + rgb.g + ', ' + rgb.b;
        var flat = 'rgba(' + prefix + ', ' + top + ')';

        return function (context) {
            var chart = context && context.chart;
            if (!chart) return flat;
            var area = chart.chartArea;
            var ctx2d = chart.ctx;
            // chartArea is undefined until the first layout pass; Chart.js
            // re-evaluates scriptable options on the next frame.
            if (!area || !ctx2d || typeof ctx2d.createLinearGradient !== 'function') {
                return flat;
            }
            var gradient = ctx2d.createLinearGradient(0, area.top, 0, area.bottom);
            gradient.addColorStop(0, 'rgba(' + prefix + ', ' + top + ')');
            gradient.addColorStop(1, 'rgba(' + prefix + ', ' + bottom + ')');
            return gradient;
        };
    }

    // Branded tooltip matching the ACOS score tooltip (gsc-queries):
    // dark `--app-text` teal background, rounded-xl, white text, caret arrow.
    // (Chart.js draws the tooltip on the canvas, so the ACOS CSS box-shadow
    // cannot be reproduced here — that would require a custom HTML tooltip.)
    // Tooltip swatch as a solid filled block of the series' (solid) line colour,
    // so the boxes read clearly and stay distinct even when the dataset fill is a
    // gradient or faint rgba (otherwise the swatch samples the near-transparent
    // gradient and renders hollow/empty).
    function seriesLabelColor(context) {
        var ds = context.dataset || {};
        // Line datasets carry the solid colour on borderColor; bar datasets only
        // set backgroundColor. Gradients/scriptable fills are functions, not
        // strings, so those fall through to the brand text colour.
        var color = typeof ds.borderColor === 'string' ? ds.borderColor : null;
        if (!color && typeof ds.backgroundColor === 'string') color = ds.backgroundColor;
        if (!color) color = cssVar('--app-text', '#01393E');
        // Subtle light frame so even dark line colours (brand teal, near-black
        // Grok) stay visible as filled blocks against the dark tooltip background.
        return { backgroundColor: color, borderColor: 'rgba(255, 255, 255, 0.4)', borderWidth: 1 };
    }

    function tooltip(labelCallback, labelColorCallback) {
        var dark = cssVar('--app-text', '#01393E');
        var cfg = {
            backgroundColor: dark,
            titleColor: '#ffffff',
            bodyColor: 'rgba(255, 255, 255, 0.9)',
            borderWidth: 0,
            cornerRadius: 12,
            padding: 12,
            titleFont: { size: 13, weight: '600' },
            bodyFont: { size: 12 },
            caretSize: 6,
            displayColors: true,
            boxPadding: 4
        };
        var cbs = {};
        if (typeof labelCallback === 'function') cbs.label = labelCallback;
        if (typeof labelColorCallback === 'function') cbs.labelColor = labelColorCallback;
        if (Object.keys(cbs).length) cfg.callbacks = cbs;
        return cfg;
    }

    /**
     * Shared x/y scale styling: x grid off, soft brand-tinted y gridlines, no
     * axis borders, `--app-text-secondary` 11px ticks. Used by both line and bar
     * charts so an axis never looks different between the two.
     *
     * @param {Object} opts see lineOptions/barOptions
     */
    function buildScales(opts) {
        var tickColor = cssVar('--app-text-secondary', 'rgba(1, 57, 62, 0.7)');
        // Derive the gridline colour from the brand text token (there is no
        // --app-* token at this faint alpha) so it tracks the theme instead of
        // being a hardcoded literal.
        var textRgb = parseColor(cssVar('--app-text', '#01393E')) || { r: 1, g: 57, b: 62 };
        var gridColor = 'rgba(' + textRgb.r + ', ' + textRgb.g + ', ' + textRgb.b + ', 0.06)';

        var yTicks = { color: tickColor, font: { size: 11 }, padding: 8 };
        if (typeof opts.yTickCallback === 'function') {
            yTicks.callback = opts.yTickCallback;
        }

        var yScale = {
            beginAtZero: true,
            grid: { color: gridColor, drawTicks: false },
            border: { display: false },
            ticks: yTicks
        };
        if (typeof opts.yMax === 'number') {
            yScale.max = opts.yMax;
        }

        var xTicks = {
            color: tickColor,
            font: { size: 11 },
            maxRotation: 0,
            autoSkip: true,
            maxTicksLimit: opts.maxTicksLimit || 8
        };
        if (opts.xTicks) {
            Object.keys(opts.xTicks).forEach(function (key) { xTicks[key] = opts.xTicks[key]; });
        }

        return {
            x: { grid: { display: false }, border: { display: false }, ticks: xTicks },
            y: yScale
        };
    }

    /**
     * Build a fresh options object for a line chart with Ayzeo's professional
     * defaults. A NEW object is returned on every call so callers can safely
     * mutate it afterwards (e.g. setting `scales.y.max` dynamically).
     *
     * @param {Object} [opts]
     * @param {Function} [opts.tooltipLabel]  Chart.js tooltip label callback
     * @param {Function} [opts.yTickCallback] y-axis tick formatter
     * @param {number}   [opts.yMax]          fixed y-axis max (omit for auto)
     * @param {number}   [opts.maxTicksLimit=8] x-axis label cap
     * @param {Object}   [opts.xTicks]        extra x-axis tick overrides
     * @param {Object}   [opts.legend]        Chart.js legend config (default: hidden,
     *                                        pages render `renderPillLegend` instead)
     */
    function lineOptions(opts) {
        opts = opts || {};
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            elements: {
                line: { cubicInterpolationMode: 'monotone' },
                point: { radius: 0, hoverRadius: 5 }
            },
            plugins: {
                legend: opts.legend || { display: false },
                tooltip: tooltip(opts.tooltipLabel, seriesLabelColor)
            },
            scales: buildScales(opts)
        };
    }

    // Category tick labels are usually names (projects, brands) rather than
    // dates, so cap them instead of letting Chart.js rotate them 45deg.
    function truncatedCategoryTick(value) {
        var label = (this && typeof this.getLabelForValue === 'function')
            ? this.getLabelForValue(value)
            : value;
        label = String(label == null ? '' : label);
        return label.length > 16 ? label.slice(0, 15) + '\u2026' : label;
    }

    /**
     * Build a fresh options object for a bar chart. Same axes, tooltip and
     * index-mode hover as `lineOptions` so bars and lines read as one system;
     * bar-specific defaults are rounded caps and no per-bar border.
     *
     * Unlike the line charts, x ticks do NOT auto-skip (dropping a category
     * silently hides a whole bar) and long labels are truncated instead.
     *
     * @param {Object} [opts] as lineOptions
     */
    function barOptions(opts) {
        opts = opts || {};
        var xTicks = { autoSkip: false, maxRotation: 0, callback: truncatedCategoryTick };
        if (opts.xTicks) {
            Object.keys(opts.xTicks).forEach(function (key) { xTicks[key] = opts.xTicks[key]; });
        }
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            elements: { bar: { borderRadius: 4, borderSkipped: false, borderWidth: 0 } },
            plugins: {
                legend: opts.legend || { display: false },
                tooltip: tooltip(opts.tooltipLabel, seriesLabelColor)
            },
            scales: buildScales({
                yTickCallback: opts.yTickCallback,
                yMax: opts.yMax,
                maxTicksLimit: opts.maxTicksLimit,
                xTicks: xTicks
            })
        };
    }

    var CENTER_FONT = "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif";

    // Compact number for the doughnut centre label (1,234 / 12.3k / 1.2M) so it
    // never overflows the hole.
    function formatCompact(n) {
        n = Number(n) || 0;
        var abs = Math.abs(n);
        if (abs >= 1e6) return (n / 1e6).toFixed(1).replace(/\.0$/, '') + 'M';
        if (abs >= 1e4) {
            var k = (n / 1e3).toFixed(1);
            // values that round up to 1000k read better as 1M
            if (Math.abs(parseFloat(k)) >= 1000) return (n / 1e6).toFixed(1).replace(/\.0$/, '') + 'M';
            return k.replace(/\.0$/, '') + 'k';
        }
        return n.toLocaleString();
    }

    // Default doughnut tooltip label: "Label: 1,234 (45%)".
    function doughnutTooltipLabel(context) {
        var data = (context.dataset && context.dataset.data) || [];
        var total = data.reduce(function (a, b) { return a + (Number(b) || 0); }, 0);
        var value = Number(context.parsed) || 0;
        var pct = total > 0 ? Math.round((value / total) * 100) : 0;
        return (context.label || '') + ': ' + value.toLocaleString() + ' (' + pct + '%)';
    }

    /**
     * Plugin that draws a value (+ optional label) in the doughnut hole.
     * Reads chart.options.plugins.ayzeoCenterText = { value, label }. Added
     * per-chart via the `plugins: [...]` array so this module keeps no
     * load-time dependency on the global Chart.
     */
    var centerTextPlugin = {
        id: 'ayzeoCenterText',
        afterDatasetsDraw: function (chart) {
            var cfg = chart.options.plugins && chart.options.plugins.ayzeoCenterText;
            if (!cfg || cfg.value == null || cfg.value === '') return;
            var meta = chart.getDatasetMeta(0);
            var arc = meta && meta.data && meta.data[0];
            if (!arc || typeof arc.x !== 'number') return;

            var ctx = chart.ctx;
            var hasLabel = cfg.label != null && cfg.label !== '';
            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillStyle = cssVar('--app-text', '#01393E');
            ctx.font = '700 20px ' + CENTER_FONT;
            ctx.fillText(String(cfg.value), arc.x, hasLabel ? arc.y - 9 : arc.y);
            if (hasLabel) {
                ctx.fillStyle = cssVar('--app-text-secondary', 'rgba(1, 57, 62, 0.7)');
                ctx.font = '500 11px ' + CENTER_FONT;
                ctx.fillText(String(cfg.label), arc.x, arc.y + 11);
            }
            ctx.restore();
        }
    };

    /**
     * Build a fresh options object for a doughnut chart: white segment
     * separators, hover pop-out, the branded tooltip (with %), and room for the
     * centre-text plugin.
     *
     * @param {Object} [opts]
     * @param {Function} [opts.tooltipLabel] tooltip label callback (default: label + value + %)
     * @param {string}   [opts.cutout='70%']
     * @param {Object}   [opts.centerText]   initial { value, label } for the hole
     */
    function doughnutOptions(opts) {
        opts = opts || {};
        return {
            responsive: true,
            maintainAspectRatio: false,
            cutout: opts.cutout || '70%',
            layout: { padding: 8 }, // headroom so the hover pop-out isn't clipped
            elements: {
                arc: {
                    // Separator matches the card surface so segments read as distinct.
                    borderColor: cssVar('--app-bg', '#ffffff'),
                    borderWidth: 2,
                    borderRadius: 3,
                    hoverOffset: 6
                }
            },
            plugins: {
                legend: { display: false },
                tooltip: tooltip(opts.tooltipLabel || doughnutTooltipLabel),
                ayzeoCenterText: opts.centerText || {}
            }
        };
    }

    // ---------------------------------------------------------------------
    // Shared analytics visuals (not Chart.js options)
    // ---------------------------------------------------------------------

    function escapeHtml(text) {
        if (text === null || typeof text === 'undefined') return '';
        var div = document.createElement('div');
        div.textContent = String(text);
        // innerHTML escapes & < >, but NOT quotes — and this helper is also used
        // inside title="..." attributes, so quotes have to go too.
        return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    // Only let a colour we recognise reach a style="" attribute — legend colours
    // can originate from API-shaped data, and an unvalidated string there is a
    // CSS-injection hole.
    function safeColor(color) {
        if (typeof color !== 'string') return cssVar('--app-accent', '#025259');
        var c = color.trim();
        if (/^#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/.test(c)) return c;
        if (/^rgba?\(\s*\d+\s*,\s*\d+\s*,\s*\d+\s*(,\s*(0|1|0?\.\d+)\s*)?\)$/.test(c)) return c;
        return cssVar('--app-accent', '#025259');
    }

    /**
     * Competitor series palette. Your own brand is ALWAYS `--app-accent`; these
     * are the colours competitors cycle through, in order. Shared so the same
     * competitor keeps the same colour on the project, market and tag charts.
     */
    var COMPETITOR_COLORS = [
        { border: '#f97316', bg: 'rgba(249, 115, 22, 0.1)' },   // Orange
        { border: '#06b6d4', bg: 'rgba(6, 182, 212, 0.1)' },    // Cyan
        { border: '#ec4899', bg: 'rgba(236, 72, 153, 0.1)' },   // Pink
        { border: '#8b5cf6', bg: 'rgba(139, 92, 246, 0.1)' },   // Violet
        { border: '#10b981', bg: 'rgba(16, 185, 129, 0.1)' },   // Emerald
        { border: '#f59e0b', bg: 'rgba(245, 158, 11, 0.1)' },   // Amber
        { border: '#ef4444', bg: 'rgba(239, 68, 68, 0.1)' },    // Red
        { border: '#3b82f6', bg: 'rgba(59, 130, 246, 0.1)' },   // Blue
        { border: '#14b8a6', bg: 'rgba(20, 184, 166, 0.1)' },   // Teal
        { border: '#a855f7', bg: 'rgba(168, 85, 247, 0.1)' }    // Purple
    ];

    function competitorColor(index) {
        return COMPETITOR_COLORS[((index % COMPETITOR_COLORS.length) + COMPETITOR_COLORS.length) % COMPETITOR_COLORS.length];
    }

    /**
     * Metric series colours, matching the five KPI cards on the AI Visibility
     * page: visibility = brand accent, citation = purple, mention = emerald,
     * position = amber, sentiment = slate. Resolved through a function so
     * `visibility` picks up white-label theming at call time.
     */
    var METRIC_COLORS = {
        citation: '#a855f7',   // purple-500
        mention: '#059669',    // emerald-600 — matches the KPI card's text colour
        position: '#eab308',   // yellow-500
        sentiment: '#94a3b8'   // slate-400
    };

    // Tailwind text classes for the same metrics, so a number rendered in HTML and
    // a line drawn on a canvas can't drift apart.
    var METRIC_TEXT_CLASSES = {
        visibility: 'text-primary-600',
        citation: 'text-purple-600',
        mention: 'text-emerald-600',
        position: 'text-yellow-600',
        sentiment: 'text-slate-600'
    };

    function metricColor(key) {
        if (key === 'visibility') return cssVar('--app-accent', '#025259');
        return METRIC_COLORS[key] || cssVar('--app-accent', '#025259');
    }

    function metricTextClass(key) {
        return METRIC_TEXT_CLASSES[key] || 'text-primary-600';
    }

    /**
     * Sentiment palette, matching the Sentiment KPI card on the AI Visibility
     * page (emerald up / rose down). One definition so the org dashboard, the
     * market view and the project pages don't drift into three different greens.
     */
    var SENTIMENT_CLASSES = {
        positive: { bar: 'bg-emerald-500', text: 'text-emerald-600', icon: 'text-emerald-500' },
        neutral: { bar: 'bg-slate-300', text: 'text-slate-500', icon: 'text-slate-400' },
        negative: { bar: 'bg-rose-400', text: 'text-rose-500', icon: 'text-rose-400' }
    };

    /**
     * Stacked positive/neutral/negative share bar. Returns only the bar itself —
     * callers add their own counts/labels around it — and '' when there is
     * nothing to show, so each page keeps its own empty placeholder.
     *
     * Accepts either raw counts or already-percentage rates; widths are
     * normalised over the total either way.
     *
     * @param {{positive:number, neutral:number, negative:number}} sd
     * @param {Object} [opts] { widthClass, heightClass, title }
     */
    function sentimentBar(sd, opts) {
        var o = opts || {};
        var pos = Number(sd && sd.positive) || 0;
        var neu = Number(sd && sd.neutral) || 0;
        var neg = Number(sd && sd.negative) || 0;
        var total = pos + neu + neg;
        if (total <= 0) return '';

        function segment(value, cls) {
            if (value <= 0) return '';
            return '<div class="' + cls + '" style="width: ' + (value / total * 100).toFixed(1) + '%"></div>';
        }

        return '<div class="flex ' + (o.heightClass || 'h-1.5') + ' ' + (o.widthClass || 'w-full') +
            ' rounded-full overflow-hidden bg-slate-100"' +
            (o.title ? ' title="' + escapeHtml(o.title) + '"' : '') + '>' +
            segment(pos, SENTIMENT_CLASSES.positive.bar) +
            segment(neu, SENTIMENT_CLASSES.neutral.bar) +
            segment(neg, SENTIMENT_CLASSES.negative.bar) +
        '</div>';
    }

    // Default legend descriptor: first series is the primary (own brand) pill,
    // dashed datasets get a dashed swatch.
    function defaultLegendItem(dataset, index) {
        return {
            label: dataset.label,
            color: dataset.borderColor,
            primary: index === 0,
            dashed: !!(dataset.borderDash && dataset.borderDash.length)
        };
    }

    /**
     * The house chart legend: a centred row of pills (optional logo + colour
     * dash + label) where clicking a pill toggles its series. Chart.js' built-in
     * legend is left disabled everywhere in favour of this, so legends can carry
     * brand favicons and stay visually identical across pages.
     *
     * @param {HTMLElement|string} container element or element id to render into
     * @param {Object} chart Chart.js instance
     * @param {Object} [opts]
     * @param {Function} [opts.itemFor] (dataset, index) => descriptor | null
     *        descriptor: { label, color, dashed, primary, logoHtml, suffixHtml,
     *                      maxWidthClass, title }. Returning a falsy value omits
     *        that dataset from the legend (it stays visible on the chart).
     *        `logoHtml`/`suffixHtml` are injected raw — pass already-escaped markup.
     */
    function renderPillLegend(container, chart, opts) {
        var el = typeof container === 'string' ? document.getElementById(container) : container;
        if (!el || !chart || !chart.data) return;

        var options = opts || {};
        var itemFor = typeof options.itemFor === 'function' ? options.itemFor : defaultLegendItem;
        var datasets = chart.data.datasets || [];

        var html = '';
        datasets.forEach(function (dataset, index) {
            var item = itemFor(dataset, index);
            if (!item) return;

            var hidden = !!dataset.hidden;
            var color = safeColor(item.color || dataset.borderColor);
            var pillCls = item.primary ? 'bg-primary-50 border-primary-200' : 'bg-slate-50 border-slate-200';
            var textCls = hidden
                ? 'text-slate-400 line-through'
                : (item.primary ? 'text-primary-700' : 'text-slate-600');
            var sizeCls = item.primary ? 'text-sm font-medium' : 'text-xs';
            var dashCls = item.primary ? 'w-4 h-0.5' : 'w-3 h-0.5';
            var dashStyle = 'background-color: ' + color + ';' +
                (item.dashed ? ' border-bottom: 1px dashed ' + color + ';' : '');
            var label = item.label != null ? item.label : dataset.label;

            html += '<div class="legend-item flex items-center gap-2 px-3 py-1.5 rounded-lg border cursor-pointer hover:shadow-sm transition ' +
                    pillCls + (hidden ? ' opacity-50' : '') + '" data-index="' + index + '"' +
                    (item.title ? ' title="' + escapeHtml(item.title) + '"' : '') + '>' +
                (item.logoHtml || '') +
                '<div class="' + dashCls + ' flex-shrink-0" style="' + dashStyle + '"></div>' +
                '<span class="' + sizeCls + ' ' + textCls + ' ' + (item.maxWidthClass || 'max-w-[120px]') + ' truncate">' +
                    escapeHtml(label) +
                '</span>' +
                (item.suffixHtml || '') +
            '</div>';
        });

        el.innerHTML = html;

        // Letter-avatar fallback for any favicon that fails to load (CSP-safe).
        if (window.AyzeoBrandLogo && typeof window.AyzeoBrandLogo.wireFallbacks === 'function') {
            window.AyzeoBrandLogo.wireFallbacks(el);
        }

        el.querySelectorAll('.legend-item').forEach(function (pill) {
            pill.addEventListener('click', function () {
                var index = parseInt(pill.getAttribute('data-index'), 10);
                var dataset = chart.data.datasets[index];
                if (!dataset) return;
                dataset.hidden = !dataset.hidden;
                chart.update();
                // Re-render so the pill reflects the new hidden state.
                renderPillLegend(el, chart, options);
            });
        });
    }

    window.AyzeoCharts = {
        cssVar: cssVar,
        parseColor: parseColor,
        areaGradient: areaGradient,
        tooltip: tooltip,
        lineOptions: lineOptions,
        barOptions: barOptions,
        doughnutOptions: doughnutOptions,
        doughnutTooltipLabel: doughnutTooltipLabel,
        centerTextPlugin: centerTextPlugin,
        formatCompact: formatCompact,
        competitorColors: COMPETITOR_COLORS,
        competitorColor: competitorColor,
        metricColor: metricColor,
        metricTextClass: metricTextClass,
        sentimentClasses: SENTIMENT_CLASSES,
        sentimentBar: sentimentBar,
        renderPillLegend: renderPillLegend,
        escapeHtml: escapeHtml
    };
})(window);
