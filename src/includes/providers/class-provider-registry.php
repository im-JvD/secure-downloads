<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SD_Provider_Registry {
    private static $providers = array();

    public static function register( string $name, SD_Provider_Interface $provider ): void {
        self::$providers[ sanitize_key( $name ) ] = $provider;
    }

    public static function get( string $name ) {
        $name = sanitize_key( $name );
        return isset( self::$providers[ $name ] ) ? self::$providers[ $name ] : null;
    }

	/**
	 * Return safe descriptors for all registered providers.
	 *
	 * Aliases registered to the same provider instance are represented by the
	 * first registered key only, making "host" an alias of "local" without
	 * creating a duplicate user-facing entry.
	 *
	 * @return array<int, array{key:string,label:string,capabilities:string[]}>
	 */
	public static function get_provider_descriptors(): array {
		$descriptors = array();
		$seen       = array();

		foreach ( self::$providers as $key => $provider ) {
			if ( ! $provider instanceof SD_Provider_Interface ) {
				continue;
			}

			foreach ( $seen as $seen_provider ) {
				if ( $seen_provider === $provider ) {
					continue 2;
				}
			}

			$seen[] = $provider;
			$key    = sanitize_key( (string) $key );

			if ( '' === $key ) {
				continue;
			}

			$descriptors[] = array(
				'key'          => $key,
				'label'        => self::get_display_label( $key ),
				'capabilities' => self::get_capabilities( $provider ),
			);
		}

		usort(
			$descriptors,
			static function ( array $left, array $right ): int {
				return strcmp( $left['key'], $right['key'] );
			}
		);

		return $descriptors;
	}

	/**
	 * Build a static, safe display label from a canonical provider key.
	 *
	 * @param string $key Canonical provider key.
	 * @return string
	 */
	private static function get_display_label( string $key ): string {
		$label = str_replace(
			array( '-', '_' ),
			' ',
			$key
		);

		return ucwords( $label );
	}

	/**
	 * Return optional capabilities for a provider.
	 *
	 * Legacy providers without get_capabilities() resolve to an empty set.
	 *
	 * @param SD_Provider_Interface $provider Provider instance.
	 * @return string[]
	 */
	public static function get_capabilities( SD_Provider_Interface $provider ): array {
		if ( ! method_exists( $provider, 'get_capabilities' ) ) {
			return array();
		}

		$capabilities = $provider->get_capabilities();

		if ( ! is_array( $capabilities ) ) {
			return array();
		}

		$allowed = array(
			SD_Provider_Interface::CAPABILITY_STREAM,
			SD_Provider_Interface::CAPABILITY_METADATA,
			SD_Provider_Interface::CAPABILITY_RANGE,
			SD_Provider_Interface::CAPABILITY_SEEK,
			SD_Provider_Interface::CAPABILITY_LOCAL,
			SD_Provider_Interface::CAPABILITY_REMOTE,
		);

		return array_values(
			array_unique(
				array_intersect(
					array_map(
						'sanitize_key',
						array_filter(
							$capabilities,
							'is_string'
						)
					),
					$allowed
				)
			)
		);
	}
}
