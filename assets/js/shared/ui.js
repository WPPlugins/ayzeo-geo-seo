/**
 * Ayzeo admin UI helpers: toast, modal, drawer, confirm, skeleton, copy,
 * markdown rendering with sanitising, tabs and event delegation.
 * Exposes window.ayzeoUI. Never uses window.alert or window.confirm.
 */
( function ( window, document ) {
	'use strict';

	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	var layerEl = null;
	var toastStack = null;

	function layer() {
		if ( ! layerEl ) {
			layerEl = document.createElement( 'div' );
			layerEl.className = 'ayzeo-wrap ayzeo-layer';
			document.body.appendChild( layerEl );
		}
		return layerEl;
	}

	function escapeHtml( value ) {
		return String( value === undefined || value === null ? '' : value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	var closeIcon = '<svg class="ayzeo-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12"/><path d="M18 6 6 18"/></svg>';

	/* ---------- Toast ---------- */

	function toast( message, type, opts ) {
		opts = opts || {};
		type = type || 'info';
		if ( ! toastStack ) {
			toastStack = document.createElement( 'div' );
			toastStack.className = 'ayzeo-toast-stack';
			toastStack.setAttribute( 'aria-live', 'polite' );
			layer().appendChild( toastStack );
		}
		var el = document.createElement( 'div' );
		el.className = 'ayzeo-toast ayzeo-toast--' + type;
		el.setAttribute( 'role', type === 'error' ? 'alert' : 'status' );
		var body = document.createElement( 'div' );
		body.className = 'ayzeo-toast__body';
		if ( opts.html ) {
			body.innerHTML = sanitizeHtml( opts.html );
		} else {
			body.textContent = message;
		}
		var close = document.createElement( 'button' );
		close.type = 'button';
		close.className = 'ayzeo-toast__close';
		close.setAttribute( 'aria-label', __( 'Dismiss' ) );
		close.innerHTML = closeIcon;
		el.appendChild( body );
		el.appendChild( close );
		toastStack.appendChild( el );

		var timer = null;
		function remove() {
			if ( timer ) {
				window.clearTimeout( timer );
			}
			el.classList.remove( 'is-visible' );
			window.setTimeout( function () {
				if ( el.parentNode ) {
					el.parentNode.removeChild( el );
				}
			}, 200 );
		}
		close.addEventListener( 'click', remove );
		window.requestAnimationFrame( function () {
			el.classList.add( 'is-visible' );
		} );
		var duration = opts.duration || ( type === 'error' ? 9000 : 5000 );
		if ( duration > 0 ) {
			timer = window.setTimeout( remove, duration );
		}
		return { close: remove, element: el };
	}

	/* ---------- Sanitising and markdown ---------- */

	var blockedTags = { SCRIPT: 1, STYLE: 1, IFRAME: 1, OBJECT: 1, EMBED: 1, FORM: 1, INPUT: 1, TEXTAREA: 1, SELECT: 1, BUTTON: 1, LINK: 1, META: 1, BASE: 1, TEMPLATE: 1, SVG: 1, MATH: 1 };

	function cleanNode( node ) {
		var children = Array.prototype.slice.call( node.childNodes );
		children.forEach( function ( child ) {
			if ( child.nodeType === 1 ) {
				if ( blockedTags[ child.tagName ] ) {
					node.removeChild( child );
					return;
				}
				Array.prototype.slice.call( child.attributes ).forEach( function ( attr ) {
					var name = attr.name.toLowerCase();
					var value = String( attr.value || '' ).replace( /\s+/g, '' ).toLowerCase();
					value = value.replace( /[\u0000-\u0020]+/g, '' );
					if ( name.indexOf( 'on' ) === 0 || name === 'style' || name === 'srcdoc' ) {
						child.removeAttribute( attr.name );
					} else if ( ( name === 'href' || name === 'src' || name === 'xlink:href' ) && ( value.indexOf( 'javascript:' ) === 0 || value.indexOf( 'data:' ) === 0 || value.indexOf( 'vbscript:' ) === 0 ) ) {
						child.removeAttribute( attr.name );
					}
				} );
				if ( child.tagName === 'A' && child.getAttribute( 'href' ) ) {
					child.setAttribute( 'target', '_blank' );
					child.setAttribute( 'rel', 'noopener noreferrer' );
				}
				cleanNode( child );
			} else if ( child.nodeType !== 3 ) {
				node.removeChild( child );
			}
		} );
	}

	function sanitizeHtml( html ) {
		var template = document.createElement( 'template' );
		template.innerHTML = String( html || '' );
		cleanNode( template.content );
		var wrapper = document.createElement( 'div' );
		wrapper.appendChild( template.content.cloneNode( true ) );
		return wrapper.innerHTML;
	}

	function markdown( text ) {
		text = String( text || '' );
		if ( ! text ) {
			return '';
		}
		if ( window.marked && typeof window.marked.parse === 'function' ) {
			try {
				return sanitizeHtml( window.marked.parse( text ) );
			} catch ( e ) {
				return '<pre>' + escapeHtml( text ) + '</pre>';
			}
		}
		return '<pre>' + escapeHtml( text ) + '</pre>';
	}

	/* ---------- Modal and drawer ---------- */

	var openOverlays = [];
	var confirmCounter = 0;

	function resolveEl( target ) {
		if ( typeof target === 'string' ) {
			return document.querySelector( target );
		}
		return target || null;
	}

	function openOverlay( el, kind, opts ) {
		el = resolveEl( el );
		if ( ! el ) {
			return null;
		}
		opts = opts || {};
		if ( el.__ayzeoCloseTimer ) {
			window.clearTimeout( el.__ayzeoCloseTimer );
			el.__ayzeoCloseTimer = null;
		}
		el.hidden = false;
		el.__ayzeoOpener = opts.returnFocus || document.activeElement;
		el.__ayzeoOnClose = opts.onClose || null;
		void el.offsetWidth; // style recalc so the open transition plays
		el.classList.add( 'is-open' );
		if ( openOverlays.indexOf( el ) === -1 ) {
			openOverlays.push( el );
		}
		var dialog = el.querySelector( '.ayzeo-modal__dialog, .ayzeo-drawer__panel' );
		if ( dialog && ! dialog.hasAttribute( 'tabindex' ) ) {
			dialog.setAttribute( 'tabindex', '-1' );
		}
		var focusable = el.querySelector( '[autofocus]' ) || el.querySelector( 'input:not([type=hidden]), select, textarea, button:not([data-ayzeo-close]), a[href]' ) || dialog;
		window.setTimeout( function () {
			if ( focusable && el.classList.contains( 'is-open' ) ) {
				focusable.focus();
			}
		}, 40 );
		return el;
	}

	function closeOverlay( el ) {
		el = resolveEl( el );
		if ( ! el || el.hidden ) {
			return;
		}
		el.classList.remove( 'is-open' );
		var index = openOverlays.indexOf( el );
		if ( index !== -1 ) {
			openOverlays.splice( index, 1 );
		}
		var opener = el.__ayzeoOpener;
		el.__ayzeoOpener = null;
		el.__ayzeoCloseTimer = window.setTimeout( function () {
			el.__ayzeoCloseTimer = null;
			el.hidden = true;
			if ( typeof el.__ayzeoOnClose === 'function' ) {
				var handler = el.__ayzeoOnClose;
				el.__ayzeoOnClose = null;
				handler();
			}
			if ( ! openOverlays.length && opener && typeof opener.focus === 'function' && document.contains( opener ) ) {
				opener.focus();
			}
		}, 180 );
	}

	document.addEventListener( 'click', function ( event ) {
		var closer = event.target.closest( '[data-ayzeo-close]' );
		if ( closer ) {
			var overlay = closer.closest( '.ayzeo-modal, .ayzeo-drawer' );
			if ( overlay ) {
				event.preventDefault();
				closeOverlay( overlay );
			}
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( ! openOverlays.length || event.defaultPrevented ) {
			return;
		}
		var top = openOverlays[ openOverlays.length - 1 ];
		if ( event.key === 'Escape' ) {
			closeOverlay( top );
			return;
		}
		if ( event.key === 'Tab' ) {
			var items = Array.prototype.filter.call(
				top.querySelectorAll( 'a[href], button:not([disabled]), input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])' ),
				function ( item ) {
					return item.offsetParent !== null;
				}
			);
			if ( ! items.length ) {
				event.preventDefault();
				return;
			}
			var first = items[ 0 ];
			var last = items[ items.length - 1 ];
			if ( event.shiftKey && ( document.activeElement === first || ! top.contains( document.activeElement ) ) ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && ( document.activeElement === last || ! top.contains( document.activeElement ) ) ) {
				event.preventDefault();
				first.focus();
			}
		}
	} );

	var modal = {
		open: function ( el, opts ) {
			return openOverlay( el, 'modal', opts );
		},
		close: closeOverlay
	};

	var drawer = {
		open: function ( el, opts ) {
			return openOverlay( el, 'drawer', opts );
		},
		close: closeOverlay
	};

	/* ---------- Confirm ---------- */

	function confirm( opts ) {
		opts = opts || {};
		return new Promise( function ( resolve ) {
			var el = document.createElement( 'div' );
			var titleId = 'ayzeo-confirm-title-' + ( ++confirmCounter );
			el.className = 'ayzeo-modal';
			el.hidden = true;
			el.innerHTML =
				'<div class="ayzeo-modal__backdrop" data-ayzeo-close></div>' +
				'<div class="ayzeo-modal__dialog" role="alertdialog" aria-modal="true" aria-labelledby="' + titleId + '">' +
					'<div class="ayzeo-modal__header"><h2 class="ayzeo-modal__title" id="' + titleId + '">' + escapeHtml( opts.title || __( 'Are you sure?' ) ) + '</h2>' +
					'<button type="button" class="ayzeo-modal__close" data-ayzeo-close aria-label="' + escapeHtml( __( 'Close' ) ) + '">' + closeIcon + '</button></div>' +
					'<div class="ayzeo-modal__body"><p class="ayzeo-modal__text">' + escapeHtml( opts.message || '' ) + '</p></div>' +
					'<div class="ayzeo-modal__footer">' +
						'<button type="button" class="ayzeo-btn ayzeo-btn--ghost" data-ayzeo-confirm="no">' + escapeHtml( opts.cancelLabel || __( 'Cancel' ) ) + '</button>' +
						'<button type="button" class="ayzeo-btn ' + ( opts.danger ? 'ayzeo-btn--danger' : 'ayzeo-btn--primary' ) + '" data-ayzeo-confirm="yes" autofocus>' + escapeHtml( opts.confirmLabel || __( 'Confirm' ) ) + '</button>' +
					'</div>' +
				'</div>';
			layer().appendChild( el );
			var settled = false;
			function finish( value ) {
				if ( settled ) {
					return;
				}
				settled = true;
				closeOverlay( el );
				window.setTimeout( function () {
					if ( el.parentNode ) {
						el.parentNode.removeChild( el );
					}
				}, 250 );
				resolve( value );
			}
			el.addEventListener( 'click', function ( event ) {
				var button = event.target.closest( '[data-ayzeo-confirm]' );
				if ( button ) {
					finish( button.getAttribute( 'data-ayzeo-confirm' ) === 'yes' );
				}
			} );
			openOverlay( el, 'modal', { returnFocus: opts.returnFocus, onClose: function () { finish( false ); } } );
		} );
	}

	/* ---------- Busy, loading, copy ---------- */

	function busy( button, on ) {
		if ( ! button ) {
			return;
		}
		if ( on ) {
			button.classList.add( 'is-busy' );
			button.setAttribute( 'aria-busy', 'true' );
			button.disabled = true;
		} else {
			button.classList.remove( 'is-busy' );
			button.removeAttribute( 'aria-busy' );
			button.disabled = false;
		}
	}

	function setLoading( el, on ) {
		el = resolveEl( el );
		if ( ! el ) {
			return;
		}
		el.classList.toggle( 'is-loading', !! on );
		if ( on ) {
			el.setAttribute( 'aria-busy', 'true' );
		} else {
			el.removeAttribute( 'aria-busy' );
		}
	}

	function skeleton( el, on, lines ) {
		el = resolveEl( el );
		if ( ! el ) {
			return;
		}
		if ( on ) {
			if ( ! el.__ayzeoOriginal ) {
				el.__ayzeoOriginal = el.innerHTML;
			}
			var html = '';
			for ( var i = 0; i < ( lines || 3 ); i++ ) {
				html += '<div class="ayzeo-skeleton ayzeo-skeleton--text"></div>';
			}
			el.innerHTML = html;
			el.setAttribute( 'aria-busy', 'true' );
		} else {
			if ( typeof el.__ayzeoOriginal === 'string' ) {
				el.innerHTML = el.__ayzeoOriginal;
				el.__ayzeoOriginal = null;
			}
			el.removeAttribute( 'aria-busy' );
		}
	}

	function copy( text, successMessage ) {
		text = String( text || '' );
		function fallback() {
			var area = document.createElement( 'textarea' );
			area.value = text;
			area.setAttribute( 'readonly', '' );
			area.className = 'ayzeo-clipboard-buffer';
			layer().appendChild( area );
			area.select();
			var ok = false;
			try {
				ok = document.execCommand( 'copy' );
			} catch ( e ) {
				ok = false;
			}
			layer().removeChild( area );
			return ok ? Promise.resolve() : Promise.reject( new Error( 'copy failed' ) );
		}
		var attempt = ( window.navigator.clipboard && window.isSecureContext ) ? window.navigator.clipboard.writeText( text ).catch( fallback ) : fallback();
		return attempt.then( function () {
			toast( successMessage || __( 'Copied to clipboard.' ), 'success', { duration: 2500 } );
		}, function () {
			toast( __( 'Copy failed. Select the text and copy it manually.' ), 'error' );
		} );
	}

	/* ---------- Tabs and delegation ---------- */

	function tabs( container ) {
		container = resolveEl( container );
		if ( ! container ) {
			return;
		}
		container.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-ayzeo-tab]' );
			if ( ! button || ! container.contains( button ) ) {
				return;
			}
			event.preventDefault();
			activateTab( container, button.getAttribute( 'data-ayzeo-tab' ) );
		} );
	}

	function activateTab( container, id ) {
		container = resolveEl( container );
		if ( ! container ) {
			return;
		}
		container.querySelectorAll( '[data-ayzeo-tab]' ).forEach( function ( button ) {
			var active = button.getAttribute( 'data-ayzeo-tab' ) === id;
			button.classList.toggle( 'is-active', active );
			button.setAttribute( 'aria-selected', active ? 'true' : 'false' );
		} );
		container.querySelectorAll( '[data-ayzeo-tab-panel]' ).forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-ayzeo-tab-panel' ) !== id;
		} );
	}

	function on( selector, eventName, handler ) {
		document.addEventListener( eventName, function ( event ) {
			var target = event.target.closest( selector );
			if ( target ) {
				handler( event, target );
			}
		} );
	}

	function formData( form ) {
		var data = {};
		new window.FormData( form ).forEach( function ( value, key ) {
			data[ key ] = value;
		} );
		return data;
	}

	/**
	 * Error toast for an ApiError; adds a "See plans" link for plan_required.
	 *
	 * @param {Object} error ApiError or Error.
	 */
	function errorToast( error ) {
		var message = error && error.message ? error.message : __( 'Something went wrong.' );
		var upgrade = error && error.data && error.data.upgradeUrl ? String( error.data.upgradeUrl ) : '';
		var links = ( window.ayzeoConfig || {} ).deepLinks || {};
		if ( ! upgrade && error && error.code === 'plan_required' && links.billing ) {
			// The platform's 402 carries no link.
			upgrade = String( links.billing );
		}
		if ( upgrade && /^https?:\/\//i.test( upgrade ) ) {
			return toast( message, 'error', { html: escapeHtml( message ) + ' <a href="' + escapeHtml( upgrade ) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml( __( 'See plans' ) ) + '</a>' } );
		}
		return toast( message, 'error' );
	}

	function notice( el, message, type ) {
		el = resolveEl( el );
		if ( ! el ) {
			return;
		}
		el.className = 'ayzeo-notice ayzeo-notice--' + ( type || 'info' );
		el.textContent = message;
		el.hidden = ! message;
	}

	/* ---------- Stale project info ---------- */

	/**
	 * Reads the project info again when the stored copy is old, so that an
	 * upgrade unlocks every screen. Reloads only when the plan changed, and not
	 * once someone started to work on the page or on a WordPress screen.
	 */
	function refreshStaleProject() {
		var config = window.ayzeoConfig || {};
		if ( ! config.connected || ! config.projectStale || ! window.ayzeoApi ) {
			return;
		}
		var touched = false;
		[ 'input', 'click' ].forEach( function ( name ) {
			document.addEventListener( name, function () {
				touched = true;
			}, true );
		} );
		window.ayzeoApi.post( 'ayzeo_refresh_project' ).then( function ( data ) {
			var plan = data.project && data.project.plan ? data.project.plan : '';
			if ( config.screen && ! touched && plan && config.project && plan !== config.project.plan ) {
				window.location.reload();
			}
		} ).catch( function () {} );
	}
	refreshStaleProject();

	window.ayzeoUI = {
		toast: toast,
		errorToast: errorToast,
		modal: modal,
		drawer: drawer,
		confirm: confirm,
		busy: busy,
		setLoading: setLoading,
		skeleton: skeleton,
		copy: copy,
		markdown: markdown,
		sanitizeHtml: sanitizeHtml,
		escapeHtml: escapeHtml,
		tabs: tabs,
		activateTab: activateTab,
		on: on,
		formData: formData,
		notice: notice,
		layer: layer
	};
} )( window, document );
