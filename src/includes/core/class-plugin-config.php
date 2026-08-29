<?php
/**
 * Runtime configuration accessor for the plugin's public identity.
 *
 * Composes the repository, documentation, support and update-manifest URLs from
 * the constants in includes/config.php and exposes them through filters so a
 * site (or a fork) can override any single value without editing source.
 *
 * @package secure-downloads
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../config.php';

class SD_Plugin_Config {

	public static function repo_owner(): string {
		return defined( 'SD_REPO_OWNER' ) ? (string) SD_REPO_OWNER : 'im-JvD';
	}

	public static function repo_slug(): string {
		return defined( 'SD_REPO_SLUG' ) ? (string) SD_REPO_SLUG : 'secure-downloads';
	}

	public static function home_url(): string {
		return defined( 'SD_PLUGIN_HOME_URL' ) ? (string) SD_PLUGIN_HOME_URL : 'https://WpGit.ir/';
	}

	public static function author(): string {
		return defined( 'SD_PLUGIN_AUTHOR' ) ? (string) SD_PLUGIN_AUTHOR : 'im-JvD';
	}

	public static function author_url(): string {
		return defined( 'SD_PLUGIN_AUTHOR_URL' ) ? (string) SD_PLUGIN_AUTHOR_URL : 'https://mohamadjavadkarimi.ir/';
	}

	public static function display_name(): string {
		return defined( 'SD_PLUGIN_DISPLAY_NAME' ) ? (string) SD_PLUGIN_DISPLAY_NAME : 'SD - Link Creator';
	}

	/**
	 * Official GitHub repository URL.
	 */
	public static function repo_url(): string {
		$url = 'https://github.com/' . self::repo_owner() . '/' . self::repo_slug();
		return function_exists( 'apply_filters' ) ? (string) apply_filters( 'sd_plugin_repo_url', $url ) : $url;
	}

	/**
	 * Base URL of the public documentation tree (per-language branch appended).
	 */
	public static function docs_base_url(): string {
		$url = self::repo_url() . '/blob/main/docs/';
		return function_exists( 'apply_filters' ) ? (string) apply_filters( 'sd_plugin_docs_base_url', $url ) : $url;
	}

	/**
	 * Support/issues URL.
	 */
	public static function support_url(): string {
		$url = self::repo_url() . '/issues';
		return function_exists( 'apply_filters' ) ? (string) apply_filters( 'sd_plugin_support_url', $url ) : $url;
	}

	/**
	 * Remote update manifest (version + changelog + package URL).
	 */
	public static function update_manifest_url(): string {
		$url = self::repo_url() . '/releases/latest/download/update.json';
		return function_exists( 'apply_filters' ) ? (string) apply_filters( 'sd_plugin_update_manifest_url', $url ) : $url;
	}

	/**
	 * User-Agent used for outbound remote-provider requests.
	 */
	public static function user_agent(): string {
		$version = defined( 'SD_VERSION' ) ? (string) SD_VERSION : '0';
		$ua      = 'SecureDownloads/' . $version . ' (+' . self::home_url() . ')';
		return function_exists( 'apply_filters' ) ? (string) apply_filters( 'sd_plugin_user_agent', $ua ) : $ua;
	}
}
