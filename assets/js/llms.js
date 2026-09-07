/**
 * llms.txt editor: live preview, save, generate from a platform scan.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	var form = document.getElementById( 'ayzeo-llms-form' );
	var raw = document.getElementById( 'ayzeo-llms-raw' );
	var preview = document.getElementById( 'ayzeo-llms-preview' );
	var status = document.getElementById( 'ayzeo-llms-status' );
	var generate = document.getElementById( 'ayzeo-llms-generate' );
	var save = document.getElementById( 'ayzeo-llms-save' );

	if ( ! form || ! raw ) {
		return;
	}

	function setStatus( text, type ) {
		if ( ! status ) {
			return;
		}
		status.className = 'ayzeo-status' + ( type ? ' ayzeo-status--' + type : '' );
		status.textContent = text;
	}

	var timer = null;
	function renderPreview() {
		if ( ! preview ) {
			return;
		}
		var value = raw.value;
		preview.innerHTML = value.trim() ? ui.markdown( value ) : '<p class="ayzeo-text-muted">' + ui.escapeHtml( __( 'The preview appears here while you type.' ) ) + '</p>';
	}

	raw.addEventListener( 'input', function () {
		if ( timer ) {
			window.clearTimeout( timer );
		}
		timer = window.setTimeout( renderPreview, 200 );
	} );
	renderPreview();

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		ui.busy( save, true );
		setStatus( __( 'Saving.' ) );
		api.post( 'ayzeo_save_llms_txt', { llms_txt: raw.value } ).then( function ( data ) {
			if ( typeof data.llms_txt === 'string' && data.llms_txt !== raw.value ) {
				raw.value = data.llms_txt;
				renderPreview();
			}
			setStatus( data.message || __( 'Saved.' ), 'success' );
			ui.toast( data.message || __( 'llms.txt saved.' ), 'success' );
			if ( generate ) {
				generate.setAttribute( 'data-has-content', raw.value.trim() ? '1' : '0' );
			}
		} ).catch( function ( error ) {
			setStatus( error.message, 'error' );
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( save, false );
		} );
	} );

	function runGenerate() {
		ui.busy( generate, true );
		ui.busy( save, true );
		setStatus( __( 'Scanning your home page. This takes 30 seconds to a few minutes.' ) );
		api.post( 'ayzeo_run_llms_txt_analysis' ).then( function ( data ) {
			raw.value = data.llms_txt || '';
			renderPreview();
			generate.setAttribute( 'data-has-content', raw.value.trim() ? '1' : '0' );
			setStatus( data.message || __( 'Generated.' ), 'success' );
			ui.toast( data.message || __( 'llms.txt generated.' ), 'success' );
		} ).catch( function ( error ) {
			setStatus( error.message, 'error' );
			ui.errorToast( error );
		} ).then( function () {
			ui.busy( generate, false );
			ui.busy( save, false );
		} );
	}

	if ( generate ) {
		generate.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			if ( generate.getAttribute( 'data-has-content' ) === '1' || raw.value.trim() ) {
				ui.confirm( {
					title: __( 'Replace the current llms.txt?' ),
					message: __( 'Generating runs a platform scan of your home page and replaces the editor content with the suggested file. It is saved immediately.' ),
					confirmLabel: __( 'Generate and replace' )
				} ).then( function ( confirmed ) {
					if ( confirmed ) {
						runGenerate();
					}
				} );
				return;
			}
			runGenerate();
		} );
	}
} )( window, document );
