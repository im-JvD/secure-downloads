<?php
/**
 * Local File Provider.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deliver files from the protected local downloads directory.
 */
class SD_Local_Provider implements SD_Provider_Interface {

	/**
	 * Return capabilities supported by the local file provider.
	 *
	 * @return string[]
	 */
	public function get_capabilities(): array {
		return array(
			SD_Provider_Interface::CAPABILITY_STREAM,
			SD_Provider_Interface::CAPABILITY_METADATA,
			SD_Provider_Interface::CAPABILITY_RANGE,
			SD_Provider_Interface::CAPABILITY_SEEK,
			SD_Provider_Interface::CAPABILITY_LOCAL,
		);
	}

	/**
	 * Resolve and validate a local file path.
	 *
	 * The resolved file must remain inside:
	 *
	 * wp-content/uploads/secure-downloads/
	 *
	 * @param array $file File row.
	 * @return string|false
	 */
	private function get_real_path( array $file ) {
		$path = isset( $file['file_path'] )
			? trim( (string) $file['file_path'] )
			: '';

		if ( '' === $path ) {
			return false;
		}

		/*
		 * A local provider must never accept remote URLs.
		 */
		if ( preg_match( '#^(?:https?:)?//#i', $path ) ) {
			return false;
		}

		$upload_dir = wp_upload_dir();

		if (
			! is_array( $upload_dir ) ||
			empty( $upload_dir['basedir'] )
		) {
			return false;
		}

		$base_directory = trailingslashit(
			(string) $upload_dir['basedir']
		) . 'secure-downloads';

		$base = realpath( $base_directory );

		if ( false === $base || ! is_dir( $base ) ) {
			return false;
		}

		$real_path = realpath( $path );

		if (
			false === $real_path ||
			! is_file( $real_path ) ||
			! is_readable( $real_path )
		) {
			return false;
		}

		$normalized_base = trailingslashit(
			wp_normalize_path( $base )
		);

		$normalized_path = wp_normalize_path( $real_path );

		/*
		 * Prefix comparison must include the trailing slash. This prevents
		 * paths such as:
		 *
		 * /secure-downloads-other/file.pdf
		 *
		 * from being accepted as children of secure-downloads.
		 */
		if ( 0 !== strpos( $normalized_path, $normalized_base ) ) {
			return false;
		}

		return $real_path;
	}

	/**
	 * Validate the file through the local provider.
	 *
	 * @param array $file File row.
	 * @return bool
	 */
	public function validate( array $file ): bool {
		return false !== $this->get_real_path( $file );
	}

	/**
	 * Open the validated file exactly once for streaming.
	 *
	 * @param array $file File row.
	 * @return resource|false
	 */
	public function get_stream( array $file ) {
		$real_path = $this->get_real_path( $file );

		if ( false === $real_path ) {
			return false;
		}

		$stream = @fopen( $real_path, 'rb' );

		if ( false === $stream ) {
			return false;
		}

		return $stream;
	}

	/**
	 * Return the provider metadata contract.
	 *
	 * @param array $file File row.
	 * @return array
	 */
	public function get_metadata( array $file ): array {
		$real_path = $this->get_real_path( $file );

		if ( false === $real_path ) {
			return array();
		}

		$size = @filesize( $real_path );

		if ( false === $size ) {
			return array();
		}

		$file_name = '';

		if (
			isset( $file['file_name'] ) &&
			'' !== trim( (string) $file['file_name'] )
		) {
			$file_name = (string) $file['file_name'];
		} elseif (
			isset( $file['title'] ) &&
			'' !== trim( (string) $file['title'] )
		) {
			$file_name = (string) $file['title'];
		}

		$file_name = sanitize_file_name( $file_name );

		if ( '' === $file_name ) {
			$file_name = 'download';
		}

		$mime_type = isset( $file['mime_type'] )
			? trim( (string) $file['mime_type'] )
			: '';

		/*
		 * Accept only a normal MIME type. Anything unexpected falls back
		 * to the safest generic binary type.
		 */
		if (
			'' === $mime_type ||
			! preg_match(
				'/^[a-z0-9.+-]+\/[a-z0-9.+-]+$/i',
				$mime_type
			)
		) {
			$mime_type = 'application/octet-stream';
		}

		return array(
			'size'      => (int) $size,
			'file_name' => $file_name,
			'mime_type' => $mime_type,
		);
	}
}
