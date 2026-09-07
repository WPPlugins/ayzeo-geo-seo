/**
 * Ayzeo admin-ajax client.
 *
 * window.ayzeoApi.post( action, data, opts ) -> Promise resolving with the
 * wp_send_json_success() payload, rejecting with an ApiError { code, message,
 * status, data }. The nonce comes from window.ayzeoConfig (printed before this
 * file). Network failures are retried once only when opts.retry is true
 * (idempotent reads such as polling); writes are never re-sent blindly.
 */
( function ( window ) {
	'use strict';

	var config = window.ayzeoConfig || {};
	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __( text ) {
		return i18n ? i18n.__( text, 'ayzeo-geo-seo' ) : text;
	}

	function ApiError( code, message, status, data ) {
		this.name = 'ApiError';
		this.code = code || 'error';
		this.message = message || messageFor( this.code );
		this.status = status || 0;
		this.data = data || {};
	}
	ApiError.prototype = Object.create( Error.prototype );
	ApiError.prototype.constructor = ApiError;

	function messageFor( code, fallback ) {
		var map = config.errors || {};
		if ( code && map[ code ] ) {
			return map[ code ];
		}
		return fallback || __( 'The request failed. Try again.' );
	}

	function encode( data ) {
		var params = new URLSearchParams();
		Object.keys( data || {} ).forEach( function ( key ) {
			var value = data[ key ];
			if ( value === undefined || value === null ) {
				return;
			}
			if ( Array.isArray( value ) ) {
				value.forEach( function ( item ) {
					params.append( key + '[]', String( item ) );
				} );
			} else if ( typeof value === 'object' ) {
				params.append( key, JSON.stringify( value ) );
			} else if ( typeof value === 'boolean' ) {
				params.append( key, value ? '1' : '0' );
			} else {
				params.append( key, String( value ) );
			}
		} );
		return params;
	}

	function wait( ms ) {
		return new Promise( function ( resolve ) {
			window.setTimeout( resolve, ms );
		} );
	}

	function request( action, data, opts ) {
		var params = encode( data );
		params.set( 'action', action );
		params.set( 'nonce', config.nonce || '' );

		var init = {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
			body: params
		};

		var controller = null;
		var timer = null;
		if ( opts.timeoutMs && window.AbortController ) {
			controller = new window.AbortController();
			init.signal = controller.signal;
			timer = window.setTimeout( function () {
				controller.abort();
			}, opts.timeoutMs );
		}

		function fail( error ) {
			if ( timer ) {
				window.clearTimeout( timer );
			}
			if ( error instanceof ApiError ) {
				throw error;
			}
			if ( error && error.name === 'AbortError' ) {
				throw new ApiError( 'timeout', __( 'The request took too long. It may still finish in the background.' ), 0 );
			}
			throw new ApiError( 'network', messageFor( 'network' ), 0 );
		}

		return window.fetch( config.ajaxUrl || window.ajaxurl, init ).then( function ( response ) {
			if ( timer ) {
				window.clearTimeout( timer );
			}
			return response.text().then( function ( text ) {
				var json = null;
				try {
					json = text ? JSON.parse( text ) : null;
				} catch ( e ) {
					json = null;
				}
				if ( ! json || typeof json.success === 'undefined' ) {
					if ( response.status === 403 || response.status === 401 || text === '-1' || text === '0' ) {
						throw new ApiError( 'forbidden', __( 'Your session expired. Reload the page and try again.' ), response.status );
					}
					throw new ApiError( 'invalid_response', messageFor( 'invalid_response' ), response.status );
				}
				if ( json.success ) {
					return json.data || {};
				}
				var payload = json.data || {};
				throw new ApiError( payload.code || 'error', payload.message || messageFor( payload.code ), response.status, payload );
			} );
		} ).catch( fail );
	}

	/**
	 * Posts to admin-ajax.php.
	 *
	 * @param {string} action  AJAX action, e.g. "ayzeo_run_analysis".
	 * @param {Object} data    Form fields.
	 * @param {Object} opts    { retry: false, timeoutMs: 0 }. Set retry only for idempotent calls.
	 * @return {Promise<Object>} Success payload.
	 */
	function post( action, data, opts ) {
		opts = opts || {};
		return request( action, data || {}, opts ).catch( function ( error ) {
			if ( error instanceof ApiError && error.code === 'network' && opts.retry === true ) {
				return wait( 800 ).then( function () {
					return request( action, data || {}, opts );
				} );
			}
			throw error;
		} );
	}

	/**
	 * Polls an action until opts.until( payload ) returns true.
	 * Interval starts at config.poll.jobIntervalMs and backs off to jobMaxIntervalMs.
	 *
	 * @param {string}   action AJAX action.
	 * @param {Object}   data   Form fields.
	 * @param {Object}   opts   { until: fn, maxMs: 600000, onTick: fn }.
	 * @return {Promise<Object>} Final payload.
	 */
	function poll( action, data, opts ) {
		opts = opts || {};
		var pollConfig = config.poll || {};
		var interval = pollConfig.jobIntervalMs || 10000;
		var max = pollConfig.jobMaxIntervalMs || 30000;
		var deadline = Date.now() + ( opts.maxMs || 600000 );
		var until = typeof opts.until === 'function' ? opts.until : function () { return true; };

		function tick() {
			return post( action, data, { retry: true } ).then( function ( payload ) {
				if ( typeof opts.onTick === 'function' ) {
					opts.onTick( payload );
				}
				if ( until( payload ) ) {
					return payload;
				}
				if ( Date.now() > deadline ) {
					throw new ApiError( 'timeout', __( 'This is taking longer than expected. Check back in a few minutes.' ), 0 );
				}
				var current = interval;
				interval = Math.min( max, Math.round( interval * 1.5 ) );
				return wait( current ).then( tick );
			} );
		}
		return tick();
	}

	window.ayzeoApi = {
		post: post,
		poll: poll,
		messageFor: messageFor,
		ApiError: ApiError,
		config: config
	};
} )( window );
