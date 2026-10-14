/**
 * Transient & Heartbeat Guard admin interactions.
 * Scan and cleanup run as short AJAX steps so progress reflects real work.
 */
( function () {
	'use strict';

	var cfg = window.thgAdmin || {};
	var __ = ( window.wp && wp.i18n && wp.i18n.__ ) || function ( s ) { return s; };
	var sprintf = ( window.wp && wp.i18n && wp.i18n.sprintf ) || function ( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return s.replace( /%(\d+\$)?[sd]/g, function () { return args.shift(); } );
	};

	function $( sel, root ) { return ( root || document ).querySelector( sel ); }
	function $$( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); }

	function announce( text ) {
		var live = $( '.thg-live' );
		if ( live ) { live.textContent = text; }
	}

	function post( action, data ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			var value = data[ key ];
			if ( Array.isArray( value ) ) {
				value.forEach( function ( v ) { body.append( key + '[]', v ); } );
			} else {
				body.append( key, value );
			}
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( ( json && json.data && json.data.message ) || __( 'Request failed.', 'transient-heartbeat-guard' ) );
				}
				return json.data;
			} );
	}

	function setProgress( wrap, pct, text ) {
		if ( ! wrap ) { return; }
		wrap.hidden = false;
		var bar = $( '.thg-progress__bar', wrap );
		var bars = $( '.thg-progress', wrap );
		bar.style.width = pct + '%';
		bars.setAttribute( 'aria-valuenow', String( pct ) );
		$( '[data-thg-progress-pct]', wrap ).textContent = pct + '%';
		if ( text ) { $( '[data-thg-progress-text]', wrap ).textContent = text; }
	}

	function showError( wrap, message ) {
		var div = document.createElement( 'div' );
		div.className = 'notice notice-error';
		div.innerHTML = '<p></p>';
		div.firstChild.textContent = message;
		( wrap || $( '.thg-header' ) ).insertAdjacentElement( 'afterend', div );
		announce( message );
	}

	/* ---------- Scanner ---------- */
	function initScanner() {
		var root = $( '[data-thg-scanner]' );
		if ( ! root ) { return; }
		var btn = $( '[data-thg-scan]', root );
		var cancel = $( '[data-thg-scan-cancel]', root );
		var wrap = $( '[data-thg-scan-progress]', root );
		var cancelled = false;

		function loop() {
			if ( cancelled ) { return; }
			post( 'thguard_scan_step' ).then( function ( s ) {
				setProgress( wrap, s.progress, sprintf( __( 'Inspecting rows in bounded pages · %d rows scanned', 'transient-heartbeat-guard' ), s.rows_inspected ) );
				if ( 'scanning' === s.status ) {
					loop();
				} else {
					setProgress( wrap, 100 );
					announce( __( 'Scan finished.', 'transient-heartbeat-guard' ) );
					window.location.href = cfg.scannerUrl;
				}
			} ).catch( function ( e ) { showError( root, e.message ); reset(); } );
		}

		function reset() {
			btn.disabled = false;
			cancel.hidden = true;
			wrap.hidden = true;
		}

		function begin( resume ) {
			cancelled = false;
			btn.disabled = true;
			cancel.hidden = false;
			setProgress( wrap, 0, __( 'Starting scan…', 'transient-heartbeat-guard' ) );
			announce( __( 'Scan started.', 'transient-heartbeat-guard' ) );
			if ( resume ) { loop(); return; }
			post( 'thguard_scan_start', { scope: $( '#thg-scan-scope' ).value } )
				.then( loop )
				.catch( function ( e ) { showError( root, e.message ); reset(); } );
		}

		btn.addEventListener( 'click', function () { begin( false ); } );
		cancel.addEventListener( 'click', function () {
			cancelled = true;
			post( 'thguard_scan_cancel' ).then( function () { window.location.href = cfg.scannerUrl; } )
				.catch( function ( e ) { showError( root, e.message ); } );
		} );

		if ( root.getAttribute( 'data-thg-resume' ) ) { begin( true ); } else if ( root.getAttribute( 'data-thg-autostart' ) && ! btn.disabled ) { begin( false ); }
	}

	/* ---------- Modal ---------- */
	var modal = $( '#thg-modal' );
	var lastFocus = null;
	var onConfirm = null;

	function openModal( text, callback ) {
		if ( ! modal ) { return; }
		lastFocus = document.activeElement;
		$( '#thg-modal-text' ).textContent = text;
		onConfirm = callback;
		modal.hidden = false;
		$( '[data-thg-modal-close].button', modal ).focus();
	}

	function closeModal() {
		if ( ! modal ) { return; }
		modal.hidden = true;
		onConfirm = null;
		if ( lastFocus ) { lastFocus.focus(); }
	}

	if ( modal ) {
		$$( '[data-thg-modal-close]', modal ).forEach( function ( el ) { el.addEventListener( 'click', closeModal ); } );
		$( '[data-thg-modal-confirm]', modal ).addEventListener( 'click', function () {
			var cb = onConfirm;
			closeModal();
			if ( cb ) { cb(); }
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( modal.hidden ) { return; }
			if ( 'Escape' === e.key ) { closeModal(); }
			if ( 'Tab' === e.key ) {
				var focusable = $$( 'button', modal );
				var first = focusable[ 0 ], last = focusable[ focusable.length - 1 ];
				if ( e.shiftKey && document.activeElement === first ) { e.preventDefault(); last.focus(); } else if ( ! e.shiftKey && document.activeElement === last ) { e.preventDefault(); first.focus(); }
			}
		} );
	}

	/* ---------- Cleanup ---------- */
	function initCleanup() {
		var panel = $( '[data-thg-cleanup-panel]' );
		if ( ! panel ) { return; }
		var wrap = $( '[data-thg-cleanup-progress]', panel );
		var cancelBtn = $( '[data-thg-cleanup-cancel]', panel );
		var jobId = panel.getAttribute( 'data-thg-running-job' );
		var cancelled = false;
		var expiredBtn = $( '[data-thg-cleanup="expired"]' );
		var selectedBtn = $( '[data-thg-cleanup="selected"]' );

		function selectedNames() {
			return $$( 'input[name="thguard_names[]"]:checked' ).map( function ( el ) { return el.value; } );
		}

		function updateSelected() {
			if ( ! selectedBtn ) { return; }
			var n = selectedNames().length;
			selectedBtn.disabled = 0 === n;
			selectedBtn.textContent = n ? sprintf( __( 'Clean %d selected…', 'transient-heartbeat-guard' ), n ) : __( 'Clean selected…', 'transient-heartbeat-guard' );
		}

		function loop() {
			if ( cancelled ) { return; }
			post( 'thguard_cleanup_step', { job: jobId } ).then( function ( j ) {
				setProgress( wrap, j.progress, sprintf( __( 'Batch %1$d · %2$d removed · %3$d skipped · %4$d failed · re-verifying expiration before each delete', 'transient-heartbeat-guard' ), j.batches, j.removed + j.orphan_removed, j.skipped, j.failed ) );
				if ( 'running' === j.status ) {
					loop();
				} else {
					announce( __( 'Cleanup finished.', 'transient-heartbeat-guard' ) );
					window.location.href = cfg.cleanupUrl;
				}
			} ).catch( function ( e ) { showError( panel, e.message ); } );
		}

		function start( mode, names ) {
			if ( expiredBtn ) { expiredBtn.disabled = true; }
			if ( selectedBtn ) { selectedBtn.disabled = true; }
			setProgress( wrap, 0, __( 'Starting cleanup…', 'transient-heartbeat-guard' ) );
			panel.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			post( 'thguard_cleanup_start', { confirm: '1', mode: mode, names: names || [] } ).then( function ( j ) {
				jobId = j.id;
				loop();
			} ).catch( function ( e ) {
				wrap.hidden = true;
				if ( expiredBtn ) { expiredBtn.disabled = false; }
				updateSelected();
				showError( panel, e.message );
			} );
		}

		if ( expiredBtn ) {
			expiredBtn.addEventListener( 'click', function () {
				var n = parseInt( expiredBtn.getAttribute( 'data-thg-count' ), 10 ) || 0;
				openModal( sprintf( __( 'You are about to permanently delete %d verified-expired transient entries found by the last scan, plus any others that have expired since. This cannot be undone.', 'transient-heartbeat-guard' ), n ), function () { start( 'expired' ); } );
			} );
		}
		if ( selectedBtn ) {
			selectedBtn.addEventListener( 'click', function () {
				var names = selectedNames();
				openModal( sprintf( __( 'You are about to permanently delete %d selected transients. Each one is re-checked and skipped if it is no longer expired. This cannot be undone.', 'transient-heartbeat-guard' ), names.length ), function () { start( 'selected', names ); } );
			} );
		}
		$$( 'input[name="thguard_names[]"]' ).forEach( function ( el ) { el.addEventListener( 'change', updateSelected ); } );
		$$( '[data-thg-select-all]' ).forEach( function ( all ) {
			all.addEventListener( 'change', function () {
				$$( 'input[name="thguard_names[]"]', all.closest( 'table' ) ).forEach( function ( el ) { el.checked = all.checked; } );
				updateSelected();
			} );
		} );
		if ( cancelBtn ) {
			cancelBtn.addEventListener( 'click', function () {
				cancelled = true;
				cancelBtn.disabled = true;
				post( 'thguard_cleanup_cancel', { job: jobId } ).then( function () { window.location.href = cfg.cleanupUrl; } )
					.catch( function ( e ) { showError( panel, e.message ); } );
			} );
		}
		if ( jobId ) { loop(); }
	}

	/* ---------- Heartbeat form ---------- */
	function initHeartbeat() {
		var form = $( '[data-thg-heartbeat-form]' );
		if ( ! form ) { return; }
		var presets = JSON.parse( form.getAttribute( 'data-thg-presets' ) || '{}' );
		var presetInput = $( '[data-thg-preset-input]', form );
		var dirty = $( '[data-thg-dirty]', form );
		var warning = $( '[data-thg-editor-warning]', form );
		var custom = $( '[data-thg-custom-indicator]', form );

		function markPreset( key ) {
			presetInput.value = key;
			$$( '[data-thg-preset]', form ).forEach( function ( b ) {
				var active = b.getAttribute( 'data-thg-preset' ) === key;
				b.classList.toggle( 'is-active', active );
				b.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
			} );
			custom.classList.toggle( 'is-active', 'custom' === key );
		}

		function refresh() {
			dirty.hidden = false;
			var editor = parseInt( $( '[data-thg-context="editor"]', form ).value, 10 );
			warning.hidden = ! ( editor >= 60 );
		}

		$$( '[data-thg-preset]', form ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var key = b.getAttribute( 'data-thg-preset' );
				var p = presets[ key ];
				Object.keys( p ).forEach( function ( ctx ) { $( '[data-thg-context="' + ctx + '"]', form ).value = String( p[ ctx ] ); } );
				markPreset( key );
				refresh();
			} );
		} );
		$$( '[data-thg-context]', form ).forEach( function ( s ) {
			s.addEventListener( 'change', function () { markPreset( 'custom' ); refresh(); } );
		} );
		$( '#thg-hb-enabled', form ).addEventListener( 'change', refresh );
	}

	/* ---------- Generic ---------- */
	function initGeneric() {
		$$( '[data-thg-confirm-submit]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				if ( ! window.confirm( btn.getAttribute( 'data-thg-confirm-submit' ) ) ) { e.preventDefault(); }
			} );
		} );
		$$( '[data-thg-autosubmit]' ).forEach( function ( el ) {
			el.addEventListener( 'change', function () { el.form.submit(); } );
		} );
		var auto = $( '[data-thg-autoscan]' );
		if ( auto && auto.getAttribute( 'data-thg-autoscan' ) ) {
			window.location.href = auto.getAttribute( 'data-thg-autoscan' );
		}
	}

	initScanner();
	initCleanup();
	initHeartbeat();
	initGeneric();
}() );
