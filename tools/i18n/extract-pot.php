<?php
/**
 * Extract translatable strings from the plugin source into a POT file.
 *
 * Standalone extractor (no gettext, no WordPress): scans every PHP file
 * under src/ for
 * the WordPress i18n function signatures used by this codebase (__, _e,
 * esc_html__, esc_attr__, esc_html_e, esc_attr_e, _x, esc_html_x,
 * esc_attr_x, _ex) with the fixed text domain "secure-downloads", collects
 * translators comments and file/line references, and writes a POT file in
 * standard gettext format.
 *
 * Usage: php extract-pot.php <repo-root>
 *
 * The same parsing engine is reused by build-translations.php and by the
 * standalone test suite (tests/test-9.4-i18n-language-files.php) so the
 * committed language files are always validated against the live source.
 *
 * @package secure-downloads
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 'CLI only' );
}

// ----------------------------------------------------------------------------

if ( ! function_exists( 'sd_i18n_repo_root' ) ) {

	/**
	 * Resolve the repository root (parent of this tools/i18n directory).
	 *
	 * @return string
	 */
	function sd_i18n_repo_root(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Read a single configuration value with a safe fallback.
	 *
	 * The value is expected to be defined by src/includes/config.php, which
	 * is loaded (when needed) by sd_i18n_load_config().
	 *
	 * @param string $key     Constant name.
	 * @param string $default Fallback when the constant is undefined.
	 * @return string
	 */
	function sd_i18n_config_value( string $key, string $default ): string {
		return defined( $key ) ? (string) constant( $key ) : $default;
	}

	/**
	 * Load the plugin's single configuration source for build tooling.
	 *
	 * The config file guards on ABSPATH, so define it first when running
	 * outside WordPress (the CLI build toolchain). Callers must invoke this
	 * before reading SD_REPO_* / SD_PLUGIN_* constants.
	 *
	 * @param string $root Repository root.
	 * @return void
	 */
	function sd_i18n_load_config( string $root ): void {
		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', rtrim( $root, '/' ) . '/' );
		}

		require_once rtrim( $root, '/' ) . '/src/includes/config.php';
	}

	/**
	 * Resolve the current plugin version from src/sd-lc.php.
	 *
	 * The SD_VERSION constant is the single runtime source of truth; the
	 * header value is used as a fallback. Preferring the constant keeps the
	 * generated language headers aligned with the running plugin.
	 *
	 * @param string $root Repository root.
	 * @return string
	 */
	function sd_i18n_plugin_version( string $root ): string {
		$file     = rtrim( $root, '/' ) . '/src/sd-lc.php';
		$fallback = '0';

		if ( ! is_readable( $file ) ) {
			return $fallback;
		}

		$src = (string) file_get_contents( $file );

		if ( preg_match( "/define\(\s*['\"]SD_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)/", $src, $m ) ) {
			return $m[1];
		}

		if ( preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $src, $m ) ) {
			return $m[1];
		}

		return $fallback;
	}

	/**
	 * Recursively list PHP source files belonging to the plugin runtime.
	 *
	 * @param string $root Repository root.
	 * @return array Sorted list of relative paths.
	 */
	function sd_i18n_source_files( string $root ): array {
		$base  = rtrim( $root, '/' ) . '/src';
		$files = array();

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( 'php' !== strtolower( (string) $file->getExtension() ) ) {
				continue;
			}

			$files[] = 'src/' . ltrim(
				substr( (string) $file->getPathname(), strlen( $base ) + 1 ),
				'/'
			);
		}

		sort( $files );

		return $files;
	}

	/**
	 * Find the offset of the matching closing parenthesis.
	 *
	 * Tracks single-quoted string literals so parentheses inside string
	 * arguments do not terminate the scan.
	 *
	 * @param string $src   Full source text.
	 * @param int    $start Offset just after the opening parenthesis.
	 * @return int Offset of the matching closing parenthesis.
	 */
	function sd_i18n_matching_paren( string $src, int $start ): int {
		$depth     = 1;
		$in_string = false;
		$len       = strlen( $src );

		for ( $i = $start; $i < $len; $i++ ) {
			$char = $src[ $i ];

			if ( $in_string ) {
				if ( '\\' === $char ) {
					$i++;
					continue;
				}

				if ( "'" === $char ) {
					$in_string = false;
				}

				continue;
			}

			if ( "'" === $char ) {
				$in_string = true;
				continue;
			}

			if ( '(' === $char ) {
				$depth++;
				continue;
			}

			if ( ')' === $char ) {
				$depth--;

				if ( 0 === $depth ) {
					return $i;
				}
			}
		}

		return $len;
	}

	/**
	 * Split an argument list into top-level arguments.
	 *
	 * @param string $args Raw argument list text.
	 * @return array
	 */
	function sd_i18n_split_args( string $args ): array {
		$parts     = array();
		$depth     = 0;
		$in_string = false;
		$current   = '';
		$len       = strlen( $args );

		for ( $i = 0; $i < $len; $i++ ) {
			$char = $args[ $i ];

			if ( $in_string ) {
				$current .= $char;

				if ( '\\' === $char && $i + 1 < $len ) {
					$current .= $args[ $i + 1 ];
					$i++;
					continue;
				}

				if ( "'" === $char ) {
					$in_string = false;
				}

				continue;
			}

			if ( "'" === $char ) {
				$in_string = true;
				$current  .= $char;
				continue;
			}

			if ( '(' === $char ) {
				$depth++;
			} elseif ( ')' === $char ) {
				$depth--;
			}

			if ( ',' === $char && 0 === $depth ) {
				$parts[]  = trim( $current );
				$current  = '';
				continue;
			}

			$current .= $char;
		}

		if ( '' !== trim( $current ) ) {
			$parts[] = trim( $current );
		}

		return $parts;
	}

	/**
	 * Decode a single-quoted PHP string literal (arg form: 'text').
	 *
	 * @param string $expr Argument expression.
	 * @return string|null Decoded string, or null when not a plain literal.
	 */
	function sd_i18n_decode_literal( string $expr ): ?string {
		$expr = trim( $expr );

		if ( strlen( $expr ) < 2 || "'" !== $expr[0] || "'" !== substr( $expr, -1 ) ) {
			return null;
		}

		$body = substr( $expr, 1, -1 );
		$body = str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $body );

		return $body;
	}

	/**
	 * Look backwards from a call offset for a `translators:` comment.
	 *
	 * Accepts both `/* translators: ... *\/` and `// translators: ...`
	 * forms within the few lines directly above the i18n call.
	 *
	 * @param array $lines     File lines.
	 * @param int   $line_no   1-based line number of the i18n call.
	 * @return string|null Comment text, or null.
	 */
	function sd_i18n_translators_comment( array $lines, int $line_no ): ?string {
		for ( $i = $line_no - 2; $i >= 0 && $i >= $line_no - 4; $i-- ) {
			$line = trim( $lines[ $i ] );

			if ( '' === $line ) {
				return null;
			}

			if ( preg_match( '/\/\*\s*translators:\s*(.+?)\s*\*\/\s*$/', $line, $m ) ) {
				return trim( $m[1] );
			}

			if ( preg_match( '/\/\/\s*translators:\s*(.+?)\s*$/', $line, $m ) ) {
				return trim( $m[1] );
			}

			if ( str_ends_with( $line, '*/' ) || str_contains( $line, '/*' ) ) {
				continue;
			}

			if ( ! str_contains( $line, '(' ) && ! str_contains( $line, ';' ) ) {
				continue;
			}

			return null;
		}

		return null;
	}

	/**
	 * Extract every i18n call with the plugin text domain from one file.
	 *
	 * Returns entries keyed by context+msgid:
	 *   [ 'msgid' => string, 'context' => string|null, 'locations' => array,
	 *     'comments' => array ]
	 *
	 * @param string $path Relative source path (used for references).
	 * @param string $src  File contents.
	 * @return array
	 */
	function sd_i18n_extract_file( string $path, string $src ): array {
		$pattern  = '/(?<![a-zA-Z0-9_])(__|_e|_x|_ex|esc_html__|esc_attr__|esc_html_e|esc_attr_e|esc_html_x|esc_attr_x)\s*\(/';
		$with_ctx = array( '_x', '_ex', 'esc_html_x', 'esc_attr_x' );
		$entries  = array();
		$offset   = 0;

		while ( preg_match( $pattern, $src, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$func      = $m[1][0];
			$call_at   = $m[0][1];
			$args_from = $call_at + strlen( $m[0][0] );
			$close_at  = sd_i18n_matching_paren( $src, $args_from );
			$args_raw  = substr( $src, $args_from, $close_at - $args_from );
			$offset    = $close_at > $call_at ? $close_at : $call_at + 1;

			/*
			 * Translators comments are valid both on the line directly
			 * above the call and inside the argument list (directly above
			 * the msgid literal). Strip them from the raw argument text
			 * before splitting so a leading comment never hides the first
			 * string literal, and collect them for the catalogue.
			 */
			$inline_comments = array();

			if ( preg_match_all( '/\/\*\s*translators:\s*(.+?)\s*\*\//s', $args_raw, $cm ) ) {
				foreach ( $cm[1] as $found ) {
					$inline_comments[] = trim( preg_replace( '/\s+/', ' ', $found ) );
				}
			}

			$args = sd_i18n_split_args(
				(string) preg_replace( '#/\*.*?\*/#s', '', $args_raw )
			);

			if ( count( $args ) < 2 ) {
				continue;
			}

			$msgid = sd_i18n_decode_literal( $args[0] );

			if ( null === $msgid || '' === $msgid ) {
				continue;
			}

			$context  = null;
			$dom_pos  = in_array( $func, $with_ctx, true ) ? 2 : 1;
			$domain   = isset( $args[ $dom_pos ] )
				? sd_i18n_decode_literal( $args[ $dom_pos ] )
				: null;

			if ( in_array( $func, $with_ctx, true ) ) {
				$context = isset( $args[1] )
					? sd_i18n_decode_literal( $args[1] )
					: null;
			}

			if ( 'secure-downloads' !== $domain ) {
				continue;
			}

			$line_no = substr_count( $src, "\n", 0, $call_at ) + 1;
			$key     = ( null === $context ? '' : $context . "\x04" ) . $msgid;

			if ( ! isset( $entries[ $key ] ) ) {
				$entries[ $key ] = array(
					'msgid'     => $msgid,
					'context'   => $context,
					'locations' => array(),
					'comments'  => array(),
				);
			}

			$entries[ $key ]['locations'][ $path . ':' . $line_no ] = true;

			$comment = sd_i18n_translators_comment(
				explode( "\n", $src ),
				$line_no
			);

			if ( null !== $comment ) {
				$entries[ $key ]['comments'][ $comment ] = true;
			}

			foreach ( $inline_comments as $inline_comment ) {
				$entries[ $key ]['comments'][ $inline_comment ] = true;
			}
		}

		foreach ( $entries as $key => $entry ) {
			$entries[ $key ]['locations'] = array_keys( $entry['locations'] );
			$entries[ $key ]['comments']  = array_keys( $entry['comments'] );
		}

		return $entries;
	}

	/**
	 * Extract the full message catalogue for the plugin source tree.
	 *
	 * @param string $root Repository root.
	 * @return array Keyed by context+msgid, sorted deterministically.
	 */
	function sd_i18n_extract_all( string $root ): array {
		$all = array();

		foreach ( sd_i18n_source_files( $root ) as $path ) {
			$src = file_get_contents( $root . '/' . $path );

			if ( false === $src ) {
				continue;
			}

			foreach ( sd_i18n_extract_file( $path, $src ) as $key => $entry ) {
				if ( ! isset( $all[ $key ] ) ) {
					$all[ $key ] = $entry;
					continue;
				}

				$all[ $key ]['locations'] = array_values(
					array_unique(
						array_merge(
							$all[ $key ]['locations'],
							$entry['locations']
						)
					)
				);
				$all[ $key ]['comments'] = array_values(
					array_unique(
						array_merge(
							$all[ $key ]['comments'],
							$entry['comments']
						)
					)
				);
			}
		}

		uksort(
			$all,
			static function ( string $a, string $b ): int {
				return strcmp( $a, $b );
			}
		);

		return $all;
	}

	/**
	 * Escape a string for PO/POT output.
	 *
	 * @param string $value Raw string.
	 * @return string
	 */
	function sd_i18n_po_escape( string $value ): string {
		return strtr(
			$value,
			array(
				'\\' => '\\\\',
				'"'  => '\\"',
				"\n" => '\\n',
				"\t" => '\\t',
				"\r" => '\\r',
			)
		);
	}

	/**
	 * Whether a msgid carries printf-style placeholders.
	 *
	 * @param string $msgid Message id.
	 * @return bool
	 */
	function sd_i18n_has_printf( string $msgid ): bool {
		return (bool) preg_match( '/%(\d+\$)?[sdfu]/', $msgid );
	}

	/**
	 * Render the POT file contents.
	 *
	 * @param array  $entries Catalogue from sd_i18n_extract_all().
	 * @param string $version Plugin version for the header.
	 * @return string
	 */
	function sd_i18n_render_pot( array $entries, string $version ): string {
		$year         = gmdate( 'Y' );
		$author       = sd_i18n_config_value( 'SD_PLUGIN_AUTHOR', 'im-JvD' );
		$display_name = sd_i18n_config_value( 'SD_PLUGIN_DISPLAY_NAME', 'SD - Link Creator' );
		$support_url  = 'https://github.com/'
			. sd_i18n_config_value( 'SD_REPO_OWNER', 'im-JvD' )
			. '/'
			. sd_i18n_config_value( 'SD_REPO_SLUG', 'secure-downloads' )
			. '/issues';

		$out  = '# Copyright (C) ' . $year . ' ' . $author . "\n";
		$out .= '# This file is distributed under the same license as the ' . $display_name . " package.\n";
		$out .= 'msgid ""' . "\n" . 'msgstr ""' . "\n";
		$out .= '"Project-Id-Version: ' . $display_name . ' ' . sd_i18n_po_escape( $version ) . '\\n"' . "\n";
		$out .= '"Report-Msgid-Bugs-To: ' . $support_url . '\\n"' . "\n";
		$out .= '"POT-Creation-Date: ' . gmdate( 'Y-m-d H:i:s' ) . '+0000\\n"' . "\n";
		$out .= '"MIME-Version: 1.0\\n"' . "\n";
		$out .= '"Content-Type: text/plain; charset=UTF-8\\n"' . "\n";
		$out .= '"Content-Transfer-Encoding: 8bit\\n"' . "\n";
		$out .= '"X-Generator: secure-downloads tools/i18n\\n"' . "\n";
		$out .= '"X-Domain: secure-downloads\\n"' . "\n";
		$out .= "\n";

		foreach ( $entries as $entry ) {
			foreach ( (array) $entry['comments'] as $comment ) {
				$out .= '#. ' . $comment . "\n";
			}

			$out .= '#: ' . implode( ' ', (array) $entry['locations'] ) . "\n";

			if ( sd_i18n_has_printf( $entry['msgid'] ) ) {
				$out .= "#, php-format\n";
			}

			if ( null !== $entry['context'] ) {
				$out .= 'msgctxt "' . sd_i18n_po_escape( $entry['context'] ) . '"' . "\n";
			}

			$out .= 'msgid "' . sd_i18n_po_escape( $entry['msgid'] ) . '"' . "\n";
			$out .= 'msgstr ""' . "\n\n";
		}

		return $out;
	}
}

// ----------------------------------------------------------------------------
// CLI entry point.
// ----------------------------------------------------------------------------

if ( realpath( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) === __FILE__ ) {
	$root    = $argv[1] ?? sd_i18n_repo_root();
	$entries = sd_i18n_extract_all( $root );
	sd_i18n_load_config( $root );
	$version = sd_i18n_plugin_version( $root );

	$target = rtrim( (string) $root, '/' ) . '/src/languages/secure-downloads.pot';

	file_put_contents( $target, sd_i18n_render_pot( $entries, $version ) );

	printf(
		"Wrote %s with %d entries.\n",
		$target,
		count( $entries )
	);
}
