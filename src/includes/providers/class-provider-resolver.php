<?php
/**
 * Provider Resolver.
 *
 * Resolves the provider for one file from its persisted metadata.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Provider_Resolver {

	/**
	 * Canonical default provider for files with no provider value.
	 *
	 * Existing installations may still use "host"; it can remain registered
	 * as a backwards-compatible alias of the local provider.
	 *
	 * @return string
	 */
	public static function get_default_provider_key(): string {
		$provider_key = apply_filters(
			'sd_default_provider_key',
			'local'
		);

		$provider_key = sanitize_key( (string) $provider_key );

		return '' !== $provider_key ? $provider_key : 'local';
	}

	/**
	 * Choose behavior for an explicitly unknown provider.
	 *
	 * Valid values:
	 * - deny: safest default; misconfigured files are never delivered.
	 * - fallback: resolve through the configured fallback provider.
	 *
	 * @return string
	 */
	public static function get_unknown_provider_behavior(): string {
		$behavior = apply_filters(
			'sd_unknown_provider_behavior',
			'deny'
		);

		return 'fallback' === $behavior ? 'fallback' : 'deny';
	}

	/**
	 * Resolve a provider instance for the supplied file metadata.
	 *
	 * @param array $file File row.
	 * @return SD_Provider_Interface|WP_Error
	 */
	public static function resolve( array $file ) {
		$stored_provider = isset( $file['provider'] )
			? sanitize_key( (string) $file['provider'] )
			: '';

		/*
		 * Missing provider is a legacy/default case, not an explicitly
		 * invalid Provider selection.
		 */
		$provider_key = '' !== $stored_provider
			? $stored_provider
			: self::get_default_provider_key();

		$provider = SD_Provider_Registry::get( $provider_key );

		if ( $provider instanceof SD_Provider_Interface ) {
			return $provider;
		}

		/*
		 * Unknown explicitly-selected providers fail closed by default.
		 */
		if (
			'' !== $stored_provider &&
			'fallback' !== self::get_unknown_provider_behavior()
		) {
			return new WP_Error(
				'unknown_provider',
				__( 'The file provider is unavailable.', 'secure-downloads' )
			);
		}

		$fallback_key = self::get_default_provider_key();
		$fallback     = SD_Provider_Registry::get( $fallback_key );

		if ( ! $fallback instanceof SD_Provider_Interface ) {
			return new WP_Error(
				'fallback_provider_unavailable',
				__( 'No fallback download provider is available.', 'secure-downloads' )
			);
		}

		return $fallback;
	}

	/**
	 * Check whether a provider key is currently registered.
	 *
	 * Used by the file-management layer before saving metadata.
	 *
	 * @param string $provider_key Provider identifier.
	 * @return bool
	 */
	public static function is_registered( string $provider_key ): bool {
		$provider_key = sanitize_key( $provider_key );

		return '' !== $provider_key &&
			SD_Provider_Registry::get( $provider_key )
				instanceof SD_Provider_Interface;
	}
}
