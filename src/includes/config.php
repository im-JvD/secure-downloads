<?php
/**
 * Single source of truth for the plugin's public identity and the official
 * release/update endpoints.
 *
 * Changing the repository owner/slug, the author, or the plugin homepage is a
 * one-file migration: edit the constants below and every derived URL in the
 * plugin (documentation links, support link, update manifest, user-agent)
 * follows automatically. The runtime wrapper SD_Plugin_Config composes the
 * URLs and exposes a filter for site-level overrides.
 *
 * @package secure-downloads
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SD_REPO_OWNER', 'im-JvD' );
define( 'SD_REPO_SLUG', 'secure-downloads' );
define( 'SD_PLUGIN_HOME_URL', 'https://github.com/im-JvD/secure-downloads' );
define( 'SD_PLUGIN_AUTHOR', 'im-JvD' );
define( 'SD_PLUGIN_AUTHOR_URL', 'https://mohamadjavadkarimi.ir/' );
define( 'SD_PLUGIN_DISPLAY_NAME', 'SD - Link Creator' );
define( 'SD_UPDATE_MANIFEST_URL', 'https://github.com/im-JvD/secure-downloads/releases/latest/download/update.json' );
