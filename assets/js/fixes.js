/**
 * Fix engine: preview modal, apply with confirmation, revert. Buttons carry
 * data-ayzeo-action="fix-preview" with data-fix-id, data-check-id,
 * data-post-id and data-url; they live in the audit report drawer, the site
 * checks card and the meta box. After an apply the script dispatches
 * "ayzeo:fix-applied" so the audit script can rescan the page.
 */
( function ( window, document ) {
	'use strict';

	var api = window.ayzeoApi;
	var ui = window.ayzeoUI;
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	var current = null;

	function modal() {
		var el = document.getElementById( 'ayzeo-fix-modal' );
		if ( el ) {
			return el;
		}
		el = document.createElement( 'div' );
		el.className = 'ayzeo-modal ayzeo-modal--wide';
		el.id = 'ayzeo-fix-modal';
		el.hidden = true;
		el.innerHTML =
			'<div class="ayzeo-modal__backdrop" data-ayzeo-close></div>' +
			'<div class="ayzeo-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ayzeo-fix-modal-title">' +
				'<div class="ayzeo-modal__header">' +
					'<h2 class="ayzeo-modal__title" id="ayzeo-fix-modal-title" data-ayzeo-fix-title>' + ui.escapeHtml( __( 'Fix' ) ) + '</h2>' +
					'<button type="button" class="ayzeo-modal__close" data-ayzeo-close aria-label="' + ui.escapeHtml( __( 'Close' ) ) + '">' +
						'<svg class="ayzeo-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12"/><path d="M18 6 6 18"/></svg>' +
					'</button>' +
				'</div>' +
				'<div class="ayzeo-modal__body" data-ayzeo-fix-body></div>' +
				'<div class="ayzeo-modal__footer">' +
					'<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-close>' + ui.escapeHtml( __( 'Close' ) ) + '</button>' +
					'<button type="button" class="ayzeo-btn ayzeo-btn--danger" data-ayzeo-action="fix-revert" hidden>' + ui.escapeHtml( __( 'Revert' ) ) + '</button>' +
					'<button type="button" class="ayzeo-btn ayzeo-btn--primary" data-ayzeo-action="fix-apply" hidden>' + ui.escapeHtml( __( 'Apply fix' ) ) + '</button>' +
				'</div>' +
			'</div>';
		ui.layer().appendChild( el );
		return el;
	}

	function render( payload ) {
		var el = modal();
		var title = el.querySelector( '[data-ayzeo-fix-title]' );
		var body = el.querySelector( '[data-ayzeo-fix-body]' );
		var apply = el.querySelector( '[data-ayzeo-action="fix-apply"]' );
		var revert = el.querySelector( '[data-ayzeo-action="fix-revert"]' );
		var preview = payload.preview || {};
		var fix = payload.fix || {};
		current = {
			fix_id: fix.id,
			context: payload.context || {},
			site_wide: !! fix.site_wide
		};
		if ( title ) {
			title.textContent = preview.title || fix.label || __( 'Fix' );
		}
		if ( body ) {
			body.innerHTML = payload.html || '';
			body.scrollTop = 0;
		}
		if ( apply ) {
			apply.hidden = ! preview.can_apply;
			ui.busy( apply, false );
		}
		if ( revert ) {
			revert.hidden = ! preview.can_revert;
			ui.busy( revert, false );
		}
		if ( el.hidden ) {
			ui.modal.open( el );
		}
	}

	function request( action, extra, button ) {
		if ( ! current ) {
			return Promise.resolve();
		}
		var data = {
			fix_id: current.fix_id,
			check_id: current.context.check || '',
			post_id: current.context.post_id || 0,
			url: current.context.url || ''
		};
		Object.keys( extra || {} ).forEach( function ( key ) {
			data[ key ] = extra[ key ];
		} );
		ui.busy( button, true );
		return api.post( action, data, { timeoutMs: 60000 } ).then( function ( payload ) {
			render( payload );
			return payload;
		} ).catch( function ( error ) {
			ui.errorToast( error );
			ui.busy( button, false );
			return null;
		} );
	}

	ui.on( '[data-ayzeo-action="fix-preview"]', 'click', function ( event, button ) {
		event.preventDefault();
		var el = modal();
		var body = el.querySelector( '[data-ayzeo-fix-body]' );
		var apply = el.querySelector( '[data-ayzeo-action="fix-apply"]' );
		var revert = el.querySelector( '[data-ayzeo-action="fix-revert"]' );
		if ( body ) {
			body.innerHTML = '<div class="ayzeo-skeleton ayzeo-skeleton--title"></div><div class="ayzeo-skeleton ayzeo-skeleton--text"></div><div class="ayzeo-skeleton ayzeo-skeleton--block"></div>';
		}
		if ( apply ) {
			apply.hidden = true;
		}
		if ( revert ) {
			revert.hidden = true;
		}
		current = {
			fix_id: button.getAttribute( 'data-fix-id' ) || '',
			context: {
				check: button.getAttribute( 'data-check-id' ) || '',
				post_id: button.getAttribute( 'data-post-id' ) || 0,
				url: button.getAttribute( 'data-url' ) || ''
			}
		};
		ui.modal.open( el );
		ui.busy( button, true );
		request( 'ayzeo_fix_preview', {}, button ).then( function ( payload ) {
			ui.busy( button, false );
			if ( ! payload ) {
				ui.modal.close( el );
			}
		} );
	} );

	ui.on( '[data-ayzeo-action="fix-apply"]', 'click', function ( event, button ) {
		event.preventDefault();
		if ( ! current ) {
			return;
		}
		ui.confirm( {
			title: __( 'Apply this fix?' ),
			message: current.site_wide ? __( 'This changes a site-wide setting. You can revert it from the same dialog.' ) : __( 'The change is logged and can be reverted from the same dialog.' ),
			confirmLabel: __( 'Apply' )
		} ).then( function ( yes ) {
			if ( ! yes ) {
				return;
			}
			request( 'ayzeo_fix_apply', {}, button ).then( function ( payload ) {
				if ( ! payload ) {
					return;
				}
				ui.toast( payload.message || __( 'Fix applied.' ), 'success' );
				document.dispatchEvent( new window.CustomEvent( 'ayzeo:fix-applied', { detail: payload.context || {} } ) );
			} );
		} );
	} );

	ui.on( '[data-ayzeo-action="fix-revert"]', 'click', function ( event, button ) {
		event.preventDefault();
		if ( ! current ) {
			return;
		}
		ui.confirm( {
			title: __( 'Revert this fix?' ),
			message: __( 'The values recorded before the fix are restored.' ),
			confirmLabel: __( 'Revert' ),
			danger: true
		} ).then( function ( yes ) {
			if ( ! yes ) {
				return;
			}
			request( 'ayzeo_fix_revert', {}, button ).then( function ( payload ) {
				if ( ! payload ) {
					return;
				}
				ui.toast( payload.message || __( 'Fix reverted.' ), 'success' );
				document.dispatchEvent( new window.CustomEvent( 'ayzeo:fix-applied', { detail: payload.context || {} } ) );
			} );
		} );
	} );
} )( window, document );
