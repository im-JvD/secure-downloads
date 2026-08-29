<?php
/**
 * In-dashboard update checker for the plugin.
 *
 * Checks the configured remote update manifest (see SD_Plugin_Config) against
 * the installed version and, when a newer release exists, feeds the standard
 * WordPress update API and shows a notice in the admin. Every network call is
 * bounded, validated, cached and fail-safe: an error, timeout or malformed
 * response never disrupts downloads or the admin UI.
 *
 * @package secure-downloads
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../core/class-plugin-config.php';

class SD_Update_Checker {

	const TRANSIENT_KEY = 'sd_update_check_manifest';

	private static $manifest = null;
	private static $loaded   = false;

	/**
	 * Hook the update API filters and the admin notice.
	 */
	public static function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'filter_update_transient' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'filter_plugin_information' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_notice' ) );
	}

	/**
	 * Cache TTL in seconds (6 hours) so a page load never triggers a network
	 * request more than once per window.
	 */
	public static function cache_ttl(): int {
		return 6 * 3600;
	}

	/**
	 * Read the (possibly cached) valid manifest.
	 *
	 * @return array|null Holds version/download_url/changelog plus the
	 *                    tested/requires/requires_php compatibility fields,
	 *                    or null.
	 */
	public static function manifest(): ?array {
		if ( self::$loaded ) {
			return self::$manifest;
		}

		$cached = function_exists( 'get_transient' ) ? get_transient( self::TRANSIENT_KEY ) : null;

		if ( is_array( $cached ) ) {
			self::$manifest = $cached;
			self::$loaded   = true;
			return $cached;
		}

		$fetched = self::fetch_manifest();

		self::$manifest = $fetched;
		self::$loaded   = true;

		if ( is_array( $fetched ) && function_exists( 'set_transient' ) ) {
			set_transient( self::TRANSIENT_KEY, $fetched, self::cache_ttl() );
		}

		return $fetched;
	}

	/**
	 * Fetch and validate the manifest from the official update source.
	 *
	 * Fail-closed: any transport error, non-200 response, invalid JSON or
	 * missing/oversized field yields null and never throws.
	 *
	 * @return array|null
	 */
	public static function fetch_manifest(): ?array {
		$url = SD_Plugin_Config::update_manifest_url();

		if ( '' === $url ) {
			return null;
		}

		$response = function_exists( 'wp_remote_get' )
			? wp_remote_get(
				$url,
				array(
					'timeout'     => 15,
					'redirection' => 5,
					'sslverify'   => true,
					'user-agent'  => SD_Plugin_Config::user_agent(),
				)
			)
			: null;

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return null;
		}

		if ( ! is_array( $response ) ) {
			return null;
		}

		$code = isset( $response['response']['code'] )
			? (int) $response['response']['code']
			: ( function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0 );

		if ( 200 !== $code ) {
			return null;
		}

		$body = isset( $response['body'] )
			? (string) $response['body']
			: ( function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $response ) : '' );

		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return null;
		}

		$version  = isset( $data['version'] ) ? (string) $data['version'] : '';
		$download = isset( $data['download_url'] ) ? (string) $data['download_url'] : '';

		if ( '' === $version || '' === $download ) {
			return null;
		}

		if ( ! preg_match( '/^\d+\.\d+\.\d+/', $version ) ) {
			return null;
		}

		if ( ! filter_var( $download, FILTER_VALIDATE_URL ) ) {
			return null;
		}

		return array(
			'version'      => $version,
			'download_url' => $download,
			'changelog'    => isset( $data['changelog'] ) && is_string( $data['changelog'] ) ? $data['changelog'] : '',
			'tested'       => isset( $data['tested'] ) && is_string( $data['tested'] ) ? $data['tested'] : '7.1',
			'requires'     => isset( $data['requires'] ) && is_string( $data['requires'] ) ? $data['requires'] : '6.0',
			'requires_php' => isset( $data['requires_php'] ) && is_string( $data['requires_php'] ) ? $data['requires_php'] : '8.2',
		);
	}

	/**
	 * Return the update payload only when a newer version is available.
	 *
	 * @return array|null
	 */
	public static function update_data(): ?array {
		$manifest = self::manifest();

		if ( null === $manifest ) {
			return null;
		}

		$current = defined( 'SD_VERSION' ) ? (string) SD_VERSION : '0';

		if ( version_compare( $manifest['version'], $current, '<=' ) ) {
			return null;
		}

		return $manifest;
	}

	/**
	 * WordPress update-transient filter. Fail-safe: on any unavailability the
	 * transient is returned unchanged and nothing is thrown.
	 *
	 * @param mixed $transient
	 * @return mixed
	 */
	public static function filter_update_transient( $transient ) {
		if ( ! is_object( $transient ) || ! property_exists( $transient, 'response' ) ) {
			return $transient;
		}

		$update = self::update_data();

		if ( null === $update ) {
			return $transient;
		}

		$plugin_basename = defined( 'SD_PLUGIN_BASENAME' ) ? (string) SD_PLUGIN_BASENAME : 'sd-lc/sd-lc.php';

		$transient->response[ $plugin_basename ] = (object) array(
			'slug'          => 'sd-lc',
			'plugin'        => $plugin_basename,
			'new_version'   => $update['version'],
			'package'       => $update['download_url'],
			'url'           => SD_Plugin_Config::support_url(),
			'tested'        => $update['tested'] ?? '7.1',
			'requires'      => $update['requires'] ?? '6.0',
			'requires_php'  => $update['requires_php'] ?? '8.2',
			'icons'         => array(),
		);

		return $transient;
	}

	/**
	 * Plugin-information API used by the WordPress update UI.
	 *
	 * @param mixed  $false
	 * @param string $action
	 * @param mixed  $args
	 * @return mixed
	 */
	public static function filter_plugin_information( $false, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $false;
		}

		$slug = is_object( $args )
			? ( isset( $args->slug ) ? (string) $args->slug : '' )
			: ( is_array( $args ) && isset( $args['slug'] ) ? (string) $args['slug'] : '' );

		if ( 'sd-lc' !== $slug ) {
			return $false;
		}

		$update = self::update_data();

		if ( null === $update ) {
			return $false;
		}

		$info           = new stdClass();
		$info->slug     = 'sd-lc';
		$info->name     = SD_Plugin_Config::display_name();
		$info->version  = $update['version'];
		$info->new_version = $update['version'];
		$info->download_link = $update['download_url'];
		$info->homepage = SD_Plugin_Config::home_url();
		$info->author   = SD_Plugin_Config::author();
		$info->requires = '6.0';
		$info->tested   = '7.1';
		$info->requires_php = '8.2';
		$info->sections = array(
			'description' => SD_Plugin_Config::display_name(),
			'changelog'   => nl2br( $update['changelog'] ),
		);

		return $info;
	}

	/**
	 * Render the admin notice when an update is available.
	 */
	public static function render_admin_notice(): void {
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$base   = is_object( $screen ) && isset( $screen->base ) ? (string) $screen->base : '';

		$plugin_screens = array(
			'toplevel_page_secure-downloads',
			'secure-downloads_page_secure-downloads-files',
			'secure-downloads_page_secure-downloads-settings',
		);

		if ( 'plugins' !== $base && ! in_array( $base, $plugin_screens, true ) ) {
			return;
		}

		$update = self::update_data();

		if ( null === $update ) {
			return;
		}

		$version = esc_html( $update['version'] );
		$url     = esc_url( $update['download_url'] );

		/* translators: %s: new plugin version that is available. */
		$message    = esc_html__( 'نسخه جدید %s در دسترس است.', 'secure-downloads' );
		$link_label = esc_html__( 'بروزرسانی', 'secure-downloads' );

		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo sprintf( $message, $version );
		echo ' <a href="' . $url . '">' . $link_label . '</a>';
		echo '</p></div>';
	}
}
