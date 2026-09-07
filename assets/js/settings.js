/**
 * Settings screen: token test and save, disconnect, refresh, loopback test,
 * copy debug info.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	function sprintf() {
		if ( i18n && typeof i18n.sprintf === 'function' ) {
			return i18n.sprintf.apply( null, arguments );
		}
		var args = Array.prototype.slice.call( arguments );
		var text = args.shift();
		return text.replace( /%(\d+\$)?[sd]/g, function () {
			return args.shift();
		} );
	}

	var tokenInput = document.getElementById( 'ayzeo-token' );
	var tokenStatus = document.getElementById( 'ayzeo-token-status' );
	var tokenForm = document.getElementById( 'ayzeo-token-form' );

	function tokenValue() {
		return tokenInput ? tokenInput.value.trim() : '';
	}

	function describeProject( project ) {
		if ( ! project || ! project.domain ) {
			return '';
		}
		if ( project.plan ) {
			/* translators: 1: project name, 2: domain, 3: plan */
			return ' ' + sprintf( __( 'Project %1$s on %2$s, plan %3$s.' ), project.name || '', project.domain, project.plan );
		}
		/* translators: 1: project name, 2: domain */
		return ' ' + sprintf( __( 'Project %1$s on %2$s.' ), project.name || '', project.domain );
	}

	function testToken( button ) {
		var token = tokenValue();
		if ( ! token ) {
			ui.notice( tokenStatus, __( 'Enter a token first.' ), 'warning' );
			tokenInput.focus();
			return;
		}
		ui.busy( button, true );
		ui.notice( tokenStatus, '', 'info' );
		api.post( 'ayzeo_test_token', { token: token } ).then( function ( data ) {
			ui.notice( tokenStatus, ( data.message || __( 'Token is valid.' ) ) + describeProject( data.project ), 'success' );
		} ).catch( function ( error ) {
			ui.notice( tokenStatus, error.message, 'error' );
		} ).then( function () {
			ui.busy( button, false );
		} );
	}

	function saveToken( button ) {
		var token = tokenValue();
		if ( ! token ) {
			ui.notice( tokenStatus, __( 'Enter a token first.' ), 'warning' );
			tokenInput.focus();
			return;
		}
		ui.busy( button, true );
		ui.notice( tokenStatus, '', 'info' );
		api.post( 'ayzeo_save_token', { token: token } ).then( function ( data ) {
			ui.notice( tokenStatus, ( data.message || '' ) + describeProject( data.project ), 'success' );
			ui.toast( data.message || __( 'Connected.' ), 'success' );
			window.setTimeout( function () {
				window.location.reload();
			}, 900 );
		} ).catch( function ( error ) {
			ui.notice( tokenStatus, error.message, 'error' );
			ui.errorToast( error );
			ui.busy( button, false );
		} );
	}

	if ( tokenForm ) {
		tokenForm.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			saveToken( tokenForm.querySelector( '[data-ayzeo-action="save-token"]' ) );
		} );
	}

	ui.on( '[data-ayzeo-action="test-token"]', 'click', function ( event, button ) {
		event.preventDefault();
		testToken( button );
	} );

	ui.on( '[data-ayzeo-action="disconnect"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.confirm( {
			title: __( 'Disconnect this site?' ),
			message: __( 'The API token is removed from WordPress. Scans, AI queries and content generation stop working until you connect again. Your data on ayzeo.com stays untouched.' ),
			confirmLabel: __( 'Disconnect' ),
			danger: true
		} ).then( function ( confirmed ) {
			if ( ! confirmed ) {
				return;
			}
			ui.busy( button, true );
			api.post( 'ayzeo_disconnect' ).then( function ( data ) {
				ui.toast( data.message || __( 'Disconnected.' ), 'success' );
				window.setTimeout( function () {
					window.location.reload();
				}, 700 );
			} ).catch( function ( error ) {
				ui.toast( error.message, 'error' );
				ui.busy( button, false );
			} );
		} );
	} );

	ui.on( '[data-ayzeo-action="refresh-project"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		api.post( 'ayzeo_refresh_project' ).then( function ( data ) {
			ui.toast( data.message || __( 'Refreshed.' ), 'success' );
			window.setTimeout( function () {
				window.location.reload();
			}, 700 );
		} ).catch( function ( error ) {
			ui.toast( error.message, 'error' );
			ui.busy( button, false );
		} );
	} );

	ui.on( '[data-ayzeo-action="loopback-test"]', 'click', function ( event, button ) {
		event.preventDefault();
		ui.busy( button, true );
		api.post( 'ayzeo_loopback_test', {}, { retry: true } ).then( function ( data ) {
			var result = data.loopback || {};
			var cell = document.getElementById( 'ayzeo-loopback' );
			if ( cell ) {
				var badge = document.createElement( 'span' );
				badge.className = 'ayzeo-badge ayzeo-badge--' + ( result.ok ? 'good' : 'bad' );
				badge.textContent = result.ok ? __( 'OK' ) : __( 'Failed' );
				var text = document.createElement( 'span' );
				text.className = 'ayzeo-text-muted';
				/* translators: 1: HTTP status, 2: milliseconds */
				text.textContent = ' ' + sprintf( __( 'HTTP %1$s, %2$s ms' ), String( result.status || 0 ), String( result.ms || 0 ) ) + ( result.message ? '. ' + result.message : '' ) + ' ';
				cell.innerHTML = '';
				cell.appendChild( badge );
				cell.appendChild( text );
				cell.appendChild( button );
			}
			ui.toast( data.message || '', result.ok ? 'success' : 'warning' );
		} ).catch( function ( error ) {
			ui.toast( error.message, 'error' );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );

	ui.on( '[data-ayzeo-action="copy-debug"]', 'click', function ( event ) {
		event.preventDefault();
		var area = document.getElementById( 'ayzeo-debug-info' );
		if ( area ) {
			ui.copy( area.value, __( 'Debug info copied.' ) );
		}
	} );
} )( window, document );
