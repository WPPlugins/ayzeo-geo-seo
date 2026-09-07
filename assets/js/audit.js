/**
 * Site Audit: run and progress polling, page report drawer, single-page
 * audits from the pages table, the list tables and the edit-screen meta box,
 * audit settings. Fix buttons inside the report are handled by fixes.js.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var config = window.ayzeoConfig || {};
	var auditConfig = config.audit || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	function _n( single, plural, number ) {
		return i18n ? i18n._n( single, plural, number, 'ayzeo-geo-seo' ) : ( number === 1 ? single : plural );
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

	var root = document.querySelector( '[data-ayzeo-audit]' );
	var pollTimer = null;
	var polling = false;

	/* ---------- Drawer ---------- */

	function drawer() {
		var el = document.getElementById( 'ayzeo-audit-drawer' );
		if ( el ) {
			return el;
		}
		el = document.createElement( 'div' );
		el.className = 'ayzeo-drawer';
		el.id = 'ayzeo-audit-drawer';
		el.hidden = true;
		el.innerHTML =
			'<div class="ayzeo-drawer__backdrop" data-ayzeo-close></div>' +
			'<div class="ayzeo-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ayzeo-audit-drawer-title">' +
				'<div class="ayzeo-drawer__header">' +
					'<h2 class="ayzeo-drawer__title" id="ayzeo-audit-drawer-title" data-ayzeo-drawer-title>' + ui.escapeHtml( __( 'Page report' ) ) + '</h2>' +
					'<button type="button" class="ayzeo-drawer__close ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-close aria-label="' + ui.escapeHtml( __( 'Close' ) ) + '">' +
						'<svg class="ayzeo-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12"/><path d="M18 6 6 18"/></svg>' +
					'</button>' +
				'</div>' +
				'<div class="ayzeo-drawer__body" data-ayzeo-drawer-body></div>' +
			'</div>';
		ui.layer().appendChild( el );
		return el;
	}

	function showReport( report ) {
		var el = drawer();
		var title = el.querySelector( '[data-ayzeo-drawer-title]' );
		var body = el.querySelector( '[data-ayzeo-drawer-body]' );
		if ( title ) {
			title.textContent = report.title || __( 'Page report' );
		}
		if ( body ) {
			body.innerHTML = report.html || '';
			body.scrollTop = 0;
		}
		if ( el.hidden ) {
			ui.drawer.open( el );
		}
	}

	function loadReport( data, button ) {
		var el = drawer();
		var body = el.querySelector( '[data-ayzeo-drawer-body]' );
		if ( el.hidden ) {
			if ( body ) {
				body.innerHTML = '<div class="ayzeo-skeleton ayzeo-skeleton--title"></div><div class="ayzeo-skeleton ayzeo-skeleton--text"></div><div class="ayzeo-skeleton ayzeo-skeleton--text"></div><div class="ayzeo-skeleton ayzeo-skeleton--block"></div>';
			}
			ui.drawer.open( el );
		}
		if ( button ) {
			ui.busy( button, true );
		}
		return api.post( 'ayzeo_audit_report', data, { retry: true } ).then( function ( payload ) {
			showReport( payload.report || {} );
		} ).catch( function ( error ) {
			ui.errorToast( error );
			ui.drawer.close( el );
		} ).then( function () {
			if ( button ) {
				ui.busy( button, false );
			}
		} );
	}

	ui.on( '[data-ayzeo-action="audit-report"]', 'click', function ( event, button ) {
		event.preventDefault();
		var data = {};
		if ( button.getAttribute( 'data-row-id' ) ) {
			data.row_id = button.getAttribute( 'data-row-id' );
		} else if ( button.getAttribute( 'data-post-id' ) ) {
			data.post_id = button.getAttribute( 'data-post-id' );
		} else if ( button.getAttribute( 'data-url' ) ) {
			data.url = button.getAttribute( 'data-url' );
		}
		loadReport( data, button );
	} );

	/* ---------- Single page audit ---------- */

	function chipClass( tier ) {
		return 'ayzeo-chip ' + ( tier === 'none' ? 'ayzeo-chip--low' : 'ayzeo-chip--score-' + tier );
	}

	function scoreText( report ) {
		return report.score === null || typeof report.score === 'undefined' ? __( 'n/a' ) : String( report.score ) + '%';
	}

	function updateSurfaces( report ) {
		var postId = String( report.post_id || 0 );
		var issues = sprintf( _n( '%d issue', '%d issues', Number( report.issues || 0 ) ), Number( report.issues || 0 ) );

		// Pages table row.
		document.querySelectorAll( '[data-ayzeo-audit-row]' ).forEach( function ( row ) {
			var matches = ( report.row_id && row.getAttribute( 'data-row-id' ) === String( report.row_id ) ) || ( postId !== '0' && row.getAttribute( 'data-post-id' ) === postId );
			if ( ! matches ) {
				return;
			}
			row.setAttribute( 'data-row-id', String( report.row_id ) );
			row.querySelectorAll( '[data-row-id]' ).forEach( function ( el ) {
				el.setAttribute( 'data-row-id', String( report.row_id ) );
			} );
			var score = row.querySelector( '[data-ayzeo-cell="score"]' );
			if ( score ) {
				score.innerHTML = '<span class="' + chipClass( report.tier ) + '">' + ui.escapeHtml( scoreText( report ) ) + '</span>';
			}
			var scanned = row.querySelector( '[data-ayzeo-cell="scanned"]' );
			if ( scanned ) {
				scanned.textContent = report.scanned_at || '';
			}
			var issuesCell = row.querySelector( '[data-ayzeo-cell="issues"]' );
			if ( issuesCell ) {
				issuesCell.innerHTML = '<span class="ayzeo-text-muted">' + ui.escapeHtml( issues ) + '</span>';
			}
		} );

		// List table cell.
		document.querySelectorAll( '[data-ayzeo-audit-cell][data-post-id="' + postId + '"]' ).forEach( function ( cell ) {
			cell.innerHTML = '<button type="button" class="' + chipClass( report.tier ) + ' ayzeo-audit-cell__chip" data-ayzeo-action="audit-report" data-post-id="' + ui.escapeHtml( postId ) + '" data-row-id="' + ui.escapeHtml( String( report.row_id ) ) + '">' + ui.escapeHtml( scoreText( report ) ) + '</button> <span class="ayzeo-text-muted">' + ui.escapeHtml( issues ) + '</span>';
		} );

		// Meta box.
		document.querySelectorAll( '[data-ayzeo-audit-metabox][data-post-id="' + postId + '"]' ).forEach( function ( box ) {
			var summary = box.querySelector( '[data-ayzeo-metabox-summary]' );
			if ( summary ) {
				summary.className = 'ayzeo-audit-metabox__summary';
				summary.innerHTML = '<div class="ayzeo-audit-metabox__score"><span class="' + chipClass( report.tier ) + '">' + ui.escapeHtml( scoreText( report ) ) + '</span> <span class="ayzeo-text-muted ayzeo-text-small">' + ui.escapeHtml( issues + ' · ' + ( report.scanned_at || '' ) ) + '</span></div>';
			}
			var reportButton = box.querySelector( '[data-ayzeo-action="audit-report"]' );
			if ( reportButton ) {
				reportButton.hidden = false;
			}
		} );
	}

	function auditPage( button, silent ) {
		var data = {
			post_id: button.getAttribute( 'data-post-id' ) || 0,
			url: button.getAttribute( 'data-url' ) || ''
		};
		var isLink = button.tagName === 'A';
		var label = isLink ? button.textContent : '';
		if ( isLink ) {
			if ( button.getAttribute( 'aria-busy' ) === 'true' ) {
				return Promise.resolve();
			}
			button.setAttribute( 'aria-busy', 'true' );
			button.textContent = __( 'Auditing' );
		} else {
			ui.busy( button, true );
		}
		return api.post( 'ayzeo_audit_page', data, { timeoutMs: 120000 } ).then( function ( payload ) {
			var report = payload.report || {};
			updateSurfaces( report );
			if ( ! silent ) {
				ui.toast( payload.message || __( 'Page audited.' ), 'success' );
			}
			var el = document.getElementById( 'ayzeo-audit-drawer' );
			var inDrawer = el && ! el.hidden;
			if ( inDrawer || button.closest( '[data-ayzeo-audit-cell]' ) || button.closest( '[data-ayzeo-audit-metabox]' ) || ! root ) {
				showReport( report );
			}
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			if ( isLink ) {
				button.removeAttribute( 'aria-busy' );
				button.textContent = label;
			} else {
				ui.busy( button, false );
			}
		} );
	}

	ui.on( '[data-ayzeo-action="audit-page"]', 'click', function ( event, button ) {
		event.preventDefault();
		auditPage( button, false );
	} );

	document.addEventListener( 'ayzeo:fix-applied', function ( event ) {
		var detail = event.detail || {};
		var el = document.getElementById( 'ayzeo-audit-drawer' );
		if ( ! el || el.hidden ) {
			return;
		}
		var button = el.querySelector( '[data-ayzeo-action="audit-page"]' );
		if ( button && ( ! detail.post_id || String( detail.post_id ) === button.getAttribute( 'data-post-id' ) ) ) {
			auditPage( button, true );
		}
	} );

	/* ---------- Deep scan ---------- */

	ui.on( '[data-ayzeo-action="audit-deep-scan"]', 'click', function ( event, button ) {
		event.preventDefault();
		var postId = parseInt( button.getAttribute( 'data-post-id' ) || '0', 10 ) || 0;
		var url = button.getAttribute( 'data-url' ) || '';
		// The Analysis module polls the platform job and opens its results drawer itself.
		if ( window.ayzeoAnalysis && typeof window.ayzeoAnalysis.startScan === 'function' ) {
			window.ayzeoAnalysis.startScan( url, postId, { button: button } ).then( function () {
				var reportButton = document.querySelector( '#ayzeo-audit-drawer [data-ayzeo-action="audit-page"]' );
				if ( reportButton ) {
					auditPage( reportButton, true );
				}
			} ).catch( function ( error ) {
				if ( error ) {
					ui.errorToast( error );
				}
			} );
			return;
		}
		ui.busy( button, true );
		api.post( 'ayzeo_audit_deep_scan', {
			post_id: postId,
			url: url
		} ).then( function ( payload ) {
			ui.toast( payload.message || __( 'Deep scan requested.' ), 'success', { duration: 8000 } );
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );

	/* ---------- Run, progress, cancel ---------- */

	function renderProgress( progress ) {
		if ( ! root ) {
			return;
		}
		var box = root.querySelector( '[data-ayzeo-audit-progress]' );
		var bar = root.querySelector( '[data-ayzeo-progress-bar]' );
		var text = root.querySelector( '[data-ayzeo-progress-text]' );
		var runButton = root.querySelector( '[data-ayzeo-action="audit-run"]' );
		var cancelButton = root.querySelector( '[data-ayzeo-action="audit-cancel"]' );
		var running = !! progress.is_running;
		root.setAttribute( 'data-running', running ? '1' : '0' );
		if ( box ) {
			box.hidden = ! running;
		}
		if ( bar ) {
			bar.max = Math.max( 1, Number( progress.total || 0 ) );
			bar.value = Number( progress.done || 0 );
		}
		if ( text ) {
			var line = sprintf( __( '%1$d of %2$d pages scanned. The rest run in the background, you can leave this page.' ), Number( progress.done || 0 ), Number( progress.total || 0 ) );
			if ( progress.current ) {
				line += ' ' + sprintf( __( 'Now: %s' ), progress.current );
			}
			text.textContent = line;
		}
		if ( runButton ) {
			runButton.disabled = running;
		}
		if ( cancelButton ) {
			cancelButton.hidden = ! running;
		}
	}

	function stopPolling() {
		polling = false;
		if ( pollTimer ) {
			window.clearTimeout( pollTimer );
			pollTimer = null;
		}
	}

	function pollOnce() {
		return api.post( 'ayzeo_audit_progress', {}, { retry: true } ).then( function ( payload ) {
			var progress = payload.progress || {};
			renderProgress( progress );
			if ( ! progress.is_running ) {
				stopPolling();
				if ( progress.status === 'completed' ) {
					ui.toast( __( 'Audit finished. Refreshing the results.' ), 'success', { duration: 2500 } );
				}
				window.setTimeout( function () {
					window.location.reload();
				}, 900 );
				return;
			}
			if ( polling ) {
				pollTimer = window.setTimeout( pollOnce, auditConfig.progressIntervalMs || 5000 );
			}
		} ).catch( function () {
			if ( polling ) {
				pollTimer = window.setTimeout( pollOnce, ( auditConfig.progressIntervalMs || 5000 ) * 2 );
			}
		} );
	}

	function startPolling() {
		if ( polling ) {
			return;
		}
		polling = true;
		pollTimer = window.setTimeout( pollOnce, auditConfig.progressIntervalMs || 5000 );
	}

	ui.on( '[data-ayzeo-action="audit-run"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		var box = root ? root.querySelector( '[data-ayzeo-audit-progress]' ) : null;
		var text = root ? root.querySelector( '[data-ayzeo-progress-text]' ) : null;
		if ( box ) {
			box.hidden = false;
		}
		if ( text ) {
			text.textContent = __( 'Selecting pages and scanning the first batch. This takes up to a minute.' );
		}
		api.post( 'ayzeo_audit_run', {}, { timeoutMs: 180000 } ).then( function ( payload ) {
			var progress = payload.progress || {};
			renderProgress( progress );
			if ( progress.is_running ) {
				ui.toast( payload.message || __( 'Audit started.' ), 'success' );
				startPolling();
			} else {
				ui.toast( payload.message || __( 'Audit finished.' ), 'success', { duration: 2500 } );
				window.setTimeout( function () {
					window.location.reload();
				}, 900 );
			}
		} ).catch( function ( error ) {
			ui.errorToast( error );
			ui.busy( button, false );
			if ( box ) {
				box.hidden = true;
			}
			if ( error && error.code === 'timeout' ) {
				startPolling();
			}
		} );
	} );

	ui.on( '[data-ayzeo-action="audit-cancel"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.confirm( {
			title: __( 'Cancel the audit?' ),
			message: __( 'Pages already scanned are kept. The remaining pages are skipped.' ),
			confirmLabel: __( 'Cancel audit' ),
			danger: true
		} ).then( function ( yes ) {
			if ( ! yes ) {
				return;
			}
			ui.busy( button, true );
			api.post( 'ayzeo_audit_cancel', {} ).then( function ( payload ) {
				stopPolling();
				ui.toast( payload.message || __( 'Audit cancelled.' ), 'success', { duration: 2500 } );
				window.setTimeout( function () {
					window.location.reload();
				}, 900 );
			} ).catch( function ( error ) {
				ui.errorToast( error );
				ui.busy( button, false );
			} );
		} );
	} );

	if ( root && root.getAttribute( 'data-running' ) === '1' ) {
		startPolling();
	}

	/* ---------- Settings ---------- */

	function renderRefList( kind, refs ) {
		var list = document.querySelector( '[data-ayzeo-reflist="' + kind + '"]' );
		if ( ! list ) {
			return;
		}
		var op = kind === 'pins' ? 'unpin' : 'include';
		list.innerHTML = ( refs || [] ).map( function ( ref ) {
			return '<li data-post-id="' + ui.escapeHtml( String( ref.id ) ) + '"><a href="' + ui.escapeHtml( ref.edit_url || ref.url || '#' ) + '">' + ui.escapeHtml( ref.title ) + '</a> ' +
				'<button type="button" class="ayzeo-btn ayzeo-btn--ghost ayzeo-btn--sm" data-ayzeo-action="audit-ref-remove" data-op="' + op + '" data-post-id="' + ui.escapeHtml( String( ref.id ) ) + '" aria-label="' + ui.escapeHtml( __( 'Remove' ) ) + '">' +
				'<svg class="ayzeo-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12"/><path d="M18 6 6 18"/></svg></button></li>';
		} ).join( '' );
	}

	function saveRef( op, data, button ) {
		ui.busy( button, true );
		data.op = op;
		return api.post( 'ayzeo_audit_settings', data ).then( function ( payload ) {
			renderRefList( 'pins', payload.pins );
			renderRefList( 'excludes', payload.excludes );
			ui.toast( payload.message || __( 'Saved.' ), 'success', { duration: 2500 } );
			return payload;
		} ).catch( function ( error ) {
			ui.errorToast( error );
			return null;
		} ).then( function ( payload ) {
			ui.busy( button, false );
			return payload;
		} );
	}

	ui.on( '[data-ayzeo-action="audit-ref-add"]', 'click', function ( event, button ) {
		event.preventDefault();
		var form = button.closest( 'form' );
		var input = form ? form.querySelector( 'input[name="' + ( button.getAttribute( 'data-op' ) === 'pin' ? 'pin_ref' : 'exclude_ref' ) + '"]' ) : null;
		var ref = input ? input.value.trim() : '';
		if ( ! ref ) {
			ui.toast( __( 'Enter a post ID or a URL of this site.' ), 'warning' );
			return;
		}
		saveRef( button.getAttribute( 'data-op' ), { ref: ref }, button ).then( function ( payload ) {
			if ( payload && input ) {
				input.value = '';
			}
		} );
	} );

	ui.on( '[data-ayzeo-action="audit-ref-remove"]', 'click', function ( event, button ) {
		event.preventDefault();
		saveRef( button.getAttribute( 'data-op' ), { post_id: button.getAttribute( 'data-post-id' ) }, button );
	} );

	ui.on( '[data-ayzeo-action="audit-flag"]', 'change', function ( event, checkbox ) {
		var flag = checkbox.getAttribute( 'data-flag' );
		var on = checkbox.checked;
		var op = flag === 'pin' ? ( on ? 'pin' : 'unpin' ) : ( on ? 'exclude' : 'include' );
		var box = checkbox.closest( '[data-ayzeo-audit-metabox]' );
		checkbox.disabled = true;
		api.post( 'ayzeo_audit_settings', { op: op, post_id: checkbox.getAttribute( 'data-post-id' ) } ).then( function ( payload ) {
			var post = payload.post || {};
			if ( box ) {
				var pin = box.querySelector( '[data-flag="pin"]' );
				var exclude = box.querySelector( '[data-flag="exclude"]' );
				if ( pin ) {
					pin.checked = !! post.pinned;
				}
				if ( exclude ) {
					exclude.checked = !! post.excluded;
				}
			}
			ui.toast( payload.message || __( 'Saved.' ), 'success', { duration: 2000 } );
		} ).catch( function ( error ) {
			checkbox.checked = ! on;
			ui.errorToast( error );
		} ).then( function () {
			checkbox.disabled = false;
		} );
	} );

	ui.on( '[data-ayzeo-audit-settings]', 'submit', function ( event, form ) {
		event.preventDefault();
		var button = form.querySelector( '[data-ayzeo-action="audit-settings-save"]' );
		var data = {
			audit_page_count: form.querySelector( '[name="audit_page_count"]' ) ? form.querySelector( '[name="audit_page_count"]' ).value : 20,
			weekly_audit: form.querySelector( '[name="weekly_audit"]' ) ? form.querySelector( '[name="weekly_audit"]' ).checked : false,
			audit_broken_links: form.querySelector( '[name="audit_broken_links"]' ) ? form.querySelector( '[name="audit_broken_links"]' ).checked : false
		};
		ui.busy( button, true );
		api.post( 'ayzeo_audit_settings', data ).then( function ( payload ) {
			ui.toast( payload.message || __( 'Saved.' ), 'success', { duration: 2500 } );
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );
} )( window, document );
