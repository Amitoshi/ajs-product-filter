/**
 * AJS Product Filter: loads filtered products through the REST endpoint
 * and swaps them into the page without a reload.
 *
 * The form is a normal GET form, so everything still works without JavaScript.
 * If a request fails, the form falls back to a normal submit.
 */
( function () {
	'use strict';

	var config = window.ajsPfConfig || {};
	var PREFIX = 'ajs_';

	/**
	 * Form values as URLSearchParams with our "ajs_" keys only.
	 * Checkbox groups (name="ajs_cat[]") become one comma-separated value.
	 */
	function formState( form ) {
		var params = new URLSearchParams();
		var groups = {};

		new FormData( form ).forEach( function ( value, name ) {
			if ( 0 !== name.indexOf( PREFIX ) || '' === String( value ).trim() ) {
				return;
			}
			if ( '[]' === name.slice( -2 ) ) {
				var key = name.slice( 0, -2 );
				( groups[ key ] = groups[ key ] || [] ).push( value );
			} else {
				params.set( name, String( value ).trim() );
			}
		} );

		Object.keys( groups ).forEach( function ( key ) {
			params.set( key, groups[ key ].join( ',' ) );
		} );

		return params;
	}

	/** Page number from a pagination link (?ajs_page=2, /page/2/, ?paged=2 or ?product-page=2). */
	function pageFromUrl( href ) {
		var url = new URL( href, window.location.href );
		var page = url.searchParams.get( PREFIX + 'page' ) || url.searchParams.get( 'paged' ) || url.searchParams.get( 'product-page' );
		if ( ! page ) {
			var match = url.pathname.match( /\/page\/(\d+)\/?$/ );
			page = match ? match[ 1 ] : '1';
		}
		return Math.max( 1, parseInt( page, 10 ) || 1 );
	}

	/** Set the form fields from URL params (used for the back/forward buttons). */
	function applyParamsToForm( form, params ) {
		form.querySelectorAll( 'input, select' ).forEach( function ( field ) {
			if ( ! field.name || 0 !== field.name.indexOf( PREFIX ) ) {
				return;
			}
			var isGroup = '[]' === field.name.slice( -2 );
			var value = params.get( isGroup ? field.name.slice( 0, -2 ) : field.name ) || '';

			if ( 'checkbox' === field.type ) {
				field.checked = isGroup ? value.split( ',' ).indexOf( field.value ) !== -1 : '' !== value && '0' !== value;
			} else {
				field.value = value;
			}
		} );
	}

	/** Page URL for a filter state: the page's own URL plus our clean "ajs_" vars. */
	function buildPageUrl( baseUrl, query ) {
		var url = new URL( baseUrl || window.location.href, window.location.href );
		Array.from( url.searchParams.keys() ).forEach( function ( key ) {
			if ( 0 === key.indexOf( PREFIX ) ) {
				url.searchParams.delete( key );
			}
		} );
		Object.keys( query || {} ).forEach( function ( key ) {
			url.searchParams.set( key, query[ key ] );
		} );
		return url.toString();
	}

	function debounce( fn, wait ) {
		var timer;
		return function () {
			var args = arguments;
			clearTimeout( timer );
			timer = setTimeout( function () {
				fn.apply( null, args );
			}, wait );
		};
	}

	function init( root ) {
		var target = root.getAttribute( 'data-target' );
		var form = root.querySelector( '.ajs-pf-form' );
		var results = 'main' === target ? document.querySelector( '.ajs-pf-main-results' ) : root.querySelector( '.ajs-pf-results' );

		// "none" = plain form that opens the shop page; nothing to do.
		if ( ! form || ! results || ! config.restUrl || ! window.fetch ) {
			return;
		}

		root.classList.add( 'ajs-pf--js' );

		var autoApply = '1' === root.getAttribute( 'data-auto' );
		var controller = null;

		/**
		 * Fetch and show results.
		 *
		 * @param {number}  page        Page number.
		 * @param {boolean} fromHistory True when called for back/forward (do not add a history entry).
		 */
		function load( page, fromHistory ) {
			var params = formState( form );
			if ( page > 1 ) {
				params.set( PREFIX + 'page', String( page ) );
			}

			var request = new URLSearchParams( params );
			request.set( 'mode', target );
			request.set( 'per_page', root.getAttribute( 'data-per-page' ) || '' );
			request.set( 'columns', root.getAttribute( 'data-columns' ) || '' );
			request.set( 'base_cat', root.getAttribute( 'data-base-cat' ) || '' );
			request.set( 'base_url', root.getAttribute( 'data-base-url' ) || '' );

			// Only the latest request counts; cancel one still running.
			if ( controller ) {
				controller.abort();
			}
			controller = new AbortController();

			results.classList.add( 'ajs-pf-loading' );
			results.setAttribute( 'aria-busy', 'true' );

			var url = config.restUrl + ( config.restUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + request.toString();

			return fetch( url, {
				headers: { 'X-WP-Nonce': config.nonce || '' },
				credentials: 'same-origin',
				signal: controller.signal,
			} )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( 'HTTP ' + response.status );
					}
					return response.json();
				} )
				.then( function ( data ) {
					results.innerHTML = data.html;
					results.classList.remove( 'ajs-pf-loading' );
					results.removeAttribute( 'aria-busy' );

					// Put the filters in the address bar, so the page can be shared or bookmarked
					// and the back button returns to the previous filters.
					var pageUrl = buildPageUrl( root.getAttribute( 'data-base-url' ), data.query );
					if ( ! fromHistory && pageUrl !== window.location.href && window.history.pushState ) {
						window.history.pushState( { ajsPf: true }, '', pageUrl );
					}

					// If the top of the results is off screen (e.g. after paging), bring it back.
					var top = results.getBoundingClientRect().top;
					if ( top < 0 ) {
						results.scrollIntoView( { behavior: 'smooth', block: 'start' } );
					}

					// Let themes and other plugins re-initialise things inside the new grid.
					root.dispatchEvent( new CustomEvent( 'ajs-pf:updated', { bubbles: true, detail: data } ) );
				} )
				.catch( function ( error ) {
					if ( 'AbortError' === error.name ) {
						return;
					}
					results.classList.remove( 'ajs-pf-loading' );
					results.removeAttribute( 'aria-busy' );
					// Fall back to a normal page load so the visitor still gets results.
					form.submit();
				} );
		}

		var loadSoon = debounce( function () {
			load( 1 );
		}, 350 );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			load( 1 );
		} );

		form.addEventListener( 'change', function ( event ) {
			// Text and number fields are handled on input below.
			if ( autoApply && 'search' !== event.target.type && 'number' !== event.target.type ) {
				load( 1 );
			}
		} );

		form.addEventListener( 'input', function ( event ) {
			if ( autoApply && ( 'search' === event.target.type || 'number' === event.target.type ) ) {
				loadSoon();
			}
		} );

		var reset = form.querySelector( '.ajs-pf-reset' );
		if ( reset ) {
			reset.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				form.querySelectorAll( 'input, select' ).forEach( function ( field ) {
					if ( 'checkbox' === field.type ) {
						field.checked = false;
					} else if ( 'hidden' !== field.type ) {
						field.value = '';
					}
				} );
				load( 1 );
			} );
		}

		// Pagination inside the results.
		results.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '.woocommerce-pagination a, a.page-numbers' );
			if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey ) {
				return;
			}
			event.preventDefault();
			load( pageFromUrl( link.href ) );
		} );

		// Back/forward: restore the form from the URL and reload the results.
		if ( window.history.replaceState ) {
			window.history.replaceState( Object.assign( {}, window.history.state, { ajsPf: true } ), '', window.location.href );
		}
		window.addEventListener( 'popstate', function ( event ) {
			if ( ! event.state || ! event.state.ajsPf ) {
				return;
			}
			var params = new URLSearchParams( window.location.search );
			applyParamsToForm( form, params );
			load( Math.max( 1, parseInt( params.get( PREFIX + 'page' ), 10 ) || 1 ), true );
		} );
	}

	function start() {
		document.querySelectorAll( '.ajs-pf' ).forEach( init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
