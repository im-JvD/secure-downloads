<?php
/**
 * Cache policy for personalized download links.
 *
 * A secure download link is a single-use, per-visitor credential. If any
 * caching layer stores a page (or an AJAX response) that carries such a
 * link, the first visitor's token is replayed to everybody else: the
 * one-time-use model breaks and one visitor's token leaks to another.
 *
 * This class centralizes the "never cache this response" signal across the
 * three layers that can store a response:
 *
 *  1. Host / page-cache plugins — the de-facto standard DONOTCACHEPAGE
 *     constant understood by WP Super Cache, W3 Total Cache, WP Rocket and
 *     others, plus the LiteSpeed Cache action hook.
 *  2. Browsers and shared proxies — an explicit, self-contained
 *     Cache-Control response header (no-store + private), independent of
 *     the WordPress version's nocache_headers() behavior.
 *  3. CDNs — the same Cache-Control header; edge-specific bypass rules are
 *     documented in the production checklist.
 *
 * Every helper is defensive: constants are only defined when absent,
 * headers are only sent while they can still be sent, and the WordPress
 * plugin API is guarded so the class also loads in standalone contexts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Cache_Policy {

	/**
	 * Canonical Cache-Control value for any response that carries, or can
	 * carry, a personalized download link.
	 *
	 * - no-store      : never write the response to any cache.
	 * - no-cache      : revalidate before reuse (for caches ignoring no-store).
	 * - must-revalidate / max-age=0 : no stale reuse.
	 * - private       : never store in a shared cache, even if a proxy
	 *                   chooses to ignore no-store.
	 */
	public const NO_STORE_CACHE_CONTROL = 'no-store, no-cache, must-revalidate, max-age=0, private';

	/**
	 * Page-cache exclusion constants understood by the common WordPress
	 * caching plugins.
	 *
	 * @var string[]
	 */
	private const EXCLUSION_CONSTANTS = array(
		'DONOTCACHEPAGE',
		'DONOTCACHEOBJECT',
		'DONOTCACHEDB',
	);

	/**
	 * Whether the current request was already marked uncacheable.
	 *
	 * @var bool
	 */
	private static $marked = false;

	/**
	 * Reset the per-request state (test seam only).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$marked = false;
	}

	/**
	 * Whether this request has already been marked uncacheable.
	 *
	 * @return bool
	 */
	public static function is_marked(): bool {
		return self::$marked;
	}

	/**
	 * Mark the current response as uncacheable at every layer.
	 *
	 * Safe to call repeatedly and safe to call after output has started:
	 * the constants and the plugin hooks still take effect even when the
	 * headers can no longer be sent.
	 *
	 * @param string $reason Short diagnostic reason (passed to LiteSpeed).
	 * @return void
	 */
	public static function mark_uncacheable( string $reason = 'secure-downloads: personalized download link' ): void {
		if ( self::$marked ) {
			return;
		}

		self::$marked = true;

		foreach ( self::EXCLUSION_CONSTANTS as $constant ) {
			if ( ! defined( $constant ) ) {
				define( $constant, true );
			}
		}

		/*
		 * LiteSpeed Cache does not read DONOTCACHEPAGE; it exposes a
		 * dedicated action instead.
		 */
		if ( function_exists( 'do_action' ) ) {
			do_action( 'litespeed_control_set_nocache', $reason );

			/**
			 * Fires once per request when a personalized download link
			 * makes the response uncacheable. Integrations for caching
			 * layers not covered above can hook here.
			 *
			 * @param string $reason Diagnostic reason.
			 */
			do_action( 'sd_mark_response_uncacheable', $reason );
		}

		self::send_no_store_headers();
	}

	/**
	 * Send the explicit no-store response headers.
	 *
	 * WordPress only guarantees the no-store/private directives from
	 * nocache_headers() on recent versions (and, before 6.8, only for
	 * logged-in users), so the directives are always written explicitly
	 * here after nocache_headers() has run.
	 *
	 * @return void
	 */
	public static function send_no_store_headers(): void {
		if ( headers_sent() ) {
			return;
		}

		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}

		foreach ( self::get_no_store_headers() as $header ) {
			header( $header );
		}
	}

	/**
	 * The exact no-store header lines written after nocache_headers().
	 *
	 * Exposed as data (rather than only being emitted) so the contract can
	 * be asserted without a live HTTP response.
	 *
	 * @return string[]
	 */
	public static function get_no_store_headers(): array {
		return array(
			'Cache-Control: ' . self::NO_STORE_CACHE_CONTROL,
			'Pragma: no-cache',
			'Expires: Wed, 11 Jan 1984 05:00:00 GMT',
		);
	}

	/**
	 * template_redirect callback: mark pages that render a download link.
	 *
	 * Runs before the download handler and before any HTML is produced, so
	 * the response headers are still mutable. Only front-end singular views
	 * whose content actually contains the shortcode are marked, which keeps
	 * full-page caching intact for the rest of the site.
	 *
	 * @return void
	 */
	public static function maybe_mark_page_uncacheable(): void {
		if ( self::$marked ) {
			return;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		if ( self::request_contains_download_link() ) {
			self::mark_uncacheable( 'secure-downloads: page renders a download shortcode' );
		}
	}

	/**
	 * Whether the current request renders a personalized download link.
	 *
	 * Detection covers the direct download endpoint and singular content
	 * carrying the [sd_download] shortcode. Themes, page builders and
	 * widgets that inject the shortcode outside post_content can opt in
	 * through the `sd_page_contains_download_link` filter.
	 *
	 * @return bool
	 */
	public static function request_contains_download_link(): bool {
		$contains = false;

		// The download endpoint itself is always personalized.
		if ( isset( $_GET['sd_download'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$contains = true;
		}

		if (
			! $contains &&
			function_exists( 'is_singular' ) &&
			function_exists( 'get_post' ) &&
			function_exists( 'has_shortcode' ) &&
			is_singular()
		) {
			$post = get_post();

			if (
				is_object( $post ) &&
				isset( $post->post_content ) &&
				has_shortcode( (string) $post->post_content, 'sd_download' )
			) {
				$contains = true;
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters whether the current request renders a personalized
			 * download link and must therefore never be cached.
			 *
			 * @param bool $contains Detected value.
			 */
			$contains = (bool) apply_filters(
				'sd_page_contains_download_link',
				$contains
			);
		}

		return $contains;
	}
}
