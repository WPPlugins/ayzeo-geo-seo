/**
 * IndexNow: settings form, key verification, bulk submission and the log on
 * the Indexing tab; the enable button on the Overview card; the
 * "Submit to IndexNow now" row action on list tables.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var config = window.ayzeoConfig || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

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

	var tabUrl = config.indexnow && config.indexnow.tabUrl ? config.indexnow.tabUrl : '';

	/* ---------- Tab ---------- */

	var root = document.getElementById( 'ayzeo-indexnow' );
	var form = document.getElementById( 'ayzeo-indexnow-form' );

	function setStatus( text, type ) {
		var status = document.getElementById( 'ayzeo-indexnow-status' );
		if ( ! status ) {
			return;
		}
		status.className = 'ayzeo-status' + ( type ? ' ayzeo-status--' + type : '' );
		status.textContent = text;
	}

	function badgeHtml( state ) {
		if ( state.enabled && state.paused ) {
			return '<span class="ayzeo-badge ayzeo-badge--warn">' + ui.escapeHtml( __( 'Paused' ) ) + '</span>';
		}
		if ( state.enabled ) {
			return '<span class="ayzeo-badge ayzeo-badge--good">' + ui.escapeHtml( __( 'On' ) ) + '</span>';
		}
		return '<span class="ayzeo-badge ayzeo-badge--neutral">' + ui.escapeHtml( __( 'Off' ) ) + '</span>';
	}

	function applyState( state ) {
		if ( ! state ) {
			return;
		}
		var badge = document.getElementById( 'ayzeo-indexnow-state-badge' );
		if ( badge ) {
			badge.innerHTML = badgeHtml( state );
		}
		if ( root ) {
			root.setAttribute( 'data-ayzeo-indexnow-enabled', state.enabled ? '1' : '0' );
		}
		if ( state.stats ) {
			Object.keys( state.stats ).forEach( function ( key ) {
				var el = document.querySelector( '[data-ayzeo-stat="' + key + '"]' );
				if ( el ) {
					el.textContent = String( state.stats[ key ] );
				}
			} );
		}
		var next = document.querySelector( '[data-ayzeo-stat="next_run"]' );
		if ( next ) {
			next.textContent = state.next_run_relative || __( 'none' );
			next.setAttribute( 'title', state.next_run || '' );
		}
		document.querySelectorAll( '[data-ayzeo-action="indexnow-bulk"], [data-ayzeo-action="indexnow-dispatch"]' ).forEach( function ( button ) {
			button.disabled = ! state.enabled;
		} );
		var keyEl = document.getElementById( 'ayzeo-indexnow-key' );
		if ( keyEl && state.key ) {
			keyEl.textContent = state.key;
		}
		var location = document.getElementById( 'ayzeo-indexnow-location' );
		if ( location && state.key_location ) {
			location.setAttribute( 'href', state.key_location );
			location.firstChild.nodeValue = state.key_location + ' ';
		}
		var mode = document.getElementById( 'ayzeo-indexnow-mode' );
		if ( mode && state.key_mode_label ) {
			mode.textContent = state.key_mode_label;
		}
	}

	function showConflicts( conflicts ) {
		var box = document.getElementById( 'ayzeo-indexnow-conflicts' );
		var list = document.getElementById( 'ayzeo-indexnow-conflict-list' );
		if ( ! box ) {
			return;
		}
		if ( list && Array.isArray( conflicts ) ) {
			list.innerHTML = conflicts.map( function ( item ) {
				return '<span class="ayzeo-indexnow-conflict">' + ui.escapeHtml( item.label ) + '<span class="ayzeo-text-muted"> (' + ui.escapeHtml( item.reason ) + ')</span></span>';
			} ).join( ' ' );
		}
		box.hidden = false;
	}

	function loadLog() {
		var body = document.getElementById( 'ayzeo-indexnow-rows' );
		if ( ! body ) {
			return Promise.resolve();
		}
		var statusFilter = document.querySelector( '[data-ayzeo-filter="status"]' );
		var actionFilter = document.querySelector( '[data-ayzeo-filter="action"]' );
		ui.setLoading( body, true );
		return api.post( 'ayzeo_indexnow_log', {
			status: statusFilter ? statusFilter.value : '',
			filter_action: actionFilter ? actionFilter.value : '',
			limit: 50
		}, { retry: true } ).then( function ( data ) {
			body.innerHTML = ui.sanitizeHtml( data.html || '' );
			applyState( data.state );
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			ui.setLoading( body, false );
		} );
	}

	if ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var save = document.getElementById( 'ayzeo-indexnow-save' );
			var data = ui.formData( form );
			delete data[ 'post_types[]' ];
			data.post_types = Array.prototype.map.call( form.querySelectorAll( 'input[name="post_types[]"]:checked' ), function ( input ) {
				return input.value;
			} );
			ui.busy( save, true );
			setStatus( __( 'Saving.' ) );
			api.post( 'ayzeo_indexnow_save', data ).then( function ( result ) {
				applyState( result.state );
				setStatus( result.message || __( 'Saved.' ), 'success' );
				ui.toast( result.message || __( 'Saved.' ), 'success' );
				if ( result.state && result.state.enabled && ! document.getElementById( 'ayzeo-indexnow-key' ) ) {
					window.setTimeout( function () {
						window.location.reload();
					}, 900 );
				}
				loadLog();
			} ).catch( function ( error ) {
				setStatus( error.message, 'error' );
				if ( error.code === 'conflict' ) {
					showConflicts( error.data && error.data.conflicts ? error.data.conflicts : [] );
					applyState( error.data ? error.data.state : null );
					ui.toast( error.message, 'warning' );
				} else {
					ui.errorToast( error );
				}
			} ).then( function () {
				ui.busy( save, false );
			} );
		} );

		document.querySelectorAll( '[data-ayzeo-filter]' ).forEach( function ( select ) {
			select.addEventListener( 'change', loadLog );
		} );
	}

	ui.on( '[data-ayzeo-action="indexnow-refresh"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		loadLog().then( function () {
			ui.busy( button, false );
		} );
	} );

	ui.on( '[data-ayzeo-action="indexnow-verify"]', 'click', function ( event, button ) {
		event.preventDefault();
		var result = document.getElementById( 'ayzeo-indexnow-verify-result' );
		ui.busy( button, true );
		api.post( 'ayzeo_indexnow_verify_key' ).then( function ( data ) {
			var text = data.message || '';
			if ( data.status ) {
				text += ' ' + sprintf( __( '(HTTP %s)' ), String( data.status ) );
			}
			ui.notice( result, text, data.ok ? 'success' : 'error' );
		} ).catch( function ( error ) {
			ui.notice( result, error.message, 'error' );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );

	ui.on( '[data-ayzeo-action="indexnow-rotate"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.confirm( {
			title: __( 'Generate a new key?' ),
			message: __( 'The current key file is replaced. Pending submissions use the new key; engines re-validate it on the next contact.' ),
			confirmLabel: __( 'Generate new key' )
		} ).then( function ( confirmed ) {
			if ( ! confirmed ) {
				return;
			}
			ui.busy( button, true );
			api.post( 'ayzeo_indexnow_rotate_key' ).then( function ( data ) {
				applyState( data.state );
				ui.notice( document.getElementById( 'ayzeo-indexnow-verify-result' ), '', 'info' );
				ui.toast( data.message || __( 'New key generated.' ), 'success' );
			} ).catch( function ( error ) {
				ui.errorToast( error );
			} ).then( function () {
				ui.busy( button, false );
			} );
		} );
	} );

	ui.on( '[data-ayzeo-action="indexnow-resume"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		api.post( 'ayzeo_indexnow_resume' ).then( function ( data ) {
			ui.toast( data.message || __( 'Submissions resumed.' ), 'success' );
			window.setTimeout( function () {
				window.location.reload();
			}, 900 );
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );

	ui.on( '[data-ayzeo-action="indexnow-bulk"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.confirm( {
			title: __( 'Submit all published URLs?' ),
			message: __( 'Every published, eligible post of the selected post types is queued and sent in batches of up to 10,000 URLs with the next dispatch. Engines tolerate repeated submissions.' ),
			confirmLabel: __( 'Queue everything' )
		} ).then( function ( confirmed ) {
			if ( ! confirmed ) {
				return;
			}
			ui.busy( button, true );
			api.post( 'ayzeo_indexnow_bulk', {}, { timeoutMs: 180000 } ).then( function ( data ) {
				ui.toast( data.message || __( 'Queued.' ), 'success', { duration: 10000 } );
				applyState( data.state );
				loadLog();
			} ).catch( function ( error ) {
				ui.errorToast( error );
			} ).then( function () {
				ui.busy( button, false );
			} );
		} );
	} );

	ui.on( '[data-ayzeo-action="indexnow-dispatch"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		api.post( 'ayzeo_indexnow_dispatch', {}, { timeoutMs: 90000 } ).then( function ( data ) {
			var type = data.summary && ( data.summary.status === 'sent' || data.summary.status === 'idle' ) ? 'success' : 'warning';
			ui.toast( data.message || __( 'Dispatch finished.' ), type, { duration: 8000 } );
			applyState( data.state );
			loadLog();
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );

	/* ---------- Overview card ---------- */

	ui.on( '[data-ayzeo-action="indexnow-enable"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		api.post( 'ayzeo_indexnow_save', { enabled: 1 } ).then( function ( data ) {
			ui.toast( data.message || __( 'IndexNow enabled.' ), 'success' );
			window.setTimeout( function () {
				window.location.reload();
			}, 800 );
		} ).catch( function ( error ) {
			if ( error.code === 'conflict' && tabUrl ) {
				ui.toast( error.message, 'warning', { html: ui.escapeHtml( error.message ) + ' <a href="' + ui.escapeHtml( tabUrl ) + '">' + ui.escapeHtml( __( 'Open IndexNow' ) ) + '</a>', duration: 12000 } );
			} else {
				ui.errorToast( error );
			}
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );

	/* ---------- List tables ---------- */

	ui.on( '.ayzeo-indexnow-link', 'click', function ( event, link ) {
		event.preventDefault();
		if ( link.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		var label = link.textContent;
		var postId = link.getAttribute( 'data-post-id' ) || 0;
		link.setAttribute( 'aria-busy', 'true' );
		link.textContent = __( 'Queueing' );
		api.post( 'ayzeo_indexnow_submit_now', { post_id: postId } ).then( function ( data ) {
			ui.toast( data.message || __( 'Queued.' ), data.queued ? 'success' : 'warning' );
			if ( data.queued ) {
				var cell = document.querySelector( '#post-' + postId + ' .column-ayzeo_indexnow .ayzeo-cell' );
				if ( cell ) {
					cell.innerHTML = '<span class="ayzeo-badge ayzeo-badge--accent">' + ui.escapeHtml( __( 'Pending' ) ) + '</span> <span class="ayzeo-text-muted">' + ui.escapeHtml( __( 'just now' ) ) + '</span>';
				}
			}
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			link.removeAttribute( 'aria-busy' );
			link.textContent = label;
		} );
	} );
} )( window, document );
