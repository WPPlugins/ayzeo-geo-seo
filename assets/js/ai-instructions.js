/**
 * AI instructions page tab: text from the answers, first draft from Ayzeo,
 * preview, and the WordPress page draft.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	var form = document.getElementById( 'ayzeo-ai-page-form' );
	var raw = document.getElementById( 'ayzeo-ai-page-text' );
	var preview = document.getElementById( 'ayzeo-ai-page-preview' );
	var brackets = document.getElementById( 'ayzeo-ai-page-brackets' );
	var status = document.getElementById( 'ayzeo-ai-page-status' );
	var limits = document.getElementById( 'ayzeo-ai-page-limits' );
	var stateCard = document.getElementById( 'ayzeo-ai-page-state' );
	var build = document.getElementById( 'ayzeo-ai-page-build' );
	var saveButton = document.querySelector( '[data-ayzeo-action="ai-page-save"]' );

	// A failed Ayzeo call that ran this long may still end in a finished draft.
	var SLOW_MS = 20000;

	// A proxy in between gave up waiting.
	var PROXY_TIMEOUTS = [ 504, 524 ];

	if ( ! form || ! raw ) {
		return;
	}

	function setStatus( text, type ) {
		status.className = 'ayzeo-status' + ( type ? ' ayzeo-status--' + type : '' );
		status.textContent = text;
	}

	function fail( error ) {
		setStatus( error.message, 'error' );
		ui.errorToast( error );
	}

	/**
	 * Same reading as the page converter: HTML is text, images are links and
	 * every line end is a line break.
	 */
	function renderPreview() {
		var value = raw.value;
		// [word] that is no link label, such as [Add your pricing].
		brackets.hidden = ! /\[[^\[\]\n]+\](?!\()/.test( value );
		preview.innerHTML = value.trim()
			? ui.markdown( value.replace( /</g, '&lt;' ).replace( /!+\[/g, '[' ).replace( /([^\n])\n(?=[^\n])/g, '$1  \n' ) )
			: '<p class="ayzeo-text-muted">' + ui.escapeHtml( __( 'The preview appears here while you type.' ) ) + '</p>';
	}

	var timer = null;
	raw.addEventListener( 'input', function () {
		if ( timer ) {
			window.clearTimeout( timer );
		}
		timer = window.setTimeout( renderPreview, 200 );
	} );
	renderPreview();

	// The text the page draft was last written with.
	var savedText = raw.value;

	window.addEventListener( 'beforeunload', function ( event ) {
		// Without the save button (the page is published) nobody could save the text here.
		if ( saveButton && ! saveButton.hidden && raw.value !== savedText ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	/**
	 * Puts a text into the box; asks first when it would replace another one.
	 *
	 * @param {Object} data { text, message }.
	 * @return {Promise} Settles when the question is answered.
	 */
	function useText( data ) {
		function apply() {
			raw.value = data.text;
			renderPreview();
			setStatus( data.message, 'success' );
		}
		if ( ! raw.value.trim() || raw.value.trim() === data.text.trim() ) {
			apply();
			return Promise.resolve();
		}
		return ui.confirm( {
			title: __( 'Replace the page text?' ),
			message: __( 'The new text differs from the text in the box. Your WordPress page does not change until you create or update the draft.' ),
			confirmLabel: __( 'Replace the text' ),
			returnFocus: raw
		} ).then( function ( confirmed ) {
			if ( confirmed ) {
				apply();
			} else {
				setStatus( '' );
			}
		} );
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		var answers = ui.formData( form );
		answers.excluded = Array.prototype.map.call( form.querySelectorAll( '[data-ayzeo-ai-page-link]:not(:checked)' ), function ( input ) {
			return input.value;
		} );
		ui.busy( build, true );
		setStatus( '' );
		api.post( 'ayzeo_ai_page_build', { answers: answers } ).then( useText ).catch( fail ).then( function () {
			ui.busy( build, false );
		} );
	} );

	/* ---------- Page draft ---------- */

	function save( button, overwrite ) {
		var text = raw.value;
		ui.busy( button, true );
		setStatus( __( 'Saving.' ) );
		return api.post( 'ayzeo_ai_page_save', { text: text, overwrite: overwrite } ).then( function ( data ) {
			savedText = text;
			stateCard.innerHTML = data.html;
			button.textContent = button.getAttribute( 'data-label-update' );
			setStatus( data.message, 'success' );
			ui.toast( data.message, 'success' );
		} ).catch( function ( error ) {
			if ( error.code === 'page_exists' && error.data && error.data.html ) {
				stateCard.innerHTML = error.data.html;
				button.hidden = true;
			}
			if ( error.code !== 'draft_edited' || overwrite ) {
				fail( error );
				return;
			}
			setStatus( '' );
			return ui.confirm( {
				title: __( 'Replace your changes in WordPress?' ),
				message: __( 'The page draft was changed in the WordPress editor. Updating replaces its title and content with the text in this box.' ),
				confirmLabel: __( 'Replace the draft' ),
				danger: true
			} ).then( function ( confirmed ) {
				return confirmed ? save( button, true ) : null;
			} );
		} ).then( function () {
			ui.busy( button, false );
		} );
	}

	ui.on( '[data-ayzeo-action="ai-page-save"]', 'click', function ( event, button ) {
		if ( ! raw.value.trim() ) {
			setStatus( __( 'Build or write the page text first.' ), 'error' );
			raw.focus();
			return;
		}
		save( button, false );
	} );

	ui.on( '[data-ayzeo-action="ai-page-copy"]', 'click', function () {
		ui.copy( raw.value );
	} );

	/* ---------- First draft from Ayzeo ---------- */

	ui.on( '[data-ayzeo-action="ai-page-ayzeo"]', 'click', function ( event, button ) {
		var started = Date.now();
		ui.busy( button, true );
		setStatus( __( 'Ayzeo is reading your home page and writing. This can take a few minutes.' ) );
		api.post( 'ayzeo_ai_page_ayzeo_draft' ).then( function ( data ) {
			if ( limits && data.limits_text ) {
				limits.textContent = data.limits_text;
			}
			return useText( data );
		} ).catch( function ( error ) {
			var cut = Date.now() - started > SLOW_MS && [ 'network', 'invalid_response', 'timeout' ].indexOf( error.code ) !== -1;
			if ( cut || PROXY_TIMEOUTS.indexOf( error.status ) !== -1 ) {
				// The host cut the connection; Ayzeo keeps the finished draft for a day.
				error = new api.ApiError( 'timeout', __( 'The answer took too long. Ayzeo may still be writing. Try again in a minute: a finished draft is then ready and does not count again.' ), 0 );
			}
			if ( limits && error.data && error.data.limits_text ) {
				limits.textContent = error.data.limits_text;
			}
			fail( error );
		} ).then( function () {
			ui.busy( button, false );
		} );
	} );
} )( window, document );
