/**
 * AI crawlers tab: per-bot toggles, block preview, copy, re-run buttons.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	var root = document.getElementById( 'ayzeo-robots' );
	var form = document.getElementById( 'ayzeo-robots-form' );
	if ( ! root || ! form ) {
		return;
	}

	function setStatus( text, type ) {
		var status = document.getElementById( 'ayzeo-robots-status' );
		if ( ! status ) {
			return;
		}
		status.className = 'ayzeo-status' + ( type ? ' ayzeo-status--' + type : '' );
		status.textContent = text;
	}

	function majorWarning() {
		var warning = document.getElementById( 'ayzeo-robots-major-warning' );
		if ( ! warning ) {
			return;
		}
		var blocked = Array.prototype.filter.call( form.querySelectorAll( 'input[name="allowed_bots[]"][data-major="1"]' ), function ( input ) {
			return ! input.checked;
		} );
		warning.hidden = blocked.length === 0;
	}

	form.addEventListener( 'change', function ( event ) {
		var input = event.target;
		if ( input && input.name === 'allowed_bots[]' ) {
			var card = input.closest( '.ayzeo-bot' );
			if ( card ) {
				card.classList.toggle( 'is-on', input.checked );
				card.classList.toggle( 'is-off', ! input.checked );
			}
			majorWarning();
		}
	} );

	function applyState( state ) {
		if ( ! state ) {
			return;
		}
		var badge = document.getElementById( 'ayzeo-robots-state-badge' );
		if ( badge ) {
			badge.innerHTML = state.enabled
				? '<span class="ayzeo-badge ayzeo-badge--good">' + ui.escapeHtml( __( 'On' ) ) + '</span>'
				: '<span class="ayzeo-badge ayzeo-badge--neutral">' + ui.escapeHtml( __( 'Off' ) ) + '</span>';
		}
		var block = document.getElementById( 'ayzeo-robots-block' );
		if ( block && typeof state.block === 'string' ) {
			block.value = state.block;
		}
		var note = document.getElementById( 'ayzeo-robots-block-note' );
		if ( note ) {
			var empty = state.physical && ! state.block;
			note.hidden = ! empty;
			note.textContent = empty ? __( 'Your robots.txt already declares every bot. Nothing to paste.' ) : '';
		}
		if ( state.verdict ) {
			var allows = root.querySelector( '[data-ayzeo-verdict="allows_ai"]' );
			if ( allows ) {
				allows.className = 'ayzeo-check ayzeo-check--' + ( state.verdict.allows_ai ? 'pass' : 'fail' );
			}
			var explicit = root.querySelector( '[data-ayzeo-verdict="explicit_policy"]' );
			if ( explicit ) {
				explicit.className = 'ayzeo-check ayzeo-check--' + ( state.verdict.explicit_policy ? 'pass' : 'warn' );
			}
			Object.keys( state.verdict.per_bot || {} ).forEach( function ( token ) {
				var el = root.querySelector( '[data-ayzeo-bot-status="' + token + '"]' );
				if ( ! el ) {
					return;
				}
				var map = {
					'explicit-allow': __( 'explicit allow in robots.txt' ),
					'explicit-disallow': __( 'explicit disallow in robots.txt' ),
					'wildcard-only': __( 'covered by the * group only' )
				};
				el.textContent = map[ state.verdict.per_bot[ token ] ] || __( 'not mentioned in robots.txt' );
			} );
		}
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		var save = document.getElementById( 'ayzeo-robots-save' );
		var data = {
			enabled: form.querySelector( 'input[name="enabled"]' ).checked ? 1 : 0,
			allowed_bots: Array.prototype.map.call( form.querySelectorAll( 'input[name="allowed_bots[]"]:checked' ), function ( input ) {
				return input.value;
			} )
		};
		ui.busy( save, true );
		setStatus( __( 'Saving.' ) );
		api.post( 'ayzeo_robots_save', data ).then( function ( result ) {
			applyState( result.state );
			setStatus( result.message || __( 'Saved.' ), 'success' );
			ui.toast( result.message || __( 'Saved.' ), 'success', { duration: 8000 } );
		} ).catch( function ( error ) {
			setStatus( error.message, 'error' );
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( save, false );
		} );
	} );

	ui.on( '[data-ayzeo-action="robots-copy"]', 'click', function ( event ) {
		event.preventDefault();
		var block = document.getElementById( 'ayzeo-robots-block' );
		if ( block ) {
			ui.copy( block.value, __( 'Block copied. Paste it at the end of your robots.txt.' ) );
		}
	} );

	ui.on( '[data-ayzeo-action="robots-rerun"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		api.post( 'ayzeo_robots_rerun', { target: button.getAttribute( 'data-target' ) || '' } ).then( function ( data ) {
			ui.toast( data.message || __( 'Requested.' ), 'success', { duration: 8000 } );
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );
} )( window, document );
