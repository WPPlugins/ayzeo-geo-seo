/**
 * Posts and Pages list tables: "Scan with Ayzeo" row action.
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

	ui.on( '.ayzeo-scan-link', 'click', function ( event, link ) {
		event.preventDefault();
		if ( link.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		var label = link.textContent;
		link.setAttribute( 'aria-busy', 'true' );
		link.textContent = __( 'Scanning, this takes up to a few minutes' );
		api.post( 'ayzeo_scan_post', {
			url: link.getAttribute( 'data-url' ) || '',
			post_id: link.getAttribute( 'data-post-id' ) || 0
		} ).then( function ( data ) {
			var score = data.data && typeof data.data.scorePercent === 'number' ? data.data.scorePercent : null;
			var overview = config.screens && config.screens[ 'ayzeo-overview' ] ? config.screens[ 'ayzeo-overview' ] : '';
			var report = data.data && data.data.iframeUrl ? data.data.iframeUrl : '';
			/* translators: %s: score in percent */
			var text = score === null ? ( data.message || __( 'Scan complete.' ) ) : sprintf( __( 'Scan complete. Score: %s%%.' ), String( score ) );
			var html = ui.escapeHtml( text );
			if ( report ) {
				html += ' <a href="' + ui.escapeHtml( report ) + '" target="_blank" rel="noopener noreferrer">' + ui.escapeHtml( __( 'View report' ) ) + '</a>';
			} else if ( overview ) {
				html += ' <a href="' + ui.escapeHtml( overview ) + '">' + ui.escapeHtml( __( 'Open Overview' ) ) + '</a>';
			}
			ui.toast( text, 'success', { html: html, duration: 10000 } );
		} ).catch( function ( error ) {
			ui.errorToast( error );
		} ).then( function () {
			link.removeAttribute( 'aria-busy' );
			link.textContent = label;
		} );
	} );
} )( window, document );
