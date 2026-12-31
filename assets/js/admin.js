/**
 * Conex SEO Audit — admin interactions.
 * Version 1.0 · created by conex.cl
 */
( function () {
	'use strict';

	var cfg = window.cxseoData || {};
	var t = cfg.i18n || {};

	function qs( selector, context ) {
		return ( context || document ).querySelector( selector );
	}

	function qsa( selector, context ) {
		return Array.prototype.slice.call( ( context || document ).querySelectorAll( selector ) );
	}

	function wait( ms ) {
		return new Promise( function ( resolve ) {
			setTimeout( resolve, ms );
		} );
	}

	/**
	 * POST to admin-ajax.php and unwrap wp_send_json_* responses.
	 */
	function post( data ) {
		var body = new FormData();
		body.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( key ) {
			if ( data[ key ] !== null && data[ key ] !== undefined ) {
				body.append( key, data[ key ] );
			}
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			return response.text().then( function ( text ) {
				var json;
				try {
					json = JSON.parse( text );
				} catch ( e ) {
					var error = new Error( ( t.badResponse || 'Bad response' ) + ' (HTTP ' + response.status + ')' );
					error.retry = true;
					throw error;
				}
				if ( ! json || ! json.success ) {
					var message = json && json.data && json.data.message ? json.data.message : ( t.unknown || 'Error' );
					throw new Error( message );
				}
				return json.data;
			} );
		}, function () {
			var error = new Error( t.badResponse || 'Network error' );
			error.retry = true;
			throw error;
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Full analysis                                                        */
	/* ------------------------------------------------------------------ */

	var modal = qs( '#cxs-modal' );
	var running = false;
	var cancelled = false;
	var steps = [];
	var currentIndex = 0;

	function setProgress( pct, detail ) {
		var bar = qs( '#cxs-progress' );
		pct = Math.max( 0, Math.min( 100, pct ) );
		if ( bar ) {
			bar.firstElementChild.style.width = pct + '%';
			bar.setAttribute( 'aria-valuenow', String( pct ) );
		}
		qs( '#cxs-progress-pct' ).textContent = pct + '%';
		if ( typeof detail === 'string' ) {
			qs( '#cxs-progress-detail' ).textContent = detail;
		}
	}

	function renderSteps() {
		var list = qs( '#cxs-steps' );
		list.innerHTML = '';
		steps.forEach( function ( step ) {
			var li = document.createElement( 'li' );
			li.textContent = step.label;
			li.setAttribute( 'data-step', step.id );
			list.appendChild( li );
		} );
	}

	function markStep( index, state ) {
		var items = qsa( '#cxs-steps li' );
		if ( items[ index ] ) {
			items[ index ].classList.remove( 'is-active', 'is-done', 'is-error' );
			items[ index ].classList.add( 'is-' + state );
		}
	}

	function showError( message ) {
		var box = qs( '#cxs-modal-error' );
		box.textContent = ( t.error || 'Error:' ) + ' ' + message;
		box.hidden = false;
		modal.classList.add( 'is-error' );
		qs( '#cxs-retry' ).hidden = false;
		markStep( currentIndex, 'error' );
		running = false;
	}

	function beforeUnload( event ) {
		if ( running ) {
			event.preventDefault();
			event.returnValue = t.leave || '';
			return event.returnValue;
		}
		return undefined;
	}

	function runStep( index, attempt ) {
		if ( cancelled ) {
			return Promise.resolve();
		}
		if ( index >= steps.length ) {
			return Promise.resolve( 'done' );
		}
		currentIndex = index;
		markStep( index, 'active' );
		return post( { action: 'cxseo_step', step: steps[ index ].id } ).then( function ( data ) {
			setProgress( data.progress, data.detail || steps[ index ].label );
			if ( data.done ) {
				markStep( index, 'done' );
				return runStep( index + 1, 0 );
			}
			return runStep( index, 0 );
		}, function ( error ) {
			if ( error.retry && attempt < 3 && ! cancelled ) {
				qs( '#cxs-progress-detail' ).textContent = t.retrying || '';
				return wait( 2000 * ( attempt + 1 ) ).then( function () {
					return runStep( index, attempt + 1 );
				} );
			}
			throw error;
		} );
	}

	function startAudit() {
		if ( running || ! modal ) {
			return;
		}
		running = true;
		cancelled = false;
		modal.hidden = false;
		modal.classList.remove( 'is-error', 'is-done' );
		qs( '#cxs-modal-error' ).hidden = true;
		qs( '#cxs-retry' ).hidden = true;
		qs( '#cxs-cancel' ).hidden = false;
		qs( '#cxs-steps' ).innerHTML = '';
		setProgress( 0, t.starting || '' );
		qs( '#cxs-cancel' ).focus();
		window.addEventListener( 'beforeunload', beforeUnload );

		post( { action: 'cxseo_step', step: 'start' } ).then( function ( data ) {
			steps = data.steps || [];
			renderSteps();
			return runStep( 0, 0 );
		} ).then( function ( result ) {
			if ( result !== 'done' ) {
				return;
			}
			running = false;
			modal.classList.add( 'is-done' );
			setProgress( 100, t.done || '' );
			qs( '#cxs-cancel' ).hidden = true;
			window.removeEventListener( 'beforeunload', beforeUnload );
			setTimeout( function () {
				window.location.href = cfg.pageUrl + '&cxs=' + Date.now() + '#cxs-report';
			}, 700 );
		} ).catch( function ( error ) {
			window.removeEventListener( 'beforeunload', beforeUnload );
			showError( error.message );
		} );
	}

	function closeModal() {
		cancelled = true;
		running = false;
		window.removeEventListener( 'beforeunload', beforeUnload );
		modal.hidden = true;
		post( { action: 'cxseo_step', step: 'cancel' } ).catch( function () {} );
	}

	/* ------------------------------------------------------------------ */
	/* Google PageSpeed Insights (runs in the browser)                      */
	/* ------------------------------------------------------------------ */

	var psiBusy = false;

	function psiStatus( html, isError ) {
		qsa( '[data-cxs-psi-status]' ).forEach( function ( el ) {
			el.hidden = false;
			el.classList.toggle( 'is-error', !! isError );
			el.textContent = '';
			if ( ! isError ) {
				var spin = document.createElement( 'span' );
				spin.className = 'cxs-mini-spinner';
				el.appendChild( spin );
			}
			el.appendChild( document.createTextNode( html ) );
		} );
	}

	function runPsi() {
		if ( psiBusy ) {
			return;
		}
		psiBusy = true;
		var buttons = qsa( '[data-cxs-psi]' );
		buttons.forEach( function ( b ) {
			b.disabled = true;
		} );
		var started = Date.now();
		psiStatus( ( t.psiRunning || '' ) + ' 0 ' + ( t.seconds || 's' ) );
		var timer = setInterval( function () {
			psiStatus( ( t.psiRunning || '' ) + ' ' + Math.round( ( Date.now() - started ) / 1000 ) + ' ' + ( t.seconds || 's' ) );
		}, 1000 );

		var url = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=' + encodeURIComponent( cfg.homeUrl ) +
			'&strategy=mobile&category=PERFORMANCE&category=SEO&category=ACCESSIBILITY&category=BEST_PRACTICES';
		if ( cfg.psiKey ) {
			url += '&key=' + encodeURIComponent( cfg.psiKey );
		}

		function finish() {
			clearInterval( timer );
			psiBusy = false;
			buttons.forEach( function ( b ) {
				b.disabled = false;
			} );
		}

		fetch( url ).then( function ( response ) {
			return response.json().then( function ( json ) {
				return { ok: response.ok, status: response.status, json: json };
			} );
		} ).then( function ( res ) {
			if ( ! res.ok || ( res.json && res.json.error ) ) {
				if ( res.status === 429 ) {
					throw new Error( t.psiQuota || 'Quota exceeded' );
				}
				throw new Error( res.json && res.json.error && res.json.error.message ? res.json.error.message : 'HTTP ' + res.status );
			}
			var data = res.json;
			var lighthouse = data.lighthouseResult || {};
			var categories = lighthouse.categories || {};
			var audits = lighthouse.audits || {};
			var experience = data.loadingExperience || {};
			var metrics = experience.metrics || {};
			var source = 'url';
			if ( experience.origin_fallback || ! Object.keys( metrics ).length ) {
				var origin = data.originLoadingExperience || {};
				metrics = origin.metrics || experience.metrics || {};
				source = Object.keys( metrics ).length ? 'origin' : '';
			}
			function cat( name ) {
				return categories[ name ] && typeof categories[ name ].score === 'number' ? Math.round( categories[ name ].score * 100 ) : '';
			}
			function audit( name ) {
				return audits[ name ] && typeof audits[ name ].numericValue === 'number' ? audits[ name ].numericValue : '';
			}
			function field( name ) {
				return metrics[ name ] && typeof metrics[ name ].percentile === 'number' ? metrics[ name ].percentile : '';
			}
			var inp = field( 'INTERACTION_TO_NEXT_PAINT' );
			if ( inp === '' ) {
				inp = field( 'EXPERIMENTAL_INTERACTION_TO_NEXT_PAINT' );
			}
			clearInterval( timer );
			psiStatus( t.psiSaving || '' );
			return post( {
				action: 'cxseo_save_psi',
				url: data.id || cfg.homeUrl,
				perf: cat( 'performance' ),
				seo: cat( 'seo' ),
				a11y: cat( 'accessibility' ),
				bp: cat( 'best-practices' ),
				lab_lcp: audit( 'largest-contentful-paint' ),
				lab_tbt: audit( 'total-blocking-time' ),
				lab_cls: audit( 'cumulative-layout-shift' ),
				lab_fcp: audit( 'first-contentful-paint' ),
				lab_si: audit( 'speed-index' ),
				f_lcp: field( 'LARGEST_CONTENTFUL_PAINT_MS' ),
				f_inp: inp,
				f_cls: field( 'CUMULATIVE_LAYOUT_SHIFT_SCORE' ),
				f_src: source
			} );
		} ).then( function () {
			finish();
			window.location.href = cfg.pageUrl + '&cxs=' + Date.now() + '#cxs-cat-performance';
		} ).catch( function ( error ) {
			finish();
			psiStatus( ( t.psiError || '' ) + ' ' + error.message, true );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Filters                                                              */
	/* ------------------------------------------------------------------ */

	function applyFilter( value ) {
		var report = qs( '#cxs-report' );
		if ( ! report ) {
			return;
		}
		report.setAttribute( 'data-filter', value );
		qsa( '[data-cxs-filter]' ).forEach( function ( button ) {
			var active = button.getAttribute( 'data-cxs-filter' ) === value;
			button.classList.toggle( 'is-active', active );
			button.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
		} );
		qsa( '.cxs-section', report ).forEach( function ( section ) {
			var visible = value === 'all' || section.querySelector( '.cxs-check[data-status="' + value + '"]' );
			section.classList.toggle( 'is-filtered-out', ! visible );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Wiring                                                               */
	/* ------------------------------------------------------------------ */

	document.addEventListener( 'click', function ( event ) {
		var target = event.target.closest ? event.target.closest( '[data-cxs-run],[data-cxs-psi],[data-cxs-print],[data-cxs-filter]' ) : null;
		if ( ! target ) {
			return;
		}
		if ( target.hasAttribute( 'data-cxs-run' ) ) {
			event.preventDefault();
			startAudit();
		} else if ( target.hasAttribute( 'data-cxs-psi' ) ) {
			event.preventDefault();
			runPsi();
		} else if ( target.hasAttribute( 'data-cxs-print' ) ) {
			event.preventDefault();
			window.print();
		} else if ( target.hasAttribute( 'data-cxs-filter' ) ) {
			applyFilter( target.getAttribute( 'data-cxs-filter' ) );
		}
	} );

	if ( modal ) {
		qs( '#cxs-cancel' ).addEventListener( 'click', closeModal );
		qs( '#cxs-retry' ).addEventListener( 'click', function () {
			if ( ! steps.length ) {
				modal.hidden = true;
				startAudit();
				return;
			}
			running = true;
			cancelled = false;
			modal.classList.remove( 'is-error' );
			qs( '#cxs-modal-error' ).hidden = true;
			qs( '#cxs-retry' ).hidden = true;
			window.addEventListener( 'beforeunload', beforeUnload );
			runStep( currentIndex, 0 ).then( function ( result ) {
				if ( result === 'done' ) {
					running = false;
					window.removeEventListener( 'beforeunload', beforeUnload );
					window.location.href = cfg.pageUrl + '&cxs=' + Date.now() + '#cxs-report';
				}
			} ).catch( function ( error ) {
				window.removeEventListener( 'beforeunload', beforeUnload );
				showError( error.message );
			} );
		} );
		document.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' && ! modal.hidden && ! running ) {
				modal.hidden = true;
			}
		} );
	}

	window.addEventListener( 'beforeprint', function () {
		qsa( '.cxs-details' ).forEach( function ( details ) {
			details.setAttribute( 'data-was-open', details.open ? '1' : '0' );
			details.open = true;
		} );
	} );

	window.addEventListener( 'afterprint', function () {
		qsa( '.cxs-details' ).forEach( function ( details ) {
			details.open = details.getAttribute( 'data-was-open' ) === '1';
		} );
	} );
}() );
