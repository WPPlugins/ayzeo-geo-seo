/**
 * Overview screen and Dashboard widget: the Pro GEO section (KPI tiles with
 * 7-day deltas, sentiment bar, trend chart, top competitors, prompt snapshot,
 * "Run all prompts") loaded through the plugin's AJAX proxies, refreshed every
 * refresh interval while the tab is visible. Charts go through the vendored
 * AyzeoCharts helpers (canvas in a fixed-height wrapper, destroyed before a
 * re-render). Deep scans live in assets/js/analysis.js.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var config = window.ayzeoConfig || {};
	var settings = config.overview || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
	var locale = ( document.documentElement.getAttribute( 'lang' ) || '' ).replace( '_', '-' ) || undefined;

	if ( ! api || ! ui ) {
		return;
	}

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	function sprintf() {
		if ( i18n && typeof i18n.sprintf === 'function' ) {
			return i18n.sprintf.apply( null, arguments );
		}
		var args = Array.prototype.slice.call( arguments );
		return args.shift().replace( /%(\d+\$)?[sd]/g, function () {
			return args.shift();
		} );
	}

	function _n( single, plural, count ) {
		if ( i18n && typeof i18n._n === 'function' ) {
			return i18n._n( single, plural, count, 'ayzeo-geo-seo' );
		}
		return count === 1 ? single : plural;
	}

	function esc( value ) {
		return ui.escapeHtml( value );
	}

	function formatNumber( value, digits ) {
		if ( value === null || value === undefined || isNaN( value ) ) {
			return '';
		}
		try {
			return Number( value ).toLocaleString( locale, { minimumFractionDigits: digits, maximumFractionDigits: digits } );
		} catch ( e ) {
			return Number( value ).toFixed( digits );
		}
	}

	function formatPercent( value ) {
		return value === null || value === undefined ? '' : formatNumber( value, 1 ) + '%';
	}

	function formatDay( iso ) {
		var date = new Date( String( iso ) + 'T00:00:00Z' );
		if ( isNaN( date.getTime() ) ) {
			return String( iso );
		}
		try {
			return new Intl.DateTimeFormat( locale, { month: 'short', day: 'numeric', timeZone: 'UTC' } ).format( date );
		} catch ( e ) {
			return String( iso ).slice( 5 );
		}
	}

	var arrowUp = '<svg class="ayzeo-icon" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>';
	var arrowDown = '<svg class="ayzeo-icon" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="m19 12-7 7-7-7"/></svg>';
	var externalIcon = '<svg class="ayzeo-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/></svg>';

	/* ---------- Stale project info (existing installs after the 1.2 upgrade) ---------- */

	if ( config.connected && config.projectStale ) {
		api.post( 'ayzeo_refresh_project', {}, { retry: true } ).then( function ( data ) {
			var plan = data.project && data.project.plan ? data.project.plan : '';
			if ( plan && config.project && plan !== config.project.plan ) {
				window.location.reload();
			}
		} ).catch( function () {} );
	}

	/* ---------- Delta pill ---------- */

	function deltaHtml( delta ) {
		if ( ! delta ) {
			return '';
		}
		var icon = delta.direction === 'up' ? arrowUp : ( delta.direction === 'down' ? arrowDown : '' );
		return icon + '<span>' + esc( delta.display ) + '</span>';
	}

	function deltaClass( base, delta ) {
		var cls = base;
		if ( delta && delta.tone === 'good' ) {
			cls += ' ' + base + '--good';
		} else if ( delta && delta.tone === 'bad' ) {
			cls += ' ' + base + '--bad';
		}
		return cls;
	}

	/* ---------- Dashboard widget ---------- */

	var widgetRows = document.querySelectorAll( '[data-ayzeo-widget-kpi][data-ayzeo-placeholder]' );

	function fillWidget( model ) {
		if ( ! widgetRows.length ) {
			return;
		}
		( model.kpis || [] ).forEach( function ( tile ) {
			var el = null;
			Array.prototype.forEach.call( widgetRows, function ( row ) {
				if ( row.getAttribute( 'data-ayzeo-widget-kpi' ) === tile.key ) {
					el = row;
				}
			} );
			if ( ! el ) {
				return;
			}
			var value = el.querySelector( '[data-ayzeo-widget-kpi-value]' );
			var delta = el.querySelector( '[data-ayzeo-widget-kpi-delta]' );
			if ( value ) {
				value.textContent = tile.display + ( tile.unit || '' );
				value.classList.toggle( 'is-empty', !! tile.empty );
			}
			if ( delta ) {
				delta.className = deltaClass( 'ayzeo-widget__kpi-delta', tile.delta );
				delta.textContent = tile.delta ? tile.delta.display : '';
				delta.hidden = ! tile.delta;
				if ( tile.delta ) {
					delta.setAttribute( 'title', tile.delta.label );
				}
			}
			el.removeAttribute( 'data-ayzeo-placeholder' );
		} );
	}

	if ( widgetRows.length && config.isPro ) {
		api.post( 'ayzeo_overview_summary', { range: settings.defaultRange || '30d' }, { retry: true } ).then( fillWidget ).catch( function () {
			Array.prototype.forEach.call( widgetRows, function ( row ) {
				var el = row.querySelector( '[data-ayzeo-widget-kpi-value]' );
				if ( el ) {
					el.textContent = __( 'Unavailable' );
					el.classList.add( 'is-empty' );
				}
			} );
		} );
	}

	/* ---------- GEO section ---------- */

	var geo = document.querySelector( '[data-ayzeo-geo]' );
	if ( ! geo ) {
		return;
	}

	var charts = window.AyzeoCharts;
	var ChartLib = window.Chart;
	var state = {
		range: geo.getAttribute( 'data-range' ) || settings.defaultRange || '30d',
		basis: 'period',
		basisLabel: '',
		basisDateLabel: '',
		chart: null,
		loading: false,
		inflight: null,
		queued: null,
		lastLoaded: 0,
		upgrade: false,
		timer: null
	};
	var LOW_BUDGET = 12;
	var refreshMs = Math.max( 60000, parseInt( config.refreshIntervalMs, 10 ) || 300000 );

	function q( selector ) {
		return geo.querySelector( selector );
	}

	function showError( message ) {
		var el = q( '[data-ayzeo-geo-error]' );
		if ( el ) {
			el.textContent = message;
			el.hidden = ! message;
		}
	}

	function showUpgrade( url ) {
		if ( state.upgrade ) {
			return;
		}
		state.upgrade = true;
		var banner = q( '[data-ayzeo-geo-upgrade]' );
		var body = q( '[data-ayzeo-geo-body]' );
		if ( banner ) {
			var link = banner.querySelector( 'a.ayzeo-btn' );
			if ( link && url && /^https?:\/\//i.test( url ) ) {
				link.href = url;
			}
			banner.hidden = false;
		}
		if ( body ) {
			body.hidden = true;
		}
		showError( '' );
		geo.removeAttribute( 'aria-busy' );
		// The stored plan is out of date: refresh it so the next load renders the right state.
		api.post( 'ayzeo_refresh_project', {}, { retry: true } ).catch( function () {} );
	}

	function isPlanError( error ) {
		return error && error.code === 'plan_required';
	}

	function upgradeUrlOf( error ) {
		return error && error.data && error.data.upgradeUrl ? String( error.data.upgradeUrl ) : ( config.deepLinks && config.deepLinks.billing ? config.deepLinks.billing : '' );
	}

	/* ---------- KPI tiles ---------- */

	function renderKpis( model ) {
		( model.kpis || [] ).forEach( function ( tile ) {
			var el = q( '[data-ayzeo-kpi="' + tile.key + '"]' );
			if ( ! el ) {
				return;
			}
			var value = el.querySelector( '[data-ayzeo-kpi-value]' );
			var delta = el.querySelector( '[data-ayzeo-kpi-delta]' );
			var foot = el.querySelector( '[data-ayzeo-kpi-foot]' );
			if ( value ) {
				value.innerHTML = esc( tile.display ) + ( tile.unit ? '<span class="ayzeo-kpi__unit">' + esc( tile.unit ) + '</span>' : '' );
				value.classList.toggle( 'is-empty', !! tile.empty );
			}
			if ( delta ) {
				delta.className = deltaClass( 'ayzeo-kpi__delta', tile.delta );
				delta.innerHTML = deltaHtml( tile.delta );
				delta.hidden = ! tile.delta;
				if ( tile.delta ) {
					delta.setAttribute( 'title', tile.delta.label );
				}
			}
			if ( foot ) {
				var parts = [];
				if ( tile.delta ) {
					parts.push( esc( tile.delta.label ) );
				} else if ( tile.empty ) {
					parts.push( esc( __( 'Run your prompts to collect data.' ) ) );
				} else {
					parts.push( esc( __( 'Not enough days for a trend yet.' ) ) );
				}
				if ( tile.link ) {
					parts.push( '<a class="ayzeo-link ayzeo-link--external" href="' + esc( tile.link ) + '" target="_blank" rel="noopener noreferrer">' + esc( tile.linkLabel || __( 'Open on Ayzeo' ) ) + ' ' + externalIcon + '</a>' );
				}
				foot.innerHTML = parts.join( ' ' );
			}
		} );

		var sentiment = model.sentiment || {};
		var tile = q( '[data-ayzeo-kpi="sentiment"]' );
		if ( tile ) {
			var value = tile.querySelector( '[data-ayzeo-kpi-value]' );
			var bar = tile.querySelector( '[data-ayzeo-sentiment-bar]' );
			var foot = tile.querySelector( '[data-ayzeo-kpi-foot]' );
			if ( value ) {
				value.textContent = sentiment.display || '';
				value.classList.toggle( 'is-empty', sentiment.score === null || sentiment.score === undefined );
			}
			if ( bar ) {
				bar.innerHTML = charts && sentiment.total ? charts.sentimentBar( sentiment, { title: __( 'Positive, neutral and negative mentions' ) } ) : '';
			}
			if ( foot ) {
				foot.innerHTML = sentiment.total
					/* translators: 1: positive count, 2: neutral count, 3: negative count */
					? esc( sprintf( __( '%1$s positive, %2$s neutral, %3$s negative' ), formatNumber( sentiment.positive, 0 ), formatNumber( sentiment.neutral, 0 ), formatNumber( sentiment.negative, 0 ) ) )
					: esc( __( 'No sentiment data yet.' ) );
			}
		}
	}

	/* ---------- Competitors ---------- */

	// Send only the brand id: the plugin rebuilds the platform URL server-side,
	// so the proxy cannot be aimed anywhere else. Falls back to the platform URL
	// when the id cannot be read or the config is missing.
	function faviconProxyUrl( url ) {
		var cfg = window.ayzeoConfig || {};
		var m = /\/brands\/([0-9a-f-]{36})\/favicon/i.exec( url || '' );
		if ( ! m || ! cfg.ajaxUrl || ! cfg.nonce ) {
			return url;
		}
		return cfg.ajaxUrl +
			( cfg.ajaxUrl.indexOf( '?' ) === -1 ? '?' : '&' ) +
			'action=ayzeo_brand_favicon&nonce=' + encodeURIComponent( cfg.nonce ) +
			'&brand_id=' + encodeURIComponent( m[1] );
	}

	function brandCell( row ) {
		var letter = ( row.name || row.domain || '?' ).charAt( 0 ).toUpperCase();
		// Proxy the platform's favicon through our own AJAX endpoint: same-origin,
		// so it also works when the browser cannot reach the platform host directly.
		// The letter avatar still covers a missing URL or a failed load.
		var icon = row.faviconUrl
			? '<img class="ayzeo-brand__icon" src="' + esc( faviconProxyUrl( row.faviconUrl ) ) + '" alt="" width="18" height="18" loading="lazy" decoding="async" data-ayzeo-favicon data-letter="' + esc( letter ) + '">'
			: '<span class="ayzeo-brand__letter" aria-hidden="true">' + esc( letter ) + '</span>';
		return '<span class="ayzeo-brand">' + icon + '<span class="ayzeo-brand__text"><span class="ayzeo-brand__name">' + esc( row.name || row.domain ) + '</span>' +
			( row.domain && row.domain !== row.name ? '<span class="ayzeo-brand__domain">' + esc( row.domain ) + '</span>' : '' ) + '</span>' +
			( row.isOwn ? '<span class="ayzeo-badge ayzeo-badge--accent">' + esc( __( 'You' ) ) + '</span>' : '' ) + '</span>';
	}

	function renderCompetitors( model ) {
		var container = q( '[data-ayzeo-competitors]' );
		if ( ! container ) {
			return;
		}
		var rows = model.competitors || [];
		var link = q( '[data-ayzeo-link="competitors"]' );
		if ( link && model.deepLinks && model.deepLinks.competitors ) {
			link.href = model.deepLinks.competitors;
		}
		if ( ! rows.length ) {
			container.innerHTML = '<p class="ayzeo-text-muted">' + esc( state.basis === 'latest'
				? __( 'No prompt runs in the selected range, so there is no ranking for it. Choose a longer range or run your prompts on Ayzeo.' )
				: __( 'No competitor data yet. Run your prompts to build the ranking.' ) ) + '</p>';
			return;
		}
		var html = '<div class="ayzeo-table-wrap ayzeo-geo__table-wrap"><table class="ayzeo-table ayzeo-geo__table"><thead><tr>' +
			'<th class="ayzeo-table__num">#</th>' +
			'<th>' + esc( __( 'Brand' ) ) + '</th>' +
			'<th class="ayzeo-table__num">' + esc( __( 'Visibility share' ) ) + '</th>' +
			'<th class="ayzeo-table__num">' + esc( __( 'Mention rate' ) ) + '</th>' +
			'<th class="ayzeo-table__num">' + esc( __( 'Avg. position' ) ) + '</th>' +
			'<th>' + esc( __( 'Sentiment' ) ) + '</th>' +
			'</tr></thead><tbody>';
		rows.forEach( function ( row ) {
			var bar = charts ? charts.sentimentBar( row.sentiment, { title: __( 'Positive, neutral and negative mentions' ) } ) : '';
			html += '<tr' + ( row.isOwn ? ' class="is-own"' : '' ) + '>' +
				'<td class="ayzeo-table__num">' + ( row.rank !== null && row.rank !== undefined ? esc( String( row.rank ) ) : '' ) + '</td>' +
				'<td>' + brandCell( row ) + '</td>' +
				'<td class="ayzeo-table__num">' + esc( formatPercent( row.visibilityShare ) ) + '</td>' +
				'<td class="ayzeo-table__num">' + esc( formatPercent( row.mentionRate ) ) + '</td>' +
				'<td class="ayzeo-table__num' + ( row.avgMentionPosition === null ? ' ayzeo-text-muted' : '' ) + '">' + esc( row.positionDisplay ) + '</td>' +
				'<td><div class="ayzeo-sentiment">' + ( bar || '<span class="ayzeo-text-muted ayzeo-text-small">' + esc( __( 'No data' ) ) + '</span>' ) + '</div></td>' +
				'</tr>';
		} );
		html += '</tbody></table></div>';
		if ( model.rankingLabel ) {
			/* translators: %s: ranking metric label */
			html += '<p class="ayzeo-text-muted ayzeo-text-small ayzeo-mt-8">' + esc( sprintf( __( 'Ranked by %s on Ayzeo.' ), model.rankingLabel ) ) + '</p>';
		}
		container.innerHTML = html;
		Array.prototype.forEach.call( container.querySelectorAll( 'img[data-ayzeo-favicon]' ), function ( img ) {
			img.addEventListener( 'error', function () {
				// Keep the element (its src documents what was tried) but show the letter instead.
				if ( img.hidden ) {
					return;
				}
				var letter = document.createElement( 'span' );
				letter.className = 'ayzeo-brand__letter';
				letter.setAttribute( 'aria-hidden', 'true' );
				letter.textContent = img.getAttribute( 'data-letter' ) || '?';
				img.hidden = true;
				img.setAttribute( 'data-ayzeo-favicon-failed', '1' );
				img.parentNode.insertBefore( letter, img );
			} );
		} );
	}

	/* ---------- Trend chart ---------- */

	function destroyChart() {
		if ( state.chart ) {
			state.chart.destroy();
			state.chart = null;
		}
	}

	function renderBasis( model ) {
		state.basis = model.basis === 'latest' ? 'latest' : 'period';
		state.basisLabel = model.basisLabel || '';
		state.basisDateLabel = model.basisDateLabel || '';
		var line = q( '[data-ayzeo-geo-basis]' );
		if ( line ) {
			line.textContent = state.basisLabel;
			line.hidden = ! state.basisLabel;
		}
		var emptyText = q( '[data-ayzeo-trend-empty] .ayzeo-empty__text' );
		if ( emptyText ) {
			if ( state.basis === 'latest' ) {
				emptyText.textContent = state.basisDateLabel
					/* translators: %s: date of the latest prompt run */
					? sprintf( __( 'The KPI tiles show the latest results from %s instead. Choose a longer range or run your prompts on Ayzeo.' ), state.basisDateLabel )
					: __( 'The KPI tiles show the latest results instead. Choose a longer range or run your prompts on Ayzeo.' );
			} else {
				emptyText.textContent = __( 'Choose a longer range or run your prompts on Ayzeo; the trend appears once a day has results.' );
			}
		}
	}

	function renderTrend( model ) {
		var wrap = q( '[data-ayzeo-chart-wrap]' );
		var canvas = document.getElementById( 'ayzeo-geo-trend' );
		var legend = q( '[data-ayzeo-legend]' );
		var empty = q( '[data-ayzeo-trend-empty]' );
		var meta = q( '[data-ayzeo-trend-meta]' );
		destroyChart();
		if ( ! wrap || ! canvas ) {
			return;
		}
		var points = model.points || 0;
		if ( meta ) {
			/* translators: %s: number of days with data */
			/* translators: %s: number of days */
			meta.textContent = points ? sprintf( _n( '%s day with data', '%s days with data', points ), formatNumber( points, 0 ) ) : '';
		}
		if ( ! points || ! charts || ! ChartLib ) {
			wrap.hidden = true;
			if ( legend ) {
				legend.innerHTML = '';
			}
			if ( empty ) {
				empty.hidden = false;
			}
			return;
		}
		wrap.hidden = false;
		if ( empty ) {
			empty.hidden = true;
		}
		var series = model.series || {};
		var visibilityColor = charts.metricColor( 'visibility' );
		var mentionColor = charts.metricColor( 'mention' );
		var citationColor = charts.metricColor( 'citation' );
		var datasets = [
			{
				label: __( 'Visibility rate' ),
				data: series.visibility || [],
				borderColor: visibilityColor,
				backgroundColor: charts.areaGradient( visibilityColor ),
				borderWidth: 3,
				fill: true
			},
			{
				label: __( 'Mention rate' ),
				data: series.mention || [],
				borderColor: mentionColor,
				backgroundColor: mentionColor,
				borderWidth: 2,
				fill: false
			},
			{
				label: __( 'Citation rate' ),
				data: series.citation || [],
				borderColor: citationColor,
				backgroundColor: citationColor,
				borderWidth: 2,
				fill: false
			}
		];
		var options = charts.lineOptions( {
			yTickCallback: function ( value ) {
				return value + '%';
			},
			tooltipLabel: function ( context ) {
				return ( context.dataset.label || '' ) + ': ' + formatPercent( context.parsed.y );
			}
		} );
		state.chart = new ChartLib( canvas, {
			type: 'line',
			data: {
				labels: ( model.labels || [] ).map( formatDay ),
				datasets: datasets
			},
			options: options
		} );
		if ( legend ) {
			charts.renderPillLegend( legend, state.chart );
		}
	}

	/* ---------- Prompt snapshot ---------- */

	function renderPrompts( model ) {
		var container = q( '[data-ayzeo-prompts]' );
		var meta = q( '[data-ayzeo-prompts-meta]' );
		if ( ! container ) {
			return;
		}
		var prompts = model.prompts || [];
		if ( meta ) {
			meta.textContent = model.total
				/* translators: 1: prompts shown, 2: prompts tracked */
				? sprintf( __( 'Top %1$s of %2$s tracked prompts by visibility.' ), formatNumber( model.shown, 0 ), formatNumber( model.total, 0 ) )
				: __( 'No prompts tracked yet.' );
		}
		if ( ! prompts.length ) {
			container.innerHTML = '<p class="ayzeo-text-muted">' + esc( __( 'Add prompts on Ayzeo to track how AI assistants answer them.' ) ) + '</p>';
			return;
		}
		var html = '<ul class="ayzeo-list ayzeo-geo__prompt-list">';
		prompts.forEach( function ( prompt ) {
			var chips = '';
			if ( prompt.isMentioned ) {
				chips += '<span class="ayzeo-badge ayzeo-badge--good">' + esc( __( 'Mentioned' ) ) + '</span>';
			}
			if ( prompt.isCited ) {
				chips += '<span class="ayzeo-badge ayzeo-badge--accent">' + esc( __( 'Cited' ) ) + '</span>';
			}
			if ( ! prompt.isMentioned && ! prompt.isCited ) {
				chips += '<span class="ayzeo-badge">' + esc( prompt.executed ? __( 'Not mentioned' ) : __( 'Not run yet' ) ) + '</span>';
			}
			var metaText = prompt.lastExecutedAt
				/* translators: 1: visibility rate in percent, 2: date and time of the last run */
				? sprintf( __( 'Visibility %1$s, last run %2$s.' ), formatPercent( prompt.visibilityRate ), prompt.lastExecutedAt )
				/* translators: %s: visibility rate in percent */
				: sprintf( __( 'Visibility %s, not run yet.' ), formatPercent( prompt.visibilityRate ) );
			html += '<li class="ayzeo-list__item"><div class="ayzeo-list__body">' +
				'<span class="ayzeo-list__title" title="' + esc( prompt.text ) + '">' + esc( prompt.text ) + '</span>' +
				'<span class="ayzeo-list__meta">' + esc( metaText ) + '</span>' +
				'</div><div class="ayzeo-list__actions">' + chips + '</div></li>';
		} );
		html += '</ul>';
		container.innerHTML = html;
	}

	/* ---------- Loading ---------- */

	// Replaces the skeletons of a section that could not be loaded with a muted line.
	function failSection( section, message ) {
		var muted = '<p class="ayzeo-text-muted">' + esc( message ) + '</p>';
		if ( section === 'summary' ) {
			Array.prototype.forEach.call( geo.querySelectorAll( '[data-ayzeo-kpi]' ), function ( tile ) {
				var value = tile.querySelector( '[data-ayzeo-kpi-value]' );
				var foot = tile.querySelector( '[data-ayzeo-kpi-foot]' );
				if ( value && value.querySelector( '.ayzeo-skeleton' ) ) {
					value.textContent = __( 'Unavailable' );
					value.classList.add( 'is-empty' );
				}
				if ( foot && foot.querySelector( '.ayzeo-skeleton' ) ) {
					foot.textContent = '';
				}
			} );
			var competitors = q( '[data-ayzeo-competitors]' );
			if ( competitors && competitors.querySelector( '.ayzeo-skeleton' ) ) {
				competitors.innerHTML = muted;
			}
		} else if ( section === 'history' ) {
			destroyChart();
			var wrap = q( '[data-ayzeo-chart-wrap]' );
			var empty = q( '[data-ayzeo-trend-empty]' );
			if ( wrap ) {
				wrap.hidden = true;
			}
			if ( empty ) {
				empty.hidden = false;
			}
		} else if ( section === 'prompts' ) {
			var prompts = q( '[data-ayzeo-prompts]' );
			if ( prompts && prompts.querySelector( '.ayzeo-skeleton' ) ) {
				prompts.innerHTML = muted;
			}
		}
	}

	function handleFailure( error, section, template ) {
		if ( isPlanError( error ) ) {
			showUpgrade( upgradeUrlOf( error ) );
			return;
		}
		var message = error && error.message ? error.message : api.messageFor( 'invalid_response' );
		showError( sprintf( template, message ) );
		failSection( section, message );
	}

	function load( opts ) {
		opts = opts || {};
		if ( state.upgrade ) {
			return Promise.resolve();
		}
		if ( state.loading ) {
			// A range switch or refresh during a load runs once more when this one settles.
			state.queued = { fresh: !! ( ( state.queued && state.queued.fresh ) || opts.fresh ) };
			return state.inflight || Promise.resolve();
		}
		state.loading = true;
		geo.setAttribute( 'aria-busy', 'true' );
		showError( '' );
		var range = state.range;
		var data = { range: range };
		if ( opts.fresh ) {
			data.fresh = 1;
		}
		var summary = api.post( 'ayzeo_overview_summary', data, { retry: true } ).then( function ( model ) {
			renderBasis( model );
			renderKpis( model );
			renderCompetitors( model );
			var windowEl = q( '[data-ayzeo-geo-window]' );
			if ( windowEl ) {
				windowEl.textContent = model.windowLabel || '';
			}
			fillWidget( model );
		} ).catch( function ( error ) {
			/* translators: %s: error message */
			handleFailure( error, 'summary', __( 'The KPIs could not be loaded. %s' ) );
		} );
		var history = api.post( 'ayzeo_overview_history', data, { retry: true } ).then( function ( model ) {
			renderTrend( model );
		} ).catch( function ( error ) {
			/* translators: %s: error message */
			handleFailure( error, 'history', __( 'The trend could not be loaded. %s' ) );
		} );
		var prompts = api.post( 'ayzeo_overview_prompts', opts.fresh ? { fresh: 1 } : {}, { retry: true } ).then( function ( model ) {
			renderPrompts( model );
		} ).catch( function ( error ) {
			/* translators: %s: error message */
			handleFailure( error, 'prompts', __( 'The prompt snapshot could not be loaded. %s' ) );
		} );
		state.inflight = Promise.all( [ summary, history, prompts ] ).then( function () {
			state.loading = false;
			state.inflight = null;
			state.lastLoaded = Date.now();
			geo.removeAttribute( 'aria-busy' );
			var updated = q( '[data-ayzeo-geo-updated]' );
			if ( updated ) {
				var now = new Date();
				var time;
				try {
					time = new Intl.DateTimeFormat( locale, { hour: '2-digit', minute: '2-digit' } ).format( now );
				} catch ( e ) {
					time = now.toTimeString().slice( 0, 5 );
				}
				/* translators: %s: time */
				updated.textContent = sprintf( __( 'Updated %s.' ), time );
			}
			if ( state.queued ) {
				var next = state.queued;
				state.queued = null;
				return load( next );
			}
			return null;
		} );
		return state.inflight;
	}

	function setRange( range ) {
		if ( ! range || range === state.range ) {
			return;
		}
		state.range = range;
		geo.setAttribute( 'data-range', range );
		Array.prototype.forEach.call( geo.querySelectorAll( '[data-ayzeo-range]' ), function ( button ) {
			var active = button.getAttribute( 'data-ayzeo-range' ) === range;
			button.classList.toggle( 'is-active', active );
			button.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
		} );
		load();
	}

	ui.on( '[data-ayzeo-range]', 'click', function ( event, button ) {
		event.preventDefault();
		setRange( button.getAttribute( 'data-ayzeo-range' ) );
	} );

	ui.on( '[data-ayzeo-action="geo-refresh"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		load( { fresh: true } ).then( function () {
			ui.busy( button, false );
		} );
	} );

	/* ---------- Run all prompts ---------- */

	var pollConfig = config.poll || {};
	var BASE_INTERVAL = pollConfig.jobIntervalMs || 10000;
	var MAX_INTERVAL = pollConfig.jobMaxIntervalMs || 30000;

	function wait( ms ) {
		return new Promise( function ( resolve ) {
			window.setTimeout( resolve, ms );
		} );
	}

	function pollGenericJob( jobId, onStatus ) {
		var interval = BASE_INTERVAL;
		var deadline = Date.now() + 600000;
		var failedPolls = 0;
		var transportErrors = 0;
		function tick() {
			return api.post( 'ayzeo_job_status', { job_id: jobId }, { retry: true } ).then( function ( payload ) {
				transportErrors = 0;
				var job = payload.job || {};
				if ( typeof onStatus === 'function' ) {
					onStatus( job );
				}
				if ( job.status === 'completed' ) {
					return payload;
				}
				if ( job.status === 'failed' ) {
					failedPolls++;
					if ( failedPolls >= 3 ) {
						throw new api.ApiError( 'upstream', __( 'Ayzeo could not finish running the prompts. Try again in a few minutes.' ), 0 );
					}
				} else if ( job.status === 'queued' || job.status === 'running' ) {
					failedPolls = 0;
				} else {
					// Skipped or any other terminal state the platform may add.
					throw new api.ApiError( 'upstream', __( 'Ayzeo stopped running the prompts. Try again in a few minutes.' ), 0 );
				}
				if ( Date.now() > deadline ) {
					throw new api.ApiError( 'timeout', __( 'Running the prompts is taking longer than ten minutes. The numbers refresh once Ayzeo is done.' ), 0 );
				}
				var current = interval;
				interval = Math.min( MAX_INTERVAL, Math.round( interval * 1.5 ) );
				if ( typeof payload.budgetRemaining === 'number' && payload.budgetRemaining < LOW_BUDGET ) {
					current = MAX_INTERVAL;
					interval = MAX_INTERVAL;
				}
				return wait( current ).then( tick );
			}, function ( error ) {
				if ( error && ( error.code === 'not_found' || error.code === 'forbidden' || error.code === 'no_token' || error.code === 'plan_required' ) ) {
					throw error;
				}
				transportErrors++;
				if ( transportErrors >= 3 ) {
					throw error;
				}
				return wait( MAX_INTERVAL ).then( tick );
			} );
		}
		return tick();
	}

	ui.on( '[data-ayzeo-action="run-all-prompts"]', 'click', function ( event, button ) {
		event.preventDefault();
		var progress = q( '[data-ayzeo-run-all-progress]' );
		var status = q( '[data-ayzeo-run-all-status]' );
		ui.busy( button, true );
		if ( progress ) {
			progress.hidden = false;
		}
		api.post( 'ayzeo_overview_run_all', {} ).then( function ( data ) {
			ui.toast( data.message || __( 'All prompts are queued on Ayzeo.' ), 'success' );
			if ( ! data.jobId ) {
				return null;
			}
			return pollGenericJob( data.jobId, function ( job ) {
				if ( ! status ) {
					return;
				}
				var progressInfo = job.progress || {};
				if ( typeof progressInfo.processed === 'number' && typeof progressInfo.total === 'number' && progressInfo.total > 0 ) {
					/* translators: 1: prompts processed, 2: prompts total */
					status.textContent = sprintf( __( 'Running prompts on Ayzeo: %1$s of %2$s done.' ), formatNumber( progressInfo.processed, 0 ), formatNumber( progressInfo.total, 0 ) );
				} else if ( job.status === 'queued' ) {
					status.textContent = __( 'Queued on Ayzeo. This takes a few minutes.' );
				} else {
					status.textContent = __( 'Running all prompts on Ayzeo. This takes a few minutes.' );
				}
			} );
		} ).then( function ( payload ) {
			if ( payload ) {
				ui.toast( __( 'All prompts were run. Refreshing the numbers.' ), 'success' );
				return load( { fresh: true } );
			}
			return null;
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( button, false );
			if ( progress ) {
				progress.hidden = true;
			}
		} );
	} );

	/* ---------- Auto refresh while visible ---------- */

	function scheduleRefresh() {
		if ( state.timer ) {
			window.clearInterval( state.timer );
		}
		state.timer = window.setInterval( function () {
			if ( document.visibilityState === 'visible' && ! state.upgrade ) {
				load();
			}
		}, refreshMs );
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( document.visibilityState === 'visible' && ! state.upgrade && Date.now() - state.lastLoaded > refreshMs ) {
			load();
		}
	} );

	load();
	scheduleRefresh();
} )( window, document );
