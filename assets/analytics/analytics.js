/**
 * Well Done Suite Connector: the business's Google Analytics 4 tag.
 *
 * Loads Google's gtag.js for the measurement ID set in the console. When the connector's cookie
 * notice asks about analytics, nothing loads until the visitor accepts analytics, now or later.
 *
 * @package Welldosu_Connector
 */

( function () {
	'use strict';
	var config = window.WDS_ANALYTICS || {};
	if ( ! config.id || ! /^G-[A-Z0-9]{4,20}$/.test( config.id ) ) {
		return;
	}
	var loaded = false;

	function gtag() {
		window.dataLayer = window.dataLayer || [];
		window.gtag      = window.gtag || function () {
			window.dataLayer.push( arguments ); };
		window.gtag.apply( window, arguments );
	}

	// Another tag on the page (Google Ads, say) may already have set consent to denied; GA4 then
	// sends only cookieless pings that never reach reports. Tell Google what the visitor chose.
	function consent( allowed ) {
		gtag( 'consent', 'update', { analytics_storage: allowed ? 'granted' : 'denied' } );
	}

	function accepted() {
		var match = document.cookie.match( new RegExp( '(^|;\\s*)' + ( config.cookie || 'welldosu_consent' ) + '=([^;]*)' ) );
		if ( ! match ) {
			return false;
		}
		try {
			var record = JSON.parse( decodeURIComponent( match[2] ) );
			return Array.isArray( record.granted ) && record.granted.indexOf( 'analytics' ) !== -1;
		} catch ( e ) {
			return false;
		}
	}

	function load() {
		if ( loaded ) {
			return;
		}
		loaded = true;
		if ( config.consent ) {
			consent( true );
		}
		gtag( 'js', new Date() );
		gtag( 'config', config.id );
		var script   = document.createElement( 'script' );
		script.async = true;
		script.src   = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( config.id );
		document.head.appendChild( script );
	}

	if ( config.consent && ! accepted() ) {
		window[ 'ga-disable-' + config.id ] = true;
	}
	if ( ! config.consent ) {
		load();
		return;
	}
	if ( accepted() ) {
		load();
	}
	document.addEventListener(
		'wds:consent',
		function ( event ) {
			var granted = event.detail && event.detail.granted;
			var allowed = Array.isArray( granted ) && granted.indexOf( 'analytics' ) !== -1;
			// Google's own switch: a tag already loaded stops sending when the visitor withdraws analytics.
			window[ 'ga-disable-' + config.id ] = ! allowed;
			if ( loaded ) {
				consent( allowed );
			} else if ( allowed ) {
				load();
			}
		}
	);
}() );
