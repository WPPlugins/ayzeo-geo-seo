/**
 * llms.txt editor: live preview, save, local draft, Ayzeo draft from a
 * platform scan, automatic updates and llms-full.txt.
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
	var local = document.getElementById( 'ayzeo-llms-local' );
	var hint = document.getElementById( 'ayzeo-llms-summary-hint' );
	var options = document.getElementById( 'ayzeo-llms-options' );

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

	// Text of the live file as last seen, to tell typed text from loaded text.
	var saved = raw.value;

	function setText( text ) {
		raw.value = text;
		renderPreview();
		if ( generate ) {
			generate.setAttribute( 'data-has-content', text.trim() ? '1' : '0' );
		}
	}

	function show( id, on ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.hidden = ! on;
		}
	}

	function applyStatus( data ) {
		if ( ! data || ! options ) {
			return;
		}
		last = data;
		document.getElementById( 'ayzeo-llms-keep' ).checked = data.keep_updated;
		document.getElementById( 'ayzeo-llms-full' ).checked = data.publish_full;
		document.getElementById( 'ayzeo-llms-auto-message' ).textContent = data.auto_message;
		document.getElementById( 'ayzeo-llms-full-message' ).textContent = data.full_message;
		show( 'ayzeo-llms-paused', data.paused );
		show( 'ayzeo-llms-full-link', data.full_ready );
		options.querySelector( '[data-ayzeo-action="llms-rebuild-full"]' ).hidden = ! data.publish_full;
		if ( typeof data.llms_txt === 'string' && data.llms_txt !== saved ) {
			// A background build replaced the live file: follow it unless something was typed.
			if ( raw.value === saved ) {
				setText( data.llms_txt );
			}
			saved = data.llms_txt;
		}
	}

	function askReload( id ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.textContent = __( 'Reload to see the current state.' );
		}
	}

	// Counts saves and switch changes. A status reply asked for before the latest one is outdated.
	var version = 0;
	function touch() {
		version += 1;
	}

	var inFlight = 0;
	function lockSwitches( on ) {
		inFlight += on ? 1 : -1;
		document.querySelectorAll( '[data-ayzeo-llms-setting]' ).forEach( function ( input ) {
			input.disabled = inFlight > 0;
		} );
	}

	var watching = false;
	var last = { busy: false, keep_updated: false, publish_full: false };
	function watch() {
		if ( watching ) {
			return;
		}
		watching = true;
		var pause = 10000;
		var deadline = Date.now() + 900000;

		function giveUp() {
			watching = false;
			if ( last.publish_full ) {
				askReload( 'ayzeo-llms-full-message' );
			}
			if ( last.keep_updated ) {
				askReload( 'ayzeo-llms-auto-message' );
			}
		}

		function tick() {
			var asked = version;
			api.post( 'ayzeo_llms_status', {}, { retry: true } ).then( function ( data ) {
				var current = asked === version && inFlight === 0;
				if ( current ) {
					applyStatus( data );
				}
				if ( current && ! data.busy ) {
					watching = false;
				} else if ( Date.now() > deadline ) {
					giveUp();
				} else {
					window.setTimeout( tick, pause );
					pause = Math.min( 30000, pause * 1.5 );
				}
			} ).catch( giveUp );
		}
		tick();
	}

	function afterAction( data ) {
		applyStatus( data.status );
		if ( data.message ) {
			ui.toast( data.message, data.warning ? 'warning' : 'success' );
		}
		if ( data.status && data.status.busy ) {
			watch();
		}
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
		touch();
		lockSwitches( true );
		setStatus( __( 'Saving.' ) );
		api.post( 'ayzeo_save_llms_txt', { llms_txt: raw.value } ).then( function ( data ) {
			if ( typeof data.llms_txt === 'string' ) {
				saved = data.llms_txt;
				if ( data.llms_txt !== raw.value ) {
					raw.value = data.llms_txt;
					renderPreview();
				}
			}
			applyStatus( data.status );
			setStatus( data.message || __( 'Saved.' ), 'success' );
			ui.toast( data.message || __( 'llms.txt saved.' ), 'success' );
			if ( generate ) {
				generate.setAttribute( 'data-has-content', raw.value.trim() ? '1' : '0' );
			}
		} ).catch( function ( error ) {
			setStatus( error.message, 'error' );
			ui.errorToast( error );
		} ).then( function () {
			touch();
			lockSwitches( false );
			ui.busy( save, false );
		} );
	} );

	function runGenerate() {
		ui.busy( generate, true );
		ui.busy( save, true );
		touch();
		lockSwitches( true );
		setStatus( __( 'Scanning your home page. This takes 30 seconds to a few minutes.' ) );
		api.post( 'ayzeo_run_llms_txt_analysis' ).then( function ( data ) {
			if ( data.unchanged ) {
				// The scan found a valid file and suggests nothing: the
				// editor and the live file stay as they are.
				applyStatus( data.status );
				setStatus( data.message, 'success' );
				ui.toast( data.message, 'success' );
				return;
			}
			saved = data.llms_txt || '';
			setText( saved );
			show( 'ayzeo-llms-summary-hint', false );
			applyStatus( data.status );
			setStatus( data.message || __( 'Generated.' ), 'success' );
			ui.toast( data.message || __( 'llms.txt generated.' ), 'success' );
		} ).catch( function ( error ) {
			setStatus( error.message, 'error' );
			ui.errorToast( error );
		} ).then( function () {
			touch();
			lockSwitches( false );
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

	/* ---------- Local draft ---------- */

	function useDraft( data ) {
		setText( data.llms_txt );
		if ( hint ) {
			hint.hidden = !! data.has_tagline;
		}
		setStatus( data.message, 'success' );
	}

	if ( local ) {
		local.addEventListener( 'click', function () {
			ui.busy( local, true );
			setStatus( __( 'Checking your published pages. This can take about ten seconds.' ) );
			api.post( 'ayzeo_llms_generate' ).then( function ( data ) {
				if ( ! raw.value.trim() || raw.value === data.llms_txt ) {
					useDraft( data );
					return;
				}
				return ui.confirm( {
					title: __( 'Replace the text in the editor?' ),
					message: __( 'The new draft differs from the text in the editor. Your published llms.txt does not change until you press Save.' ),
					confirmLabel: __( 'Replace the text' )
				} ).then( function ( confirmed ) {
					if ( confirmed ) {
						useDraft( data );
					} else {
						setStatus( '' );
					}
				} );
			} ).catch( function ( error ) {
				setStatus( error.message, 'error' );
				ui.errorToast( error );
			} ).then( function () {
				ui.busy( local, false );
			} );
		} );
	}

	/* ---------- Switches and background builds ---------- */

	function send( action, data ) {
		touch();
		lockSwitches( true );
		return api.post( action, data ).then( function ( answer ) {
			touch();
			lockSwitches( false );
			afterAction( answer );
		}, function ( error ) {
			touch();
			lockSwitches( false );
			throw error;
		} );
	}

	function switchSetting( setting, on, button ) {
		if ( button ) {
			ui.busy( button, true );
		}
		send( 'ayzeo_llms_settings', { setting: setting, on: on ? '1' : '0' } ).catch( function ( error ) {
			var input = document.querySelector( '[data-ayzeo-llms-setting="' + setting + '"]' );
			if ( input ) {
				input.checked = ! on;
			}
			ui.errorToast( error );
		} ).then( function () {
			if ( button ) {
				ui.busy( button, false );
			}
		} );
	}

	function runAction( action, button ) {
		ui.busy( button, true );
		send( action ).catch( ui.errorToast ).then( function () {
			ui.busy( button, false );
		} );
	}

	ui.on( '[data-ayzeo-llms-setting]', 'change', function ( event, input ) {
		switchSetting( input.getAttribute( 'data-ayzeo-llms-setting' ), input.checked );
	} );

	ui.on( '[data-ayzeo-action="llms-keep-off"]', 'click', function ( event, button ) {
		switchSetting( 'keep_updated', false, button );
	} );

	ui.on( '[data-ayzeo-action="llms-rebuild-full"]', 'click', function ( event, button ) {
		runAction( 'ayzeo_llms_rebuild_full', button );
	} );

	ui.on( '[data-ayzeo-action="llms-resume"]', 'click', function ( event, button ) {
		ui.confirm( {
			title: __( 'Replace the current llms.txt?' ),
			message: __( 'The published file is replaced with a version generated from this site. Copy your text first if you want to keep it.' ),
			confirmLabel: __( 'Resume and replace' )
		} ).then( function ( confirmed ) {
			if ( confirmed ) {
				runAction( 'ayzeo_llms_resume', button );
			}
		} );
	} );

	if ( options && options.getAttribute( 'data-ayzeo-busy' ) === '1' ) {
		last.keep_updated = document.getElementById( 'ayzeo-llms-keep' ).checked;
		last.publish_full = document.getElementById( 'ayzeo-llms-full' ).checked;
		watch();
	}
} )( window, document );
