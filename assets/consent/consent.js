/**
 * The consent notice.
 *
 * Shown only when the visitor has not answered, so a returning reader never sees a flash of a banner
 * they already dealt with — the markup is rendered server-side and hidden, and this reveals it.
 *
 * Refusing and accepting are the same amount of work: one click each, both recorded. A notice that
 * makes refusing harder is not consent freely given, and the record it produces is worth nothing.
 *
 * After a choice, a small “Cookie settings” control stays available so the visitor can reopen the
 * notice and change their mind without clearing site cookies by hand.
 *
 * @package Welldosu_Connector
 */

(function () {
	var config = window.WDS_CONSENT || {};
	var name   = config.cookie || 'wds_consent';
	var banner = document.querySelector( '[data-wds-consent]' );
	if ( ! banner) {
		return; }

	function read() {
		var match = document.cookie.match( new RegExp( '(^|;\\s*)' + name + '=([^;]*)' ) );
		if ( ! match) {
			return null; }
		try {
			return JSON.parse( decodeURIComponent( match[2] ) ); } catch (error) {
						return null; }
	}

	/* A random id, not a fingerprint. It proves a choice was made and lets it be honoured; it says
	* nothing about who made it. */
	function newId() {
		if (window.crypto && window.crypto.randomUUID) {
			return window.crypto.randomUUID().replace( /-/g, '' ).slice( 0, 24 ); }
		return String( Date.now() ) + Math.random().toString( 36 ).slice( 2, 10 );
	}

	function hideBanner() {
		banner.hidden = true;
		banner.setAttribute( 'hidden', '' );
		banner.style.display = 'none';
	}

	function showBanner() {
		banner.hidden = false;
		banner.removeAttribute( 'hidden' );
		banner.style.display = '';
		var reopen           = document.querySelector( '[data-wds-consent-reopen]' );
		if (reopen) {
			reopen.hidden = true; reopen.setAttribute( 'hidden', '' ); }
	}

	function showReopen() {
		var reopen = document.querySelector( '[data-wds-consent-reopen]' );
		if ( ! reopen) {
			return; }
		reopen.hidden = false;
		reopen.removeAttribute( 'hidden' );
	}

	function store(granted) {
		var existing    = read();
		var record      = { id: (existing && existing.id) || newId(), granted: granted, t: new Date().toISOString() };
		var expires     = new Date( Date.now() + 365 * 86400000 ).toUTCString();
		var secure      = window.location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = name + '=' + encodeURIComponent( JSON.stringify( record ) )
		+ '; path=/; expires=' + expires + '; SameSite=Lax' + secure;
		hideBanner();
		showReopen();

		if (config.endpoint) {
			try {
				fetch(
					config.endpoint,
					{
						method: 'POST',
						headers: { 'Content-Type': 'application/json' },
						body: JSON.stringify( { id: record.id, granted: granted, url: window.location.pathname } ),
						keepalive: true,
					}
				).catch( function () {} );
			} catch (error) {
				/* the visitor's own choice is already saved locally */ }
		}

		document.dispatchEvent( new CustomEvent( 'wds:consent', { detail: record } ) );
	}

	if ( ! read()) {
		showBanner();
	} else {
		hideBanner();
		showReopen();
	}

	var accept = banner.querySelector( '[data-wds-consent-accept]' );
	var reject = banner.querySelector( '[data-wds-consent-reject]' );
	if (accept) {
		accept.addEventListener(
			'click',
			function (event) {
				event.preventDefault();
				store( config.purposes || ['analytics'] );
			}
		);
	}
	if (reject) {
		reject.addEventListener(
			'click',
			function (event) {
				event.preventDefault();
				store( [] );
			}
		);
	}

	var reopenBtn = document.querySelector( '[data-wds-consent-reopen]' );
	if (reopenBtn) {
		reopenBtn.addEventListener(
			'click',
			function (event) {
				event.preventDefault();
				showBanner();
			}
		);
	}
})();
