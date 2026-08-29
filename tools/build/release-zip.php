<?php
/**
 * Build the distributable WordPress plugin ZIP from the runtime source.
 *
 * The plugin package is assembled from the contents of src/ (the runtime
 * source) together with the distribution-required readme.txt and LICENSE at
 * the package root. Development artifacts (docs/, tests/, tools/, composer.json)
 * are never included.
 *
 * The ZIP's top-level directory is `sd-lc`, so installing the archive drops a
 * correctly named plugin folder into wp-content/plugins/. The repository keeps
 * the folder as `src/`; only the packaged ZIP renames it.
 *
 * The build is exposed as sd_release_build() so the regression suite can
 * exercise it directly; running this file as a CLI script performs a build.
 *
 * Usage: php release-zip.php <repo-root> [output-file] [tag]
 *
 *   <repo-root>   Path to the repository root (defaults to the parent of this
 *                 tools/build directory).
 *   [output-file] Destination .zip path. Defaults to <repo-root>/dist/sd-lc.zip.
 *   [tag]         Release tag (e.g. v1.0.0). When provided alongside the zip,
 *                 an update.json manifest is written next to it.
 *
 * @package secure-downloads
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 'CLI only' );
}

if ( ! class_exists( 'ZipArchive' ) ) {
	if ( realpath( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) === __FILE__ ) {
		fwrite( STDERR, "ERROR: ZipArchive is required to build the release ZIP.\n" );
		exit( 1 );
	}
}

/**
 * Build the release package.
 *
 * @param string $root     Repository root.
 * @param string $out_file Destination .zip path (empty => root/dist/sd-lc.zip).
 * @param string $tag      Optional release tag to also emit update.json.
 * @return array{zip:string,count:int,manifest:?string}
 */
function sd_release_build( string $root, string $out_file = '', string $tag = '' ): array {
	$root = rtrim( $root, '/' );

	$main_file = $root . '/src/sd-lc.php';

	if ( '' === $out_file ) {
		$out_file = $root . '/dist/sd-lc.zip';
	}

	if ( ! is_file( $main_file ) ) {
		throw new RuntimeException( 'source not found at ' . $main_file );
	}

	$out_dir = dirname( $out_file );

	if ( ! is_dir( $out_dir ) && ! mkdir( $out_dir, 0777, true ) ) {
		throw new RuntimeException( 'cannot create output directory ' . $out_dir );
	}

	$staging = sys_get_temp_dir() . '/sd-lc-' . uniqid( '', true );
	$plugin  = $staging . '/sd-lc';

	mkdir( $plugin, 0777, true );

	// Stage the runtime source.
	sd_release_copy_tree( $root . '/src', $plugin );

	// Distribution-required files live at the package root.
	foreach ( array( 'readme.txt', 'LICENSE' ) as $dist_file ) {
		$from = $root . '/' . $dist_file;

		if ( is_file( $from ) ) {
			copy( $from, $plugin . '/' . $dist_file );
		}
	}

	// Build the archive where the top-level folder is `sd-lc/`.
	$zip = new ZipArchive();
	$zip_result = $zip->open( $out_file, ZipArchive::CREATE | ZipArchive::OVERWRITE );

	if ( true !== $zip_result ) {
		throw new RuntimeException( 'cannot open output ZIP (' . $out_file . ') code=' . $zip_result );
	}

	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $plugin, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::LEAVES_ONLY
	);

	$count = 0;

	foreach ( $files as $file ) {
		if ( ! $file->isFile() ) {
			continue;
		}

		$local_path = 'sd-lc/' . substr( $file->getPathname(), strlen( $plugin ) + 1 );
		$zip->addFile( $file->getPathname(), $local_path );
		$count++;
	}

	$closed = $zip->close();

	sd_release_remove_tree( $staging );

	if ( ! $closed || ! is_file( $out_file ) ) {
		throw new RuntimeException( 'failed to finalize ' . $out_file );
	}

	$manifest_file = null;

	// When a release tag is provided, also emit the update manifest consumed by
	// the plugin's dashboard updater (releases/latest/download/update.json).
	if ( '' !== $tag ) {
		$version    = sd_release_plugin_version( $main_file );
		$changelog  = sd_release_changelog( $root . '/CHANGELOG.md', $version );
		$owner      = sd_release_config( $root, 'SD_REPO_OWNER', 'im-JvD' );
		$slug       = sd_release_config( $root, 'SD_REPO_SLUG', 'secure-downloads' );

		$manifest = array(
			'version'       => $version,
			'download_url'  => 'https://github.com/' . $owner . '/' . $slug . '/releases/download/' . $tag . '/sd-lc.zip',
			'changelog'     => $changelog,
			'tested'        => '7.1',
			'requires'      => '6.0',
			'requires_php'  => '8.2',
		);

		$manifest_file = $out_dir . '/update.json';

		if ( false === file_put_contents( $manifest_file, sd_release_json( $manifest ) ) ) {
			throw new RuntimeException( 'cannot write ' . $manifest_file );
		}
	}

	return array(
		'zip'      => $out_file,
		'count'    => $count,
		'manifest' => $manifest_file,
	);
}

/**
 * Recursively copy a directory tree.
 */
function sd_release_copy_tree( string $src, string $dst ): void {
	if ( ! is_dir( $src ) ) {
		return;
	}

	$items = scandir( $src );

	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}

		$from = $src . '/' . $item;
		$to   = $dst . '/' . $item;

		if ( is_dir( $from ) ) {
			mkdir( $to, 0777, true );
			sd_release_copy_tree( $from, $to );
		} else {
			copy( $from, $to );
		}
	}
}

/**
 * Recursively remove a directory tree.
 */
function sd_release_remove_tree( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}

	foreach ( new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	) as $item ) {
		$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
	}

	rmdir( $dir );
}

/**
 * Read the plugin version from the main plugin file.
 */
function sd_release_plugin_version( string $main_file ): string {
	$src = (string) file_get_contents( $main_file );

	if ( preg_match( "/define\(\s*['\"]SD_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)/", $src, $m ) ) {
		return $m[1];
	}

	if ( preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $src, $m ) ) {
		return $m[1];
	}

	return '0';
}

/**
 * Read a configuration constant from the plugin config file.
 */
function sd_release_config( string $root, string $key, string $default ): string {
	$config = $root . '/src/includes/config.php';

	if ( is_readable( $config ) ) {
		$src = (string) file_get_contents( $config );

		if ( preg_match( '/define\(\s*[\'"]' . preg_quote( $key, '/' ) . '[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/', $src, $m ) ) {
			return $m[1];
		}
	}

	return $default;
}

/**
 * Extract the changelog bullet list for a given version from CHANGELOG.md.
 */
function sd_release_changelog( string $changelog_file, string $version ): string {
	if ( ! is_readable( $changelog_file ) ) {
		return 'See the CHANGELOG for details.';
	}

	$text   = (string) file_get_contents( $changelog_file );
	$lines  = preg_split( '/\r?\n/', $text );
	$in     = false;
	$out    = array();

	foreach ( $lines as $line ) {
		if ( preg_match( '/^##\s*\[(\S+)\]/', $line, $m ) ) {
			$in = ( $m[1] === $version );
			continue;
		}

		if ( $in && preg_match( '/^##\s*\[/', $line ) ) {
			break;
		}

		if ( $in && '' !== trim( $line ) ) {
			$out[] = trim( $line );
		}
	}

	return '' !== implode( "\n", $out ) ? implode( "\n", $out ) : 'See the CHANGELOG for details.';
}

/**
 * Minimal JSON encoder.
 */
function sd_release_json( array $data ): string {
	return (string) json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
}

// ----------------------------------------------------------------------------
// CLI entry point.
// ----------------------------------------------------------------------------
if ( realpath( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) === __FILE__ ) {
	$root = $argv[1] ?? dirname( __DIR__, 2 );

	try {
		$result = sd_release_build( $root, $argv[2] ?? '', $argv[3] ?? '' );

		if ( null !== $result['manifest'] ) {
			printf( "Wrote update manifest: %s\n", $result['manifest'] );
		}

		printf(
			"Built %s with %d files (package top-level folder: sd-lc/).\n",
			$result['zip'],
			$result['count']
		);
	} catch ( RuntimeException $e ) {
		fwrite( STDERR, 'ERROR: ' . $e->getMessage() . "\n" );
		exit( 1 );
	}
}
