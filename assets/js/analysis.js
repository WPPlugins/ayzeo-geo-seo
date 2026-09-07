/**
 * Deep scans on Ayzeo: asynchronous start, job polling (10 s backing off to
 * 30 s, 10 minute cap, slower when the API budget runs low) and the results
 * drawer. Loaded on the Overview, the Site Audit screen and the list tables.
 * Exposes window.ayzeoAnalysis for other screens (Site Audit).
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var config = window.ayzeoConfig || {};
	var settings = config.analysis || {};
	var pollConfig = config.poll || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	var BASE_INTERVAL = pollConfig.jobIntervalMs || 10000;
	var MAX_INTERVAL = pollConfig.jobMaxIntervalMs || 30000;
	var MAX_DURATION = settings.maxMs || 600000;
	var LOW_BUDGET = 12;
	var MAX_TRANSPORT_ERRORS = 3;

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

	function wait( ms ) {
		return new Promise( function ( resolve ) {
			window.setTimeout( resolve, ms );
		} );
	}

	function statusText( payload ) {
		if ( ! payload ) {
			return __( 'Scan in progress on Ayzeo.' );
		}
		if ( payload.status === 'queued' ) {
			return __( 'Queued on Ayzeo. Scans take one to a few minutes.' );
		}
		if ( payload.status === 'failed' && payload.retrying ) {
			return __( 'The first attempt failed. Ayzeo is retrying the scan.' );
		}
		if ( payload.status === 'completed' && ! payload.terminal ) {
			return __( 'Scan finished. Fetching the results.' );
		}
		if ( payload.transient && payload.message ) {
			return payload.message;
		}
		return __( 'Scanning on Ayzeo. This takes one to a few minutes, you can leave the page.' );
	}

	/* ---------- Polling ---------- */

	var activeJobs = {};

	/**
	 * Polls one job until it is terminal.
	 *
	 * @param {string} jobId    Job id.
	 * @param {Object} handlers { onStatus( payload ) }.
	 * @return {Promise<Object>} Terminal payload.
	 */
	function pollJob( jobId, handlers ) {
		handlers = handlers || {};
		if ( activeJobs[ jobId ] ) {
			return activeJobs[ jobId ];
		}
		var interval = BASE_INTERVAL;
		var deadline = Date.now() + MAX_DURATION;
		var transportErrors = 0;

		function tick() {
			return api.post( 'ayzeo_analysis_poll', { job_id: jobId }, { retry: true } ).then( function ( payload ) {
				transportErrors = 0;
				if ( typeof handlers.onStatus === 'function' ) {
					handlers.onStatus( payload );
				}
				if ( payload.terminal ) {
					return payload;
				}
				if ( Date.now() > deadline ) {
					throw new api.ApiError( 'timeout', __( 'The scan is taking longer than ten minutes. Check the analyses on Ayzeo later.' ), 0 );
				}
				var current = interval;
				interval = Math.min( MAX_INTERVAL, Math.round( interval * 1.5 ) );
				if ( typeof payload.budgetRemaining === 'number' && payload.budgetRemaining < LOW_BUDGET ) {
					current = MAX_INTERVAL;
					interval = MAX_INTERVAL;
				}
				if ( payload.error === 'budget_exhausted' || payload.error === 'rate_limited' ) {
					current = MAX_INTERVAL;
				}
				return wait( current ).then( tick );
			}, function ( error ) {
				if ( error && ( error.code === 'not_found' || error.code === 'forbidden' || error.code === 'no_token' ) ) {
					throw error;
				}
				transportErrors++;
				if ( transportErrors >= MAX_TRANSPORT_ERRORS || Date.now() > deadline ) {
					throw error;
				}
				return wait( MAX_INTERVAL ).then( tick );
			} );
		}

		var promise = tick().then( function ( payload ) {
			delete activeJobs[ jobId ];
			return payload;
		}, function ( error ) {
			delete activeJobs[ jobId ];
			throw error;
		} );
		activeJobs[ jobId ] = promise;
		return promise;
	}

	/**
	 * Starts a scan and waits for it.
	 *
	 * @param {string} url    URL to scan (empty for the home page).
	 * @param {number} postId Post id or 0.
	 * @param {Object} opts   { onStatus( payload ), openDrawer: true, silent: false }.
	 * @return {Promise<Object>} Terminal payload.
	 */
	function startScan( url, postId, opts ) {
		opts = opts || {};
		return api.post( 'ayzeo_analysis_start', { url: url || '', post_id: postId || 0 } ).then( function ( payload ) {
			if ( typeof opts.onStatus === 'function' ) {
				opts.onStatus( payload );
			}
			if ( payload.terminal ) {
				return payload;
			}
			if ( ! payload.job || ! payload.job.id ) {
				throw new api.ApiError( 'invalid_response', api.messageFor( 'invalid_response' ), 0 );
			}
			if ( payload.resumed && ! opts.silent ) {
				ui.toast( __( 'A scan of this URL is already running. Waiting for it.' ), 'info' );
			}
			return pollJob( payload.job.id, { onStatus: opts.onStatus } );
		} ).then( function ( payload ) {
			return finishScan( payload, opts );
		} );
	}

	function finishScan( payload, opts ) {
		opts = opts || {};
		if ( payload.status === 'completed' ) {
			if ( ! opts.silent ) {
				ui.toast( payload.message || __( 'Deep scan complete.' ), 'success' );
			}
			if ( opts.openDrawer !== false && payload.html ) {
				openDrawer( payload, opts.drawer || {} );
			}
			return payload;
		}
		var message = payload.message || __( 'The deep scan did not finish.' );
		throw new api.ApiError( payload.error || payload.status || 'failed', message, 0, payload );
	}

	/* ---------- Drawer ---------- */

	var drawer = document.getElementById( 'ayzeo-analysis-drawer' );

	function drawerEl() {
		if ( ! drawer ) {
			drawer = document.getElementById( 'ayzeo-analysis-drawer' );
		}
		return drawer;
	}

	function loadScreenshot( body, analysisId ) {
		var figure = body.querySelector( '[data-ayzeo-screenshot]' );
		if ( ! figure || ! analysisId ) {
			return;
		}
		var img = figure.querySelector( 'img' );
		api.post( 'ayzeo_analysis_screenshot_url', { analysis_id: analysisId }, { retry: true } ).then( function ( data ) {
			if ( ! data.available || ! data.url || ! img ) {
				return;
			}
			img.addEventListener( 'load', function () {
				figure.hidden = false;
			} );
			img.addEventListener( 'error', function () {
				figure.hidden = true;
			} );
			img.src = data.url;
		} ).catch( function () {} );
	}

	/**
	 * Opens the results drawer with a start/poll/get payload.
	 *
	 * @param {Object} payload { analysis, html }.
	 * @param {Object} opts    { onClose }.
	 */
	function openDrawer( payload, opts ) {
		opts = opts || {};
		var el = drawerEl();
		if ( ! el ) {
			return;
		}
		var analysis = payload.analysis || {};
		var title = el.querySelector( '[data-ayzeo-analysis-title]' );
		var subtitle = el.querySelector( '[data-ayzeo-analysis-subtitle]' );
		var body = el.querySelector( '[data-ayzeo-analysis-body]' );
		if ( title ) {
			title.textContent = typeof analysis.scorePercent === 'number'
				/* translators: %s: score in percent */
				? sprintf( __( 'Deep scan results: %s%%' ), String( analysis.scorePercent ) )
				: __( 'Deep scan results' );
		}
		if ( subtitle ) {
			subtitle.textContent = analysis.url || '';
		}
		if ( body ) {
			body.innerHTML = payload.html || '';
			body.removeAttribute( 'aria-busy' );
			body.scrollTop = 0;
			loadScreenshot( body, analysis.id );
		}
		ui.drawer.open( el, { onClose: opts.onClose } );
	}

	function showDrawerLoading() {
		var el = drawerEl();
		if ( ! el ) {
			return;
		}
		var body = el.querySelector( '[data-ayzeo-analysis-body]' );
		var subtitle = el.querySelector( '[data-ayzeo-analysis-subtitle]' );
		if ( body ) {
			body.innerHTML = '<div class="ayzeo-skeleton ayzeo-skeleton--title"></div><div class="ayzeo-skeleton ayzeo-skeleton--text"></div><div class="ayzeo-skeleton ayzeo-skeleton--text"></div><div class="ayzeo-skeleton ayzeo-skeleton--block"></div>';
			body.setAttribute( 'aria-busy', 'true' );
		}
		if ( subtitle ) {
			subtitle.textContent = '';
		}
		ui.drawer.open( el );
	}

	/**
	 * Opens the drawer for a stored analysis.
	 *
	 * @param {string} analysisId Platform analysis id.
	 * @param {Object} opts       { onClose }.
	 * @return {Promise<Object>}
	 */
	function openResults( analysisId, opts ) {
		showDrawerLoading();
		return api.post( 'ayzeo_analysis_get', { analysis_id: analysisId }, { retry: true } ).then( function ( payload ) {
			openDrawer( payload, opts );
			return payload;
		} ).catch( function ( error ) {
			ui.drawer.close( drawerEl() );
			ui.errorToast( error );
			throw error;
		} );
	}

	/**
	 * Opens the drawer for the latest analysis of a URL.
	 *
	 * @param {string} url  URL.
	 * @param {Object} opts { onClose }.
	 * @return {Promise<Object>}
	 */
	function openResultsForUrl( url, opts ) {
		showDrawerLoading();
		return api.post( 'ayzeo_analysis_get', { url: url }, { retry: true } ).then( function ( payload ) {
			openDrawer( payload, opts );
			return payload;
		} ).catch( function ( error ) {
			ui.drawer.close( drawerEl() );
			ui.errorToast( error );
			throw error;
		} );
	}

	/* ---------- Overview card ---------- */

	var reloadOnClose = false;

	function cardProgress( card, on, text ) {
		var progress = card.querySelector( '[data-ayzeo-scan-progress]' );
		var status = card.querySelector( '[data-ayzeo-scan-status]' );
		var buttons = card.querySelectorAll( '[data-ayzeo-action="scan-home"]' );
		if ( progress ) {
			progress.hidden = ! on;
		}
		if ( status && text ) {
			status.textContent = text;
		}
		Array.prototype.forEach.call( buttons, function ( button ) {
			ui.busy( button, on );
		} );
	}

	function runCardScan( card, url, resumeJobId ) {
		cardProgress( card, true, statusText( null ) );
		var handlers = {
			onStatus: function ( payload ) {
				cardProgress( card, true, statusText( payload ) );
			},
			drawer: {
				onClose: function () {
					// The card shows the previous scan until the page is rebuilt.
					if ( reloadOnClose ) {
						reloadOnClose = false;
						window.location.reload();
					}
				}
			}
		};
		var promise = resumeJobId
			? pollJob( resumeJobId, handlers ).then( function ( payload ) {
				return finishScan( payload, handlers );
			} )
			: startScan( url, 0, handlers );

		return promise.then( function () {
			reloadOnClose = true;
			cardProgress( card, false );
			card.removeAttribute( 'data-ayzeo-job-id' );
		} ).catch( function ( error ) {
			cardProgress( card, false );
			card.removeAttribute( 'data-ayzeo-job-id' );
			ui.errorToast( error );
		} );
	}

	ui.on( '[data-ayzeo-action="scan-home"]', 'click', function ( event, button ) {
		event.preventDefault();
		if ( button.disabled ) {
			return;
		}
		var card = button.closest( '[data-ayzeo-card]' ) || document.body;
		var url = button.getAttribute( 'data-url' ) || settings.homeUrl || config.homeUrl || '';
		runCardScan( card, url, '' );
	} );

	ui.on( '[data-ayzeo-action="view-analysis"]', 'click', function ( event, button ) {
		event.preventDefault();
		var id = button.getAttribute( 'data-analysis-id' ) || '';
		if ( ! id ) {
			return;
		}
		ui.busy( button, true );
		openResults( id, {
			onClose: function () {
				if ( reloadOnClose ) {
					reloadOnClose = false;
					window.location.reload();
				}
			}
		} ).catch( function () {} ).then( function () {
			ui.busy( button, false );
		} );
	} );

	// Resume a scan of the home page that was started before this page load.
	Array.prototype.forEach.call( document.querySelectorAll( '[data-ayzeo-card="technical-score"][data-ayzeo-job-id]' ), function ( card ) {
		runCardScan( card, card.getAttribute( 'data-ayzeo-scan-url' ) || '', card.getAttribute( 'data-ayzeo-job-id' ) );
	} );

	/* ---------- List tables ---------- */

	function runLinkScan( link, url, postId, resumeJobId ) {
		var label = link.getAttribute( 'data-ayzeo-label' ) || link.textContent;
		link.setAttribute( 'data-ayzeo-label', label );
		link.setAttribute( 'aria-busy', 'true' );
		link.textContent = __( 'Scanning on Ayzeo (one to a few minutes)' );
		var handlers = {
			onStatus: function ( payload ) {
				if ( payload.status === 'queued' ) {
					link.textContent = __( 'Queued on Ayzeo' );
				} else if ( payload.status === 'failed' && payload.retrying ) {
					link.textContent = __( 'Retrying on Ayzeo' );
				} else {
					link.textContent = __( 'Scanning on Ayzeo (one to a few minutes)' );
				}
			}
		};
		var promise = resumeJobId
			? pollJob( resumeJobId, handlers ).then( function ( payload ) {
				return finishScan( payload, {} );
			} )
			: startScan( url, postId, handlers );
		return promise.catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			link.removeAttribute( 'aria-busy' );
			link.textContent = label;
		} );
	}

	ui.on( '[data-ayzeo-action="deep-scan"]', 'click', function ( event, link ) {
		event.preventDefault();
		if ( link.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		runLinkScan( link, link.getAttribute( 'data-url' ) || '', parseInt( link.getAttribute( 'data-post-id' ) || '0', 10 ) || 0, '' );
	} );

	// Resume pending post scans on the list table.
	( settings.jobs || [] ).forEach( function ( job ) {
		if ( ! job || ! job.id || ! job.postId ) {
			return;
		}
		var link = document.querySelector( '[data-ayzeo-action="deep-scan"][data-post-id="' + String( job.postId ) + '"]' );
		if ( link && link.getAttribute( 'aria-busy' ) !== 'true' ) {
			runLinkScan( link, job.url || '', job.postId, job.id );
		}
	} );

	/* ---------- Snippets ---------- */

	function snippetText( button, key ) {
		var root = button.closest( '.ayzeo-analysis' ) || document;
		var pre = root.querySelector( '[data-ayzeo-snippet="' + key + '"]' );
		return pre ? pre.textContent : '';
	}

	ui.on( '[data-ayzeo-action="copy-snippet"]', 'click', function ( event, button ) {
		event.preventDefault();
		var key = button.getAttribute( 'data-snippet' ) || '';
		ui.copy( snippetText( button, key ), __( 'Snippet copied.' ) );
	} );

	ui.on( '[data-ayzeo-action="apply-snippet"]', 'click', function ( event, button ) {
		event.preventDefault();
		var root = button.closest( '.ayzeo-analysis' );
		if ( ! root ) {
			return;
		}
		var fixId = button.getAttribute( 'data-fix-id' ) || '';
		var labelEl = button.closest( '.ayzeo-snippet' ) ? button.closest( '.ayzeo-snippet' ).querySelector( '.ayzeo-snippet__label' ) : null;
		var label = labelEl ? labelEl.textContent : fixId;
		ui.confirm( {
			title: __( 'Apply this suggestion?' ),
			/* translators: %s: snippet label */
			message: sprintf( __( '%s will be applied to your site by the Ayzeo fix engine. You can review and revert it from the Site Audit.' ), label ),
			confirmLabel: __( 'Apply' )
		} ).then( function ( yes ) {
			if ( ! yes ) {
				return;
			}
			ui.busy( button, true );
			api.post( 'ayzeo_analysis_apply', {
				analysis_id: root.getAttribute( 'data-analysis-id' ) || '',
				fix_id: fixId,
				post_id: root.getAttribute( 'data-post-id' ) || 0,
				url: root.getAttribute( 'data-analysis-url' ) || ''
			} ).then( function ( data ) {
				ui.toast( data.message || __( 'Applied.' ), 'success' );
				if ( data.edit_url ) {
					ui.toast( __( 'Open the editor to review the change.' ), 'info', { html: '<a href="' + ui.escapeHtml( data.edit_url ) + '">' + ui.escapeHtml( __( 'Open the editor to review the change.' ) ) + '</a>' } );
				}
			} ).catch( function ( error ) {
				ui.errorToast( error );
			} ).then( function () {
				ui.busy( button, false );
			} );
		} );
	} );

	window.ayzeoAnalysis = {
		startScan: startScan,
		pollJob: pollJob,
		openResults: openResults,
		openResultsForUrl: openResultsForUrl,
		openDrawer: openDrawer
	};
} )( window, document );
