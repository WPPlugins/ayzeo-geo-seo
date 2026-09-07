/**
 * AI Content screen: AI visibility query, content generation, content
 * details modal and post creation.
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

	function parseData( el, attr ) {
		try {
			return JSON.parse( el.getAttribute( attr ) || '{}' );
		} catch ( e ) {
			return {};
		}
	}

	function hostOf( url ) {
		try {
			return new window.URL( url ).hostname.replace( /^www\./, '' ).toLowerCase();
		} catch ( e ) {
			return '';
		}
	}

	var projectHost = ( config.project && config.project.domain ? config.project.domain : '' ).replace( /^https?:\/\//, '' ).replace( /^www\./, '' ).toLowerCase();

	function isOwnHost( host ) {
		return !! projectHost && ( host === projectHost || host.slice( -projectHost.length - 1 ) === '.' + projectHost );
	}

	var externalIcon = '<svg class="ayzeo-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/></svg>';

	/* ---------- AI query ---------- */

	function renderQueryResult( result ) {
		var html = '<div class="ayzeo-result__meta">';
		if ( result.searchTermUsed ) {
			html += '<span>' + ui.escapeHtml( __( 'Search term:' ) ) + ' <strong>' + ui.escapeHtml( result.searchTermUsed ) + '</strong></span>';
		}
		if ( result.iframeUrl ) {
			html += '<a class="ayzeo-link ayzeo-link--external" href="' + ui.escapeHtml( result.iframeUrl ) + '" target="_blank" rel="noopener noreferrer">' + ui.escapeHtml( __( 'Open on Ayzeo' ) ) + ' ' + externalIcon + '</a>';
		}
		html += '</div>';
		html += '<div class="ayzeo-prose">' + ( result.markdown ? ui.markdown( result.markdown ) : '<p class="ayzeo-text-muted">' + ui.escapeHtml( __( 'No answer text was returned.' ) ) + '</p>' ) + '</div>';

		var links = Array.isArray( result.links ) ? result.links : [];
		if ( links.length ) {
			var own = 0;
			var items = links.map( function ( link ) {
				var host = hostOf( link.url );
				var mine = isOwnHost( host );
				if ( mine ) {
					own++;
				}
				return '<li>' + ( mine ? '<span class="ayzeo-badge ayzeo-badge--good">' + ui.escapeHtml( __( 'Your site' ) ) + '</span>' : '<span class="ayzeo-badge">' + ui.escapeHtml( host ) + '</span>' ) +
					'<a href="' + ui.escapeHtml( link.url ) + '" target="_blank" rel="noopener noreferrer">' + ui.escapeHtml( link.title || link.url ) + '</a></li>';
			} ).join( '' );
			/* translators: %s: number of sources */
			html += '<h4 class="ayzeo-card__subtitle">' + ui.escapeHtml( sprintf( __( 'Sources the AI considered (%s)' ), String( links.length ) ) ) + '</h4>';
			html += '<p class="ayzeo-text-muted ayzeo-text-small">' + ui.escapeHtml( own ? __( 'Your site is among the sources.' ) : __( 'Your site was not among the sources for this question.' ) ) + '</p>';
			html += '<ul class="ayzeo-sources">' + items + '</ul>';
		}
		return html;
	}

	var queryForm = document.getElementById( 'ayzeo-ai-query-form' );
	var queryResult = document.getElementById( 'ayzeo-ai-query-result' );

	if ( queryForm ) {
		queryForm.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var input = document.getElementById( 'ayzeo-ai-query' );
			var button = queryForm.querySelector( 'button[type="submit"]' );
			var progress = queryForm.querySelector( '[data-ayzeo-progress]' );
			var query = input ? input.value.trim() : '';
			if ( ! query ) {
				input.focus();
				return;
			}
			ui.busy( button, true );
			progress.hidden = false;
			queryResult.hidden = true;
			api.post( 'ayzeo_run_ai_query', { query: query } ).then( function ( data ) {
				queryResult.innerHTML = renderQueryResult( data.data || {} );
				queryResult.hidden = false;
				ui.toast( data.message || __( 'AI query completed.' ), 'success' );
			} ).catch( function ( error ) {
				ui.errorToast( error );
			} ).then( function () {
				ui.busy( button, false );
				progress.hidden = true;
			} );
		} );
	}

	ui.on( '[data-ayzeo-action="view-query"]', 'click', function ( event, button ) {
		event.preventDefault();
		var result = parseData( button, 'data-result' );
		var body = document.getElementById( 'ayzeo-query-modal-body' );
		var title = document.getElementById( 'ayzeo-query-modal-title' );
		if ( title ) {
			title.textContent = result.query || __( 'AI answer' );
		}
		if ( body ) {
			body.innerHTML = renderQueryResult( result );
		}
		ui.modal.open( '#ayzeo-query-modal' );
	} );

	/* ---------- Content generation ---------- */

	var current = null;
	var reloadOnClose = false;

	var contentForm = document.getElementById( 'ayzeo-content-form' );
	if ( contentForm ) {
		contentForm.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var input = document.getElementById( 'ayzeo-content-query' );
			var button = contentForm.querySelector( 'button[type="submit"]' );
			var progress = contentForm.querySelector( '[data-ayzeo-progress]' );
			var query = input ? input.value.trim() : '';
			if ( ! query ) {
				input.focus();
				return;
			}
			ui.busy( button, true );
			progress.hidden = false;
			api.post( 'ayzeo_generate_content', { query: query } ).then( function ( data ) {
				ui.toast( data.message || __( 'Content generated.' ), 'success' );
				if ( data.warning ) {
					ui.toast( data.warning, 'warning' );
				}
				reloadOnClose = true;
				openContentModal( data.data || {} );
			} ).catch( function ( error ) {
				ui.errorToast( error );
			} ).then( function () {
				ui.busy( button, false );
				progress.hidden = true;
			} );
		} );
	}

	function openContentModal( item ) {
		current = item;
		var title = document.getElementById( 'ayzeo-content-modal-title' );
		var advice = document.getElementById( 'ayzeo-content-advice' );
		var preview = document.getElementById( 'ayzeo-content-preview' );
		var seo = document.getElementById( 'ayzeo-content-seo' );
		var open = document.getElementById( 'ayzeo-content-modal-open' );
		if ( title ) {
			title.textContent = item.query || __( 'Content details' );
		}
		if ( advice ) {
			advice.innerHTML = item.adviceMarkdown ? ui.markdown( item.adviceMarkdown ) : '<p class="ayzeo-text-muted">' + ui.escapeHtml( __( 'No advice available.' ) ) + '</p>';
		}
		if ( preview ) {
			preview.innerHTML = ui.markdown( item.contentMarkdown || '' );
		}
		if ( seo ) {
			seo.textContent = item.seoHtml || __( 'No SEO tags available.' );
		}
		if ( open ) {
			open.hidden = ! item.iframeUrl;
			open.href = item.iframeUrl || '#';
		}
		ui.activateTab( '#ayzeo-content-modal', 'advice' );
		ui.modal.open( '#ayzeo-content-modal', {
			onClose: function () {
				if ( reloadOnClose ) {
					reloadOnClose = false;
					window.location.reload();
				}
			}
		} );
	}

	ui.tabs( '#ayzeo-content-modal' );

	ui.on( '[data-ayzeo-action="view-content"]', 'click', function ( event, button ) {
		event.preventDefault();
		openContentModal( parseData( button, 'data-content' ) );
	} );

	ui.on( '[data-ayzeo-action="copy-content"]', 'click', function ( event, button ) {
		event.preventDefault();
		var item = parseData( button, 'data-content' );
		ui.copy( item.contentMarkdown || '', __( 'Markdown copied.' ) );
	} );

	ui.on( '[data-ayzeo-action="copy-field"]', 'click', function ( event, button ) {
		event.preventDefault();
		if ( ! current ) {
			return;
		}
		var field = button.getAttribute( 'data-field' );
		ui.copy( current[ field ] || '' );
	} );

	/* ---------- Create post ---------- */

	var postForm = document.getElementById( 'ayzeo-post-form' );
	var postPreview = document.getElementById( 'ayzeo-post-preview' );
	var postSummary = document.getElementById( 'ayzeo-post-summary' );
	var postItem = null;

	function updateSummary() {
		if ( ! postSummary || ! postForm ) {
			return;
		}
		var type = postForm.querySelector( '#ayzeo-post-type' ).value;
		var status = postForm.querySelector( '#ayzeo-post-status' ).value;
		var seo = postForm.querySelector( '#ayzeo-post-seo' ).checked;
		var text;
		if ( type === 'page' ) {
			text = status === 'publish' ? __( 'A new page is published right away.' ) : __( 'A new page is saved as a draft you can edit.' );
		} else {
			text = status === 'publish' ? __( 'A new post is published right away.' ) : __( 'A new post is saved as a draft you can edit.' );
		}
		if ( seo ) {
			text += ' ' + __( 'The SEO meta tags are stored with it.' );
		}
		postSummary.textContent = text;
	}

	function openPostModal( item ) {
		if ( ! postForm ) {
			return;
		}
		postItem = item;
		postForm.querySelector( '#ayzeo-post-title' ).value = item.query || '';
		postForm.querySelector( '#ayzeo-post-content-id' ).value = item.id || '';
		if ( postPreview ) {
			postPreview.innerHTML = ui.markdown( item.contentMarkdown || '' );
		}
		updateSummary();
		ui.modal.open( '#ayzeo-post-modal' );
	}

	ui.on( '[data-ayzeo-action="create-post"]', 'click', function ( event, button ) {
		event.preventDefault();
		openPostModal( parseData( button, 'data-content' ) );
	} );

	ui.on( '[data-ayzeo-action="create-post-from-modal"]', 'click', function ( event ) {
		event.preventDefault();
		if ( current ) {
			reloadOnClose = false;
			ui.modal.close( '#ayzeo-content-modal' );
			openPostModal( current );
		}
	} );

	if ( postForm ) {
		postForm.addEventListener( 'change', updateSummary );
		postForm.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			if ( ! postItem ) {
				return;
			}
			var button = postForm.querySelector( 'button[type="submit"]' );
			var data = ui.formData( postForm );
			data.content = postItem.contentMarkdown || '';
			data.content_html = ui.markdown( postItem.contentMarkdown || '' );
			data.seo_html = postItem.seoHtml || '';
			data.include_seo = postForm.querySelector( '#ayzeo-post-seo' ).checked ? '1' : '0';
			ui.busy( button, true );
			api.post( 'ayzeo_create_post', data ).then( function ( result ) {
				ui.toast( result.message || __( 'Created.' ), 'success' );
				if ( result.edit_url ) {
					window.location.href = result.edit_url;
				} else {
					ui.busy( button, false );
					ui.modal.close( '#ayzeo-post-modal' );
				}
			} ).catch( function ( error ) {
				ui.errorToast( error );
				ui.busy( button, false );
			} );
		} );
	}
} )( window, document );
