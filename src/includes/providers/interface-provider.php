<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface SD_Provider_Interface {

	public const CAPABILITY_STREAM   = 'stream';
	public const CAPABILITY_METADATA = 'metadata';
	public const CAPABILITY_RANGE    = 'range';
	public const CAPABILITY_SEEK     = 'seek';
	public const CAPABILITY_LOCAL    = 'local';
	public const CAPABILITY_REMOTE   = 'remote';

	public function validate( array $file ): bool;

	/**
	 * @return resource|false
	 */
	public function get_stream( array $file );

	public function get_metadata( array $file ): array;

	/**
	 * Optional method. Legacy providers may omit it.
	 *
	 * Consumers must use method_exists() before calling it.
	 *
	 * @return string[]
	 */
	// public function get_capabilities(): array;

	/**
	 * Optional method. Providers that can stream directly to the
	 * PHP output buffer (e.g. progressive remote streaming) should
	 * implement it. When present, the handler will call it instead
	 * of get_stream() so the response starts immediately.
	 *
	 * The method is responsible for sending all response headers
	 * (Content-Type, Content-Disposition, Content-Length, etc.)
	 * and for echoing the body. It must return true on success and
	 * false on failure.
	 *
	 * Consumers must use method_exists() before calling it.
	 *
	 * @param array $file         File row.
	 * @param array $metadata     Output of get_metadata() for this file.
	 * @param array $policy       Policy snapshot for the active token.
	 * @return bool
	 */
	// public function stream_to_output( array $file, array $metadata, array $policy ): bool;
}
