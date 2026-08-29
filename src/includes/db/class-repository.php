<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repository layer for Secure Downloads.
 */
class SD_Repository {

	/**
	 * @var wpdb
	 */
	protected $wpdb;

	/**
	 * @var string
	 */
	protected $files_table;

	/**
	 * @var string
	 */
	protected $tokens_table;

	/**
	 * @var string
	 */
	protected $logs_table;

	/**
	 * @var string
	 */
	protected $profiles_table;

	/**
	 * @var string[]
	 */
	protected $allowed_file_statuses = array( 'active', 'inactive' );


	public function __construct() {
		global $wpdb;

		$this->wpdb         = $wpdb;
		$this->files_table  = $wpdb->prefix . 'sd_files';
		$this->tokens_table = $wpdb->prefix . 'sd_tokens';
		$this->logs_table   = $wpdb->prefix . 'sd_logs';
		$this->profiles_table = $wpdb->prefix . 'sd_provider_profiles';
	}

	public function get_files_table(): string {
		return $this->files_table;
	}

	public function get_tokens_table(): string {
		return $this->tokens_table;
	}

	public function get_logs_table(): string {
		return $this->logs_table;
	}

	/**
	 * Insert a file.
	 *
	 * @param array $data File data.
	 * @return int|false
	 */
	public function insert_file( array $data ) {
		$file_data = wp_parse_args(
			$data,
			array(
				'title'             => '',
				'file_path'         => '',
				'provider'          => '',
				'profile_id'        => null,
				'object_key'        => '',
				'shortcode_display' => 'default',
				'file_size'         => 0,
				'mime_type'         => '',
				'status'            => 'active',
				'created_at'        => current_time( 'mysql', true ),
				'updated_at'        => current_time( 'mysql', true ),
			)
		);

		$file_data['title']             = sanitize_text_field( $file_data['title'] );
		$file_data['file_path']         = (string) $file_data['file_path'];
		$file_data['provider']          = $this->normalize_provider( $file_data['provider'] );
		$file_data['profile_id']        = $this->normalize_profile_id( $file_data['profile_id'] );
		$file_data['object_key']        = $this->normalize_object_key( $file_data['object_key'] );
		$file_data['shortcode_display'] = $this->normalize_shortcode_display_mode( $file_data['shortcode_display'] );
		$file_data['file_size']         = max( 0, absint( $file_data['file_size'] ) );
		$file_data['mime_type']         = sanitize_text_field( $file_data['mime_type'] );
		$file_data['status']            = $this->normalize_file_status( $file_data['status'] );
		$file_data['created_at']        = sanitize_text_field( $file_data['created_at'] );
		$file_data['updated_at']        = sanitize_text_field( $file_data['updated_at'] );

		if ( '' === $file_data['title'] ) {
			return false;
		}

		$is_local_provider = in_array(
			$file_data['provider'],
			array( 'local', 'host' ),
			true
		);

		/*
		 * Local records always need a real local file path. Remote-like
		 * records (download_host and future remote providers) are identified
		 * by a provider-scoped object key instead of a local path.
		 */
		if ( $is_local_provider && '' === $file_data['file_path'] ) {
			return false;
		}

		if ( ! $is_local_provider && '' === $file_data['object_key'] ) {
			return false;
		}

		$insert_fields = array(
			'title',
			'file_path',
			'provider',
			'file_size',
			'mime_type',
			'status',
			'created_at',
			'updated_at',
		);
		$insert_formats = array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' );

		if ( null !== $file_data['profile_id'] ) {
			$insert_fields[]  = 'profile_id';
			$insert_formats[] = '%d';
		}

		if ( '' !== $file_data['object_key'] ) {
			$insert_fields[]  = 'object_key';
			$insert_formats[] = '%s';
		}

		$insert_fields[]  = 'shortcode_display';
		$insert_formats[] = '%s';

		$insert_values = array();

		foreach ( $insert_fields as $field ) {
			$insert_values[] = $file_data[ $field ];
		}

		$placeholders = implode( ', ', $insert_formats );
		$columns      = '`' . implode( '`, `', $insert_fields ) . '`';
		$inserted     = $this->wpdb->query(
			$this->wpdb->prepare(
				"INSERT INTO {$this->files_table} ({$columns}) VALUES ({$placeholders})",
				$insert_values
			)
		);

		return false === $inserted ? false : (int) $this->wpdb->insert_id;
	}

	/**
	 * Update a file.
	 *
	 * @param int   $file_id File ID.
	 * @param array $data    Fields to update.
	 * @return bool
	 */
	public function update_file( $file_id, array $data ): bool {
		$file_id = absint( $file_id );

		if ( $file_id <= 0 ) {
			return false;
		}

		$allowed_fields = array(
			'title'             => '%s',
			'file_path'         => '%s',
			'provider'          => '%s',
			'profile_id'        => '%d',
			'object_key'        => '%s',
			'shortcode_display' => '%s',
			'file_size'         => '%d',
			'mime_type'         => '%s',
			'status'            => '%s',
		);

		$update_data = array();
		$formats     = array();

		foreach ( $allowed_fields as $field => $format ) {
			if ( ! array_key_exists( $field, $data ) ) {
				continue;
			}

			$value = $data[ $field ];

			switch ( $field ) {
				case 'title':
					$value = sanitize_text_field( $value );
					break;

				case 'file_path':
					$value = (string) $value;
					break;

				case 'provider':
					$value = $this->normalize_provider( $value );
					break;

				case 'profile_id':
					$value = $this->normalize_profile_id( $value );
					break;

				case 'object_key':
					$value = $this->normalize_object_key( $value );
					break;

				case 'shortcode_display':
					$value = $this->normalize_shortcode_display_mode( $value );
					break;

				case 'file_size':
					$value = max( 0, absint( $value ) );
					break;

				case 'mime_type':
					$value = sanitize_text_field( $value );
					break;

				case 'status':
					$value = $this->normalize_file_status( $value );
					break;
			}

			$update_data[ $field ] = $value;
			$formats[]             = $format;
		}

		if ( empty( $update_data ) ) {
			return false;
		}

		$update_data['updated_at'] = current_time( 'mysql', true );
		$formats[]                 = '%s';

		$result = $this->wpdb->update(
			$this->files_table,
			$update_data,
			array( 'id' => $file_id ),
			$formats,
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get a file by its provider-scoped object identity.
	 *
	 * @param string $provider   Provider key.
	 * @param string $object_key Opaque provider resource key.
	 * @param int    $profile_id Optional profile identifier.
	 * @return array|null
	 */
	public function get_file_by_object_key(
		string $provider,
		string $object_key,
		int $profile_id = 0
	) {
		$provider   = $this->normalize_provider( $provider );
		$object_key = $this->normalize_object_key( $object_key );

		if ( '' === $provider || '' === $object_key ) {
			return null;
		}

		$sql    = "SELECT * FROM {$this->files_table} WHERE provider = %s AND object_key = %s";
		$params = array( $provider, $object_key );

		if ( $profile_id > 0 ) {
			$sql     .= ' AND profile_id = %d';
			$params[] = $profile_id;
		}

		$sql .= ' ORDER BY id ASC LIMIT 1';

		$row = $this->wpdb->get_row(
			$this->wpdb->prepare( $sql, $params ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Insert a new provider profile.
	 *
	 * @param array $data Profile data.
	 * @return int|false The ID of the inserted profile, or false on failure.
	 */
	public function insert_provider_profile( array $data ) {
		return $this->save_profile( $data, 0 );
	}

	/**
	 * Update an existing provider profile.
	 *
	 * @param int   $profile_id The profile ID.
	 * @param array $data       The data to update.
	 * @return bool True on success, false on failure.
	 */
	public function update_provider_profile( int $profile_id, array $data ): bool {
		return (bool) $this->save_profile( $data, $profile_id );
	}

	/**
	 * Get a provider profile by ID.
	 *
	 * @param int $profile_id Profile ID.
	 * @return array|null Profile data as associative array, or null if not found.
	 */
	public function get_provider_profile( int $profile_id ): ?array {
		return $this->get_profile_by_id( $profile_id );
	}

	/**
	 * Get a provider profile by its unique key.
	 *
	 * @param string $profile_key The unique profile key.
	 * @return array|null Profile data, or null if not found.
	 */
	public function get_provider_profile_by_key( string $profile_key ): ?array {
		return $this->get_profile_by_key( $profile_key );
	}

	/**
	 * List all provider profiles with optional filters.
	 *
	 * @param array $args Query arguments.
	 * @return array List of profiles.
	 */
	public function get_provider_profiles( array $args = array() ): array {
		$args = array_merge(
			array(
				'provider' => '',
				'status'   => 'active',
				'orderby'  => 'id',
				'order'    => 'ASC',
				'limit'    => 100,
				'offset'   => 0,
			),
			$args
		);

		$allowed_orderby = array( 'id', 'profile_key', 'provider', 'name', 'created_at' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'id';
		$order           = 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC';
		$limit           = max( 1, min( 1000, absint( $args['limit'] ) ) );
		$offset          = max( 0, absint( $args['offset'] ) );

		$where  = array( '1=1' );
		$params = array();

		$provider_values = $this->get_profile_provider_query_values( (string) $args['provider'] );

		if ( ! empty( $provider_values ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $provider_values ), '%s' ) );
			$where[]      = "provider IN ({$placeholders})";
			$params       = array_merge( $params, $provider_values );
		}

		if ( '' !== (string) $args['status'] ) {
			$status = sanitize_key( (string) $args['status'] );
			if ( in_array( $status, array( 'active', 'inactive' ), true ) ) {
				$where[]  = 'status = %s';
				$params[] = $status;
			}
		}

		$sql      = "SELECT * FROM {$this->profiles_table} WHERE " . implode( ' AND ', $where );
		$sql     .= " ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$params[] = $limit;
		$params[] = $offset;

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare( $sql, $params ),
			ARRAY_A
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Delete a provider profile.
	 * Note: This should ideally check for dependent files first.
	 *
	 * @param int $profile_id Profile ID.
	 * @return bool True on success.
	 */
	public function delete_provider_profile( int $profile_id ): bool {
		return $this->delete_profile( $profile_id );
	}

	/**
	 * Get files associated with a connection profile.
	 *
	 * @param int $profile_id Profile identifier.
	 * @return array
	 */
	public function get_files_by_profile( int $profile_id ): array {
		$profile_id = absint( $profile_id );

		if ( $profile_id <= 0 ) {
			return array();
		}

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->files_table} WHERE profile_id = %d ORDER BY id ASC",
				$profile_id
			),
			ARRAY_A
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Delete a file.
	 *
	 * @param int $file_id File ID.
	 * @return bool
	 */
	public function delete_file( $file_id ): bool {
		$file_id = absint( $file_id );

		if ( $file_id <= 0 ) {
			return false;
		}

		$result = $this->wpdb->delete(
			$this->files_table,
			array( 'id' => $file_id ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get a file by ID.
	 *
	 * @param int $file_id File ID.
	 * @return array|null
	 */
	public function get_file_by_id( $file_id ) {
		$file_id = absint( $file_id );

		if ( $file_id <= 0 ) {
			return null;
		}

		return $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->files_table} WHERE id = %d LIMIT 1",
				$file_id
			),
			ARRAY_A
		);
	}

	/**
	 * Get files.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public function get_files( array $args = array() ): array {
		$args = wp_parse_args(
			$args,
			array(
				'orderby' => 'id',
				'order'   => 'DESC',
				'limit'   => 20,
				'offset'  => 0,
			)
		);

		$allowed_orderby = array(
			'id',
			'title',
			'created_at',
			'updated_at',
			'file_size',
			'status',
			'provider',
			'profile_id',
			'object_key',
		);

		$orderby = in_array( $args['orderby'], $allowed_orderby, true )
			? $args['orderby']
			: 'id';

		$order  = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$limit  = max( 1, min( 1000, absint( $args['limit'] ) ) );
		$offset = max( 0, absint( $args['offset'] ) );

		list( $where, $params ) = $this->build_files_query( $args );

		$sql      = "SELECT * FROM {$this->files_table} WHERE " . implode( ' AND ', $where );
		$sql     .= " ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$params[] = $limit;
		$params[] = $offset;

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare( $sql, $params ),
			ARRAY_A
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Count files matching the given filters.
	 *
	 * @param array $args Filter arguments (same filter keys as get_files).
	 * @return int
	 */
	public function count_files( array $args = array() ): int {
		list( $where, $params ) = $this->build_files_query( $args );

		$sql = "SELECT COUNT(*) FROM {$this->files_table} WHERE " . implode( ' AND ', $where );

		$count = empty( $params )
			? $this->wpdb->get_var( $sql )
			: $this->wpdb->get_var( $this->wpdb->prepare( $sql, $params ) );

		return absint( $count );
	}

	/**
	 * Build the shared WHERE clause for file queries.
	 *
	 * @param array $args Filter arguments.
	 * @return array{0: string[], 1: array} WHERE fragments and query params.
	 */
	protected function build_files_query( array $args ): array {
		$args = wp_parse_args(
			$args,
			array(
				'status'     => '',
				'provider'   => '',
				'profile_id' => 0,
				'object_key' => '',
				'search'     => '',
			)
		);

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== (string) $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = $this->normalize_file_status( $args['status'] );
		}

		$provider_values = $this->get_file_provider_query_values( (string) $args['provider'] );

		if ( ! empty( $provider_values ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $provider_values ), '%s' ) );
			$where[]      = "provider IN ({$placeholders})";
			$params       = array_merge( $params, $provider_values );
		}

		if ( absint( $args['profile_id'] ) > 0 ) {
			$where[]  = 'profile_id = %d';
			$params[] = absint( $args['profile_id'] );
		}

		if ( '' !== (string) $args['object_key'] ) {
			$where[]  = 'object_key = %s';
			$params[] = $this->normalize_object_key( $args['object_key'] );
		}

		$search = trim( (string) $args['search'] );

		if ( '' !== $search ) {
			$like     = '%' . $this->wpdb->esc_like( $search ) . '%';
			$where[]  = '( id = %d OR title LIKE %s OR object_key LIKE %s )';
			$params[] = absint( $search );
			$params[] = $like;
			$params[] = $like;
		}

		return array( $where, $params );
	}

	/**
	 * Provider filter values for file queries.
	 *
	 * "host" remains a legacy alias of the Local Provider, so filtering by
	 * "local" must also match legacy "host" rows.
	 *
	 * @param string $provider Provider key.
	 * @return string[]
	 */
	protected function get_file_provider_query_values( string $provider ): array {
		$provider = sanitize_key( (string) $provider );

		if ( '' === $provider ) {
			return array();
		}

		if ( 'local' === $provider || 'host' === $provider ) {
			return array( 'local', 'host' );
		}

		return array( $provider );
	}

	/**
	 * Get a connection profile by ID.
	 *
	 * @param int $profile_id Profile identifier.
	 * @return array|null
	 */
	public function get_profile_by_id( int $profile_id ) {
		$profile_id = absint( $profile_id );

		if ( $profile_id <= 0 ) {
			return null;
		}

		$row = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->profiles_table} WHERE id = %d LIMIT 1",
				$profile_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get a connection profile by its canonical key.
	 *
	 * @param string $profile_key Profile key.
	 * @return array|null
	 */
	public function get_profile_by_key( string $profile_key ) {
		$profile_key = $this->normalize_profile_key( $profile_key );

		if ( '' === $profile_key ) {
			return null;
		}

		$row = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->profiles_table} WHERE profile_key = %s LIMIT 1",
				$profile_key
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Get active connection profiles, optionally filtered by provider.
	 *
	 * @param string $provider Optional provider key.
	 * @return array
	 */
	public function get_active_profiles( string $provider = '' ): array {
		$sql    = "SELECT * FROM {$this->profiles_table} WHERE status = 'active'";
		$params = array();

		$provider_values = $this->get_profile_provider_query_values( $provider );

		if ( ! empty( $provider_values ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $provider_values ), '%s' ) );
			$sql         .= " AND provider IN ({$placeholders})";
			$params       = array_merge( $params, $provider_values );
		}

		$sql .= ' ORDER BY name ASC, id ASC';

		$prepared = empty( $params )
			? $sql
			: $this->wpdb->prepare( $sql, $params );

		$results = $this->wpdb->get_results( $prepared, ARRAY_A );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Insert or update a connection profile.
	 *
	 * @param array $data       Profile data.
	 * @param int   $profile_id Existing profile ID, or zero to insert.
	 * @return int|bool
	 */
	public function save_profile( array $data, int $profile_id = 0 ) {
		$profile = $this->normalize_profile_data( $data );

		if ( false === $profile ) {
			return false;
		}

		if ( $profile_id > 0 ) {
			$profile['updated_at'] = current_time( 'mysql', true );

			$sql = "UPDATE {$this->profiles_table}
				SET profile_key = %s,
				    provider = %s,
				    name = %s,
				    endpoint = %s,
				    base_path = %s,
				    secret_reference = %s,
				    settings_json = %s,
				    status = %s,
				    updated_at = %s
				WHERE id = %d";

			$result = $this->wpdb->query(
				$this->wpdb->prepare(
					$sql,
					$profile['profile_key'],
					$profile['provider'],
					$profile['name'],
					$profile['endpoint'],
					$profile['base_path'],
					$profile['secret_reference'],
					$profile['settings_json'],
					$profile['status'],
					$profile['updated_at'],
					$profile_id
				)
			);

			return false !== $result;
		}

		$profile['created_at'] = current_time( 'mysql', true );
		$profile['updated_at'] = $profile['created_at'];

		$result = $this->wpdb->query(
			$this->wpdb->prepare(
				"INSERT INTO {$this->profiles_table}
					(profile_key, provider, name, endpoint, base_path,
					 secret_reference, settings_json, status, created_at, updated_at)
				 VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s)",
				$profile['profile_key'],
				$profile['provider'],
				$profile['name'],
				$profile['endpoint'],
				$profile['base_path'],
				$profile['secret_reference'],
				$profile['settings_json'],
				$profile['status'],
				$profile['created_at'],
				$profile['updated_at']
			)
		);

		return false === $result ? false : (int) $this->wpdb->insert_id;
	}

	/**
	 * Delete a connection profile.
	 *
	 * The caller must decide how associated files are handled.
	 *
	 * @param int $profile_id Profile identifier.
	 * @return bool
	 */
	public function delete_profile( int $profile_id ): bool {
		$profile_id = absint( $profile_id );

		if ( $profile_id <= 0 ) {
			return false;
		}

		$result = $this->wpdb->query(
			$this->wpdb->prepare(
				"DELETE FROM {$this->profiles_table} WHERE id = %d",
				$profile_id
			)
		);

		return false !== $result;
	}

	/**
	 * Insert a token.
	 *
	 * New tokens must always contain a policy snapshot.
	 *
	 * @param array $data Token data.
	 * @return int|false
	 */
	public function insert_token( array $data ) {
		$token_data = wp_parse_args(
			$data,
			array(
				'file_id'         => 0,
				'user_id'         => 0,
				'token_hash'      => '',
				'signature'       => '',
				'nonce'           => '',
				'policy_snapshot' => '',
				'expires_at'      => '',
				'download_count'  => 0,
				'is_used'         => 0,
				'ip_address'      => '',
				'created_at'      => current_time( 'mysql', true ),
			)
		);

		$token_data['file_id']         = absint( $token_data['file_id'] );
		$token_data['user_id']         = absint( $token_data['user_id'] );
		$token_data['token_hash']      = sanitize_text_field( $token_data['token_hash'] );
		$token_data['signature']       = sanitize_text_field( $token_data['signature'] );
		$token_data['nonce']           = sanitize_text_field( $token_data['nonce'] );
		$token_data['policy_snapshot'] = (string) $token_data['policy_snapshot'];
		$token_data['expires_at']      = sanitize_text_field( $token_data['expires_at'] );
		$token_data['download_count']  = absint( $token_data['download_count'] );
		$token_data['is_used']         = empty( $token_data['is_used'] ) ? 0 : 1;
		$token_data['ip_address']      = SD_Security::normalize_ip( (string) $token_data['ip_address'] );
		$token_data['created_at']      = sanitize_text_field( $token_data['created_at'] );

		if (
			$token_data['file_id'] <= 0 ||
			'' === $token_data['token_hash'] ||
			'' === $token_data['signature'] ||
			'' === $token_data['nonce'] ||
			'' === $token_data['policy_snapshot'] ||
			'' === $token_data['expires_at']
		) {
			return false;
		}

		$inserted = $this->wpdb->insert(
			$this->tokens_table,
			$token_data,
			array(
				'%d',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
				'%d',
				'%s',
				'%s',
			)
		);

		if ( false === $inserted ) {
			return false;
		}

		$token_id         = (int) $this->wpdb->insert_id;
		$token_data['id'] = $token_id;
		$token_data['status'] = $token_data['is_used'] ? 'used' : 'active';

		$this->cache_token(
			$token_data,
			$this->get_token_cache_ttl( $token_data['expires_at'] )
		);

		return $token_id;
	}

	/**
	 * Get a token directly from the database.
	 *
	 * The download handler must use this authoritative method before
	 * consuming a token. Cache is not authoritative for security state.
	 *
	 * @param string $token_hash Token hash.
	 * @return array|null
	 */
	public function get_token_by_hash( string $token_hash ) {
		$token_hash = sanitize_text_field( $token_hash );

		if ( '' === $token_hash ) {
			return null;
		}

		$row = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->tokens_table} WHERE token_hash = %s LIMIT 1",
				$token_hash
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Cache a token row.
	 *
	 * @param array $token_row  Token row.
	 * @param int   $expiration Expiration in seconds.
	 * @return void
	 */
	public function cache_token( array $token_row, int $expiration = HOUR_IN_SECONDS ): void {
		$token_hash = isset( $token_row['token_hash'] )
			? sanitize_text_field( $token_row['token_hash'] )
			: '';

		if ( '' === $token_hash ) {
			return;
		}

		$expiration             = max( 1, absint( $expiration ) );
		$token_row['token_hash'] = $token_hash;

		if ( ! isset( $token_row['status'] ) ) {
			$token_row['status'] = ! empty( $token_row['is_used'] )
				? 'used'
				: 'active';
		}

		set_transient(
			'sd_token_' . $token_hash,
			$token_row,
			$expiration
		);
	}

	/**
	 * Get a cached token.
	 *
	 * This method is retained for non-authoritative optimizations only.
	 *
	 * @param string $token_hash Token hash.
	 * @return array|null
	 */
	public function get_cached_token( string $token_hash ) {
		$token_hash = sanitize_text_field( $token_hash );

		if ( '' === $token_hash ) {
			return null;
		}

		$value = get_transient( 'sd_token_' . $token_hash );

		return is_array( $value ) ? $value : null;
	}

	/**
	 * Clear token cache.
	 *
	 * @param string $token_hash Token hash.
	 * @return void
	 */
	public function clear_token_cache( string $token_hash ): void {
		$token_hash = sanitize_text_field( $token_hash );

		if ( '' !== $token_hash ) {
			delete_transient( 'sd_token_' . $token_hash );
		}
	}

	/**
	 * Atomically consume one download.
	 *
	 * max_downloads = 0 means unlimited and therefore leaves is_used = 0.
	 *
	 * @param int    $token_id      Token ID.
	 * @param string $token_hash    Token hash.
	 * @param int    $max_downloads Maximum allowed downloads.
	 * @return bool
	 */
	public function consume_token_download(
		int $token_id,
		string $token_hash,
		int $max_downloads
	): bool {
		$token_id      = absint( $token_id );
		$token_hash    = sanitize_text_field( $token_hash );
		$max_downloads = max( 0, $max_downloads );

		if ( $token_id <= 0 || '' === $token_hash ) {
			return false;
		}

		if ( $max_downloads > 0 ) {
			/*
			 * Statement 1 — the guarded, atomic increment. It must not
			 * reference download_count twice: MySQL evaluates SET
			 * expressions left-to-right, so a CASE that read the column
			 * again would see the ALREADY-INCREMENTED value and mark the
			 * token used one download early (the reported "limit of 1"
			 * bug for any max_downloads > 1).
			 */
			$sql = $this->wpdb->prepare(
				"UPDATE {$this->tokens_table}
				 SET download_count = download_count + 1
				 WHERE id = %d
				   AND token_hash = %s
				   AND is_used = 0
				   AND expires_at > UTC_TIMESTAMP()
				   AND download_count < %d",
				$token_id,
				$token_hash,
				$max_downloads
			);

			$affected = $this->wpdb->query( $sql );

			if ( 1 !== (int) $affected ) {
				$this->clear_token_cache( $token_hash );
				return false;
			}

			/*
			 * Statement 2 — flip is_used only once the configured limit
			 * was actually reached by the increment above. A separate
			 * statement keeps the check self-evident and immune to
			 * column-evaluation-order subtleties.
			 */
			$this->wpdb->query(
				$this->wpdb->prepare(
					"UPDATE {$this->tokens_table}
					 SET is_used = 1
					 WHERE id = %d
					   AND token_hash = %s
					   AND download_count >= %d",
					$token_id,
					$token_hash,
					$max_downloads
				)
			);
		} else {
			$sql = $this->wpdb->prepare(
				"UPDATE {$this->tokens_table}
				 SET download_count = download_count + 1
				 WHERE id = %d
				   AND token_hash = %s
				   AND is_used = 0
				   AND expires_at > UTC_TIMESTAMP()",
				$token_id,
				$token_hash
			);

			$affected = $this->wpdb->query( $sql );
		}

		/*
		 * In MySQL, a successful UPDATE that changes one row returns 1.
		 * Affected rows of zero means the token was already consumed,
		 * expired, mismatched, or over its configured limit.
		 */
		if ( 1 !== (int) $affected ) {
			$this->clear_token_cache( $token_hash );
			return false;
		}

		/*
		 * Never leave a stale active token in the object cache after
		 * consumption. The next request must read authoritative DB state.
		 */
		$this->clear_token_cache( $token_hash );

		return true;
	}

	/**
	 * Mark a token as used/revoked.
	 *
	 * @param int    $token_id   Token ID.
	 * @param string $token_hash Token hash.
	 * @return bool
	 */
	public function mark_token_used( $token_id, $token_hash ): bool {
		$token_id   = absint( $token_id );
		$token_hash = sanitize_text_field( $token_hash );

		if ( $token_id <= 0 || '' === $token_hash ) {
			return false;
		}

		$result = $this->wpdb->query(
			$this->wpdb->prepare(
				"UPDATE {$this->tokens_table}
				 SET is_used = 1
				 WHERE id = %d
				   AND token_hash = %s
				   AND is_used = 0",
				$token_id,
				$token_hash
			)
		);

		$this->clear_token_cache( $token_hash );

		return 1 === (int) $result;
	}

	/**
	 * Revoke a token.
	 *
	 * @param int         $token_id   Token ID.
	 * @param string      $token_hash Token hash.
	 * @param array|null  $token_row  Reserved for compatibility.
	 * @return bool
	 */
	public function revoke_token(
		int $token_id,
		string $token_hash,
		?array $token_row = null
	): bool {
		return $this->mark_token_used( $token_id, $token_hash );
	}

	/* =========================================================================
	 * Token / log maintenance (Tools tab).
	 * ========================================================================= */

	/**
	 * Count tokens whose expiry has passed (UTC).
	 *
	 * @return int
	 */
	public function count_expired_tokens(): int {
		$count = $this->wpdb->get_var(
			"SELECT COUNT(*) FROM {$this->tokens_table} WHERE expires_at < UTC_TIMESTAMP()"
		);

		return absint( $count );
	}

	/**
	 * Count tokens that have already been consumed.
	 *
	 * @return int
	 */
	public function count_used_tokens(): int {
		$count = $this->wpdb->get_var(
			"SELECT COUNT(*) FROM {$this->tokens_table} WHERE is_used = 1"
		);

		return absint( $count );
	}

	/**
	 * Count every token row.
	 *
	 * @return int
	 */
	public function count_all_tokens(): int {
		$count = $this->wpdb->get_var(
			"SELECT COUNT(*) FROM {$this->tokens_table}"
		);

		return absint( $count );
	}

	/**
	 * Maintenance counters for the token cards in a single query.
	 *
	 * @return array{total:int, expired:int, used:int}
	 */
	public function get_token_maintenance_counts(): array {
		$row = $this->wpdb->get_row(
			"SELECT COUNT(*) AS total,
			        SUM(IF(expires_at < UTC_TIMESTAMP(), 1, 0)) AS expired,
			        SUM(IF(is_used = 1, 1, 0)) AS used
			 FROM {$this->tokens_table}",
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return array( 'total' => 0, 'expired' => 0, 'used' => 0 );
		}

		return array(
			'total'   => absint( $row['total'] ?? 0 ),
			'expired' => absint( $row['expired'] ?? 0 ),
			'used'    => absint( $row['used'] ?? 0 ),
		);
	}

	/**
	 * Maintenance counters for the log purge cards in a single query.
	 *
	 * @param int $older_than_days Age threshold (days) for the "old logs" counter.
	 * @return array{total:int, success:int, denied:int, revoked:int, old:int}
	 */
	public function get_log_maintenance_counts( int $older_than_days = 30 ): array {
		$cutoff = self::logs_purge_cutoff( $older_than_days );

		$sql = "SELECT COUNT(*) AS total,
		               SUM(IF(status = 'success', 1, 0)) AS success,
		               SUM(IF(status = 'denied', 1, 0)) AS denied,
		               SUM(IF(status = 'revoked', 1, 0)) AS revoked";

		$params = array();

		if ( '' !== $cutoff ) {
			$sql     .= ', SUM(IF(created_at <= %s, 1, 0)) AS old';
			$params[] = $cutoff;
		} else {
			$sql .= ', 0 AS old';
		}

		$sql .= " FROM {$this->logs_table}";

		$row = empty( $params )
			? $this->wpdb->get_row( $sql, ARRAY_A )
			: $this->wpdb->get_row( $this->wpdb->prepare( $sql, $params ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return array( 'total' => 0, 'success' => 0, 'denied' => 0, 'revoked' => 0, 'old' => 0 );
		}

		return array(
			'total'   => absint( $row['total'] ?? 0 ),
			'success' => absint( $row['success'] ?? 0 ),
			'denied'  => absint( $row['denied'] ?? 0 ),
			'revoked' => absint( $row['revoked'] ?? 0 ),
			'old'     => absint( $row['old'] ?? 0 ),
		);
	}

	/**
	 * Delete expired tokens and return the number of removed rows.
	 *
	 * @return int
	 */
	public function delete_expired_tokens(): int {
		$result = $this->wpdb->query(
			"DELETE FROM {$this->tokens_table} WHERE expires_at < UTC_TIMESTAMP()"
		);

		return false === $result ? 0 : absint( $result );
	}

	/**
	 * Delete tokens that are both unusable and older than a retention age.
	 *
	 * "Unusable" means already consumed (is_used = 1) or past expiry, so a
	 * token that a visitor can still legitimately redeem is never removed,
	 * regardless of the configured window.
	 *
	 * The deletion runs in bounded LIMIT-ed batches: each statement touches
	 * at most $batch_size rows and at most $max_batches statements run per
	 * call. A large backlog is therefore drained over several runs instead
	 * of in one long-running DELETE that would lock a big table.
	 *
	 * @param int $days        Retention window in days (0 = no cleanup).
	 * @param int $batch_size  Rows per statement.
	 * @param int $max_batches Maximum statements per call.
	 * @return int Number of removed rows.
	 */
	public function delete_stale_tokens(
		int $days,
		int $batch_size = 500,
		int $max_batches = 40
	): int {
		$days = max( 0, min( 3650, $days ) );

		if ( $days <= 0 ) {
			return 0;
		}

		$batch_size  = max( 1, min( 5000, $batch_size ) );
		$max_batches = max( 1, min( 1000, $max_batches ) );
		$cutoff      = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$sql = "DELETE FROM {$this->tokens_table}
			WHERE created_at <= %s
			  AND (is_used = 1 OR expires_at < UTC_TIMESTAMP())
			LIMIT %d";

		$removed = 0;

		for ( $batch = 0; $batch < $max_batches; $batch++ ) {
			$affected = $this->wpdb->query(
				$this->wpdb->prepare( $sql, $cutoff, $batch_size )
			);

			if ( false === $affected ) {
				break;
			}

			$affected = absint( $affected );
			$removed += $affected;

			// A short batch means the table is drained.
			if ( $affected < $batch_size ) {
				break;
			}
		}

		return $removed;
	}

	/**
	 * Delete consumed tokens and return the number of removed rows.
	 *
	 * @return int
	 */
	public function delete_used_tokens(): int {
		$result = $this->wpdb->query(
			"DELETE FROM {$this->tokens_table} WHERE is_used = 1"
		);

		return false === $result ? 0 : absint( $result );
	}

	/**
	 * Delete every token row and return the number of removed rows.
	 *
	 * @return int
	 */
	public function delete_all_tokens(): int {
		$result = $this->wpdb->query(
			"DELETE FROM {$this->tokens_table}"
		);

		return false === $result ? 0 : absint( $result );
	}

	/**
	 * Compute the UTC cutoff datetime used by log purging.
	 *
	 * @param int $older_than_days Delete logs older than this many days (0 = no cutoff).
	 * @return string Strict UTC datetime, or '' when no cutoff applies.
	 */
	public static function logs_purge_cutoff( int $older_than_days ): string {
		if ( $older_than_days <= 0 ) {
			return '';
		}

		$older_than_days = min( 36500, $older_than_days );

		return gmdate( 'Y-m-d H:i:s', time() - ( $older_than_days * DAY_IN_SECONDS ) );
	}

	/**
	 * Purge log rows matching the given bounded filters.
	 *
	 * Only an allowlisted status and an optional age cutoff are honored; any
	 * other input fails closed (no widening). Reuses build_logs_query() so the
	 * DELETE predicate stays identical to the count/list predicates.
	 *
	 * @param array $args {status:string, older_than_days:int}
	 * @return int Number of removed rows.
	 */
	public function purge_logs( array $args = array() ): int {
		$args = wp_parse_args(
			$args,
			array(
				'status'          => '',
				'older_than_days' => 0,
				'batch_size'      => 500,
				'max_batches'     => 40,
			)
		);

		$status = sanitize_key( (string) $args['status'] );

		/*
		 * Fail closed: an unknown status must never widen the purge into a
		 * full-table delete. Only an empty value (explicit "all statuses")
		 * or an allowlisted status may proceed.
		 */
		if ( ! in_array( $status, array( '', 'success', 'denied', 'revoked' ), true ) ) {
			return 0;
		}

		list( $where, $params ) = $this->build_logs_query(
			array(
				'status'  => $status,
				'date_to' => self::logs_purge_cutoff( absint( $args['older_than_days'] ) ),
			)
		);

		/*
		 * Bounded batches: each statement deletes at most batch_size rows
		 * and at most max_batches statements run per call, so purging a
		 * very large log table never holds a long write lock. The returned
		 * value stays the total number of removed rows.
		 */
		$batch_size  = max( 1, min( 5000, absint( $args['batch_size'] ) ) );
		$max_batches = max( 1, min( 1000, absint( $args['max_batches'] ) ) );

		$sql = "DELETE FROM {$this->logs_table} WHERE "
			. implode( ' AND ', $where )
			. ' LIMIT %d';

		$batch_params = $params;
		$batch_params[] = $batch_size;

		$removed = 0;

		for ( $batch = 0; $batch < $max_batches; $batch++ ) {
			$result = $this->wpdb->query(
				$this->wpdb->prepare( $sql, $batch_params )
			);

			if ( false === $result ) {
				break;
			}

			$result   = absint( $result );
			$removed += $result;

			if ( $result < $batch_size ) {
				break;
			}
		}

		return $removed;
	}

	/**
	 * Count successful download starts by IP during a time window.
	 *
	 * Legacy success rows have no event_type and remain part of the rate-limit
	 * history. Future success events that are not download starts do not count.
	 *
	 * @param string $ip_address     Client IP.
	 * @param string $since_datetime UTC datetime.
	 * @return int
	 */
	public function count_recent_downloads_by_ip(
		string $ip_address,
		string $since_datetime
	): int {
		$ip_address     = SD_Security::normalize_ip( $ip_address );
		$since_datetime = sanitize_text_field( $since_datetime );

		if (
			'0.0.0.0' === $ip_address ||
			'' === $since_datetime
		) {
			return 0;
		}

		$count = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*)
				 FROM {$this->logs_table}
				 WHERE ip_address = %s
				   AND status = 'success'
				   AND (
				       event_type = %s
				       OR event_type IS NULL
				       OR event_type = ''
				   )
				   AND created_at >= %s",
				$ip_address,
				SD_Log_Event_Taxonomy::DOWNLOAD_STARTED,
				$since_datetime
			)
		);

		return absint( $count );
	}

	/**
	 * Count successful download starts for a specific file by a user or IP in a time window.
	 *
	 * @param int    $file_id        File ID.
	 * @param int    $user_id        User ID (0 for guest).
	 * @param string $client_ip      Client IP address.
	 * @param string $since_datetime UTC datetime.
	 * @return int
	 */
	public function count_recent_file_downloads(
		int $file_id,
		int $user_id,
		string $client_ip,
		string $since_datetime
	): int {
		$file_id        = absint( $file_id );
		$user_id        = absint( $user_id );
		$client_ip      = SD_Security::normalize_ip( $client_ip );
		$since_datetime = sanitize_text_field( $since_datetime );

		if ( $file_id <= 0 || '' === $since_datetime ) {
			return 0;
		}

		if ( $user_id > 0 ) {
			$sql   = "SELECT COUNT(*) FROM {$this->logs_table}
				WHERE file_id = %d
				  AND user_id = %d
				  AND status = 'success'
				  AND (event_type = %s OR event_type IS NULL OR event_type = '')
				  AND created_at >= %s";
			$count = $this->wpdb->get_var(
				$this->wpdb->prepare(
					$sql,
					$file_id,
					$user_id,
					SD_Log_Event_Taxonomy::DOWNLOAD_STARTED,
					$since_datetime
				)
			);
		} else {
			$sql   = "SELECT COUNT(*) FROM {$this->logs_table}
				WHERE file_id = %d
				  AND (user_id = 0 OR user_id IS NULL)
				  AND ip_address = %s
				  AND status = 'success'
				  AND (event_type = %s OR event_type IS NULL OR event_type = '')
				  AND created_at >= %s";
			$count = $this->wpdb->get_var(
				$this->wpdb->prepare(
					$sql,
					$file_id,
					$client_ip,
					SD_Log_Event_Taxonomy::DOWNLOAD_STARTED,
					$since_datetime
				)
			);
		}

		return absint( $count );
	}

	/**
	 * Get log rows using bounded, allowlisted query arguments.
	 *
	 * @param array $args Query and filter arguments.
	 * @return array
	 */
	public function get_logs( array $args = array() ): array {
		$args = wp_parse_args(
			$args,
			array(
				'orderby' => 'id',
				'order'   => 'DESC',
				'limit'   => 20,
				'offset'  => 0,
			)
		);

		$allowed_orderby = array(
			'id',
			'created_at',
			'status',
			'event_type',
			'provider_key',
			'file_id',
			'user_id',
		);

		$orderby = in_array( $args['orderby'], $allowed_orderby, true )
			? $args['orderby']
			: 'id';
		$order   = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$limit   = max( 1, min( 1000, absint( $args['limit'] ) ) );
		$offset  = max( 0, absint( $args['offset'] ) );

		list( $where, $params ) = $this->build_logs_query( $args );

		$sql      = "SELECT * FROM {$this->logs_table} WHERE " . implode( ' AND ', $where );
		$sql     .= " ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$params[] = $limit;
		$params[] = $offset;

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare( $sql, $params ),
			ARRAY_A
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Count log rows matching the same filters accepted by get_logs().
	 */
	public function count_logs( array $args = array() ): int {
		list( $where, $params ) = $this->build_logs_query( $args );

		$sql = "SELECT COUNT(*) FROM {$this->logs_table} WHERE " . implode( ' AND ', $where );
		$count = empty( $params )
			? $this->wpdb->get_var( $sql )
			: $this->wpdb->get_var( $this->wpdb->prepare( $sql, $params ) );

		return absint( $count );
	}

	/**
	 * Build a shared WHERE clause for log list/count queries.
	 *
	 * `search` matches reason, request ID, log ID, file ID, user ID,
	 * IP address, and the referenced file's title.
	 *
	 * @return array{0:string[],1:array}
	 */
	protected function build_logs_query( array $args ): array {
		$args = wp_parse_args(
			$args,
			array(
				'status'       => '',
				'event_type'   => '',
				'provider_key' => '',
				'file_id'      => 0,
				'user_id'      => 0,
				'ip_address'   => '',
				'request_id'   => '',
				'date_from'    => '',
				'date_to'      => '',
				'search'       => '',
			)
		);

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== (string) $args['status'] ) {
			$status = sanitize_key( (string) $args['status'] );
			if ( '' === $status ) {
				$where[] = '0=1';
			} else {
				$where[]  = 'status = %s';
				$params[] = substr( $status, 0, 20 );
			}
		}

		if ( '' !== (string) $args['event_type'] ) {
			$event_type = sanitize_key( (string) $args['event_type'] );

			if ( SD_Log_Event_Taxonomy::LEGACY_EVENT_TYPE === $event_type ) {
				$where[] = "(event_type IS NULL OR event_type = '')";
			} elseif ( SD_Log_Event_Taxonomy::is_known_event_type( $event_type ) ) {
				$where[]  = 'event_type = %s';
				$params[] = $event_type;
			} else {
				$where[] = '0=1';
			}
		}

		if ( '' !== (string) $args['provider_key'] ) {
			$provider_values = $this->get_log_provider_query_values(
				(string) $args['provider_key']
			);

			if ( empty( $provider_values ) ) {
				$where[] = '0=1';
			} else {
				$placeholders = implode( ', ', array_fill( 0, count( $provider_values ), '%s' ) );
				$where[]      = "provider_key IN ({$placeholders})";
				$params       = array_merge( $params, $provider_values );
			}
		}

		if ( absint( $args['file_id'] ) > 0 ) {
			$where[]  = 'file_id = %d';
			$params[] = absint( $args['file_id'] );
		}

		if ( absint( $args['user_id'] ) > 0 ) {
			$where[]  = 'user_id = %d';
			$params[] = absint( $args['user_id'] );
		}

		if ( '' !== (string) $args['ip_address'] ) {
			$where[]  = 'ip_address = %s';
			$params[] = SD_Security::normalize_ip( (string) $args['ip_address'] );
		}

		if ( '' !== (string) $args['request_id'] ) {
			$request_id = substr(
				sanitize_text_field( (string) $args['request_id'] ),
				0,
				50
			);

			if ( '' === $request_id ) {
				$where[] = '0=1';
			} else {
				$where[]  = 'request_id = %s';
				$params[] = $request_id;
			}
		}

		foreach ( array( 'date_from' => '>=', 'date_to' => '<=' ) as $key => $operator ) {
			if ( '' === (string) $args[ $key ] ) {
				continue;
			}

			$datetime = $this->normalize_log_datetime( (string) $args[ $key ] );
			if ( '' === $datetime ) {
				$where[] = '0=1';
			} else {
				$where[]  = "created_at {$operator} %s";
				$params[] = $datetime;
			}
		}

		/*
		 * Free-text search: matches the legacy diagnostic fields (reason,
		 * request ID) plus the structured identity values —
		 * log ID, file ID, user ID, IP address — and the referenced file's
		 * title through a bounded IN subquery (no JOIN, so the unaliased
		 * log query shape stays unambiguous).
		 */
		$search = substr( sanitize_text_field( (string) $args['search'] ), 0, 255 );
		if ( '' !== $search ) {
			$like = '%' . $this->wpdb->esc_like( $search ) . '%';

			$where[] = '(
				reason LIKE %s
				OR request_id LIKE %s
				OR CAST(id AS CHAR) LIKE %s
				OR CAST(file_id AS CHAR) LIKE %s
				OR CAST(user_id AS CHAR) LIKE %s
				OR ip_address LIKE %s
				OR file_id IN (SELECT id FROM ' . $this->files_table . ' WHERE title LIKE %s)
			)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return array( $where, $params );
	}

	/**
	 * Provider aliases accepted by structured log filters.
	 *
	 * @return string[]
	 */
	protected function get_log_provider_query_values( string $provider_key ): array {
		$provider_key = sanitize_key( $provider_key );

		if ( '' === $provider_key ) {
			return array();
		}

		if ( in_array( $provider_key, array( 'local', 'host' ), true ) ) {
			return array( 'local', 'host' );
		}

		if ( in_array( $provider_key, array( 'download_host', 'remote' ), true ) ) {
			return array( 'download_host', 'remote' );
		}

		return array( substr( $provider_key, 0, 50 ) );
	}

	/**
	 * Normalize a strict UTC database datetime used by log filters.
	 */
	protected function normalize_log_datetime( string $datetime ): string {
		$datetime = sanitize_text_field( $datetime );
		$parsed   = DateTimeImmutable::createFromFormat(
			'!Y-m-d H:i:s',
			$datetime,
			new DateTimeZone( 'UTC' )
		);
		$errors = DateTimeImmutable::getLastErrors();

		if (
			false === $parsed ||
			( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ||
			$parsed->format( 'Y-m-d H:i:s' ) !== $datetime
		) {
			return '';
		}

		return $datetime;
	}

	/**
	 * Log an event.
	 *
	 * Calls that omit event_type retain the legacy status/reason contract.
	 * Structured calls must use a registered taxonomy value; its canonical
	 * status is enforced and its canonical reason is used when no diagnostic
	 * override is supplied.
	 *
	 * @param array $data Event data.
	 * @return bool
	 */
	public function log_event( array $data ): bool {
		$log_data = wp_parse_args(
			$data,
			array(
				'file_id'      => null,
				'user_id'      => null,
				'status'       => '',
				'event_type'   => null,
				'provider_key' => null,
				'reason'       => '',
				'ip_address'   => '',
				'user_agent'   => '',
				'request_id'   => '',
				'created_at'   => current_time( 'mysql', true ),
			)
		);

		$log_data['file_id'] = empty( $log_data['file_id'] )
			? null
			: absint( $log_data['file_id'] );
		$log_data['user_id'] = empty( $log_data['user_id'] )
			? null
			: absint( $log_data['user_id'] );

		$raw_event_type = trim( (string) $log_data['event_type'] );
		if ( '' !== $raw_event_type ) {
			$event_type = SD_Log_Event_Taxonomy::normalize_event_type( $raw_event_type );
			if ( '' === $event_type ) {
				return false;
			}

			$log_data['event_type'] = $event_type;
			$log_data['status']     = SD_Log_Event_Taxonomy::get_status( $event_type );

			if ( '' === (string) $log_data['reason'] ) {
				$log_data['reason'] = SD_Log_Event_Taxonomy::get_reason( $event_type );
			}
		} else {
			$log_data['event_type'] = null;
			$log_data['status']     = sanitize_key( $log_data['status'] );
		}

		$provider_key = sanitize_key( (string) $log_data['provider_key'] );
		$log_data['provider_key'] = '' !== $provider_key
			? substr( $provider_key, 0, 50 )
			: null;
		$log_data['status'] = substr( sanitize_key( $log_data['status'] ), 0, 20 );
		$log_data['reason'] = '' !== (string) $log_data['reason']
			? substr( sanitize_text_field( $log_data['reason'] ), 0, 255 )
			: null;
		$log_data['ip_address'] = SD_Security::normalize_ip(
			(string) $log_data['ip_address']
		);
		$log_data['user_agent'] = '' !== (string) $log_data['user_agent']
			? sanitize_textarea_field( $log_data['user_agent'] )
			: null;
		$log_data['request_id'] = '' !== (string) $log_data['request_id']
			? substr( sanitize_text_field( $log_data['request_id'] ), 0, 50 )
			: null;
		$log_data['created_at'] = sanitize_text_field( $log_data['created_at'] );

		$result = $this->wpdb->insert(
			$this->logs_table,
			$log_data,
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $result;
	}

	protected function normalize_file_status( $status ): string {
		$status = sanitize_key( (string) $status );

		return in_array( $status, $this->allowed_file_statuses, true )
			? $status
			: 'active';
	}

	protected function normalize_provider( $provider ): string {
		return sanitize_key( (string) $provider );
	}

	protected function normalize_profile_id( $profile_id ) {
		$profile_id = absint( $profile_id );

		return $profile_id > 0 ? $profile_id : null;
	}

	protected function normalize_profile_key( $profile_key ): string {
		return sanitize_key( (string) $profile_key );
	}

	protected function normalize_object_key( $object_key ): string {
		$object_key = trim( (string) $object_key );

		if ( '' === $object_key || preg_match( '/[\x00-\x1F\x7F]/', $object_key ) ) {
			return '';
		}

		if ( strlen( $object_key ) > 1024 ) {
			return '';
		}

		/*
		 * object_key is a provider-scoped, relative resource identity.
		 * A full URL, a scheme-relative URL, or a user-info prefix must
		 * never be stored as a per-file identity (provider contract).
		 */
		if (
			1 === preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $object_key ) ||
			0 === strpos( $object_key, '//' ) ||
			1 === preg_match( '/^[^\/]*@/', $object_key )
		) {
			return '';
		}

		return $object_key;
	}

	protected function normalize_profile_provider( $provider ): string {
		$provider = sanitize_key( (string) $provider );

		return in_array( $provider, array( 'local', 'download_host', 'remote' ), true )
			? $provider
			: '';
	}

	protected function get_profile_provider_query_values( string $provider ): array {
		$provider = $this->normalize_profile_provider( $provider );

		if ( '' === $provider ) {
			return array();
		}

		if ( 'download_host' === $provider || 'remote' === $provider ) {
			return array( 'download_host', 'remote' );
		}

		return array( $provider );
	}

	protected function normalize_profile_endpoint( string $provider, string $endpoint ) {
		if ( 'local' === $provider ) {
			return '';
		}

		if ( ! self::is_valid_profile_endpoint( $provider, $endpoint ) ) {
			return false;
		}

		return trim( $endpoint );
	}

	/**
	 * Validate a provider connection endpoint against the provider contract.
	 *
	 * - Local profiles never carry an endpoint (only an empty value is valid).
	 * - Remote-like profiles (download_host) require an absolute http(s) origin
	 *   without user-info, password, fragment, or control characters.
	 * - Plain http:// endpoints are only accepted while local test mode is
	 *   enabled (the General-tab `local_test_mode` toggle / `sd_local_test_mode`
	 *   filter); otherwise only https:// is valid. This mirrors the runtime
	 *   SSRF boundary in SD_DownloadHostProvider::is_valid_remote_endpoint().
	 *
	 * @param string $provider Canonical profile provider key.
	 * @param string $endpoint Raw endpoint value.
	 * @return bool
	 */
	public static function is_valid_profile_endpoint( string $provider, string $endpoint ): bool {
		$provider = sanitize_key( $provider );
		$endpoint = trim( $endpoint );

		if ( 'local' === $provider ) {
			return '' === $endpoint;
		}

		if ( '' === $endpoint || preg_match( '/[\x00-\x1F\x7F]/', $endpoint ) ) {
			return false;
		}

		$parts = @parse_url( $endpoint );

		if ( ! is_array( $parts ) ) {
			return false;
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = trim( (string) ( $parts['host'] ?? '' ) );

		if (
			'' === $host ||
			isset( $parts['user'] ) ||
			isset( $parts['pass'] ) ||
			isset( $parts['fragment'] )
		) {
			return false;
		}

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		if ( 'http' === $scheme && ! self::is_local_test_mode_enabled() ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether local test mode is enabled.
	 *
	 * Delegates to SD_Settings so save-time endpoint validation and the
	 * download-time enforcement always agree.
	 *
	 * @return bool
	 */
	public static function is_local_test_mode_enabled(): bool {
		if ( class_exists( 'SD_Settings' ) ) {
			return SD_Settings::is_local_test_mode_enabled();
		}

		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'sd_local_test_mode', false );
		}

		return false;
	}

	protected function normalize_profile_data( array $data ) {
		$provider = $this->normalize_profile_provider( $data['provider'] ?? '' );
		$endpoint = $this->normalize_profile_endpoint(
			$provider,
			trim( (string) ( $data['endpoint'] ?? '' ) )
		);

		$secret_reference = sanitize_text_field( (string) ( $data['secret_reference'] ?? '' ) );

		$profile = array(
			'profile_key'      => $this->normalize_profile_key( $data['profile_key'] ?? '' ),
			'provider'         => $provider,
			'name'             => sanitize_text_field( $data['name'] ?? '' ),
			'endpoint'         => is_string( $endpoint ) ? $endpoint : '',
			'base_path'        => trim( (string) ( $data['base_path'] ?? '' ) ),
			'secret_reference' => $secret_reference,
			'settings_json'    => isset( $data['settings_json'] ) && '' !== trim( (string) $data['settings_json'] )
				? (string) $data['settings_json']
				: null,
			'status'           => sanitize_key( $data['status'] ?? 'active' ),
		);

		if (
			'' === $profile['profile_key'] ||
			'' === $profile['provider'] ||
			'' === $profile['name'] ||
			false === $endpoint ||
			! in_array( $profile['status'], array( 'active', 'inactive' ), true )
		) {
			return false;
		}

		if ( '' !== $profile['base_path'] && preg_match( '/[\x00-\x1F\x7F]/', $profile['base_path'] ) ) {
			return false;
		}

		/*
		 * secret_reference is a write-only handle, never the secret itself.
		 * Reject control characters and enforce the column length ceiling
		 * (secret_reference varchar(255)) at the storage boundary. The admin
		 * layer re-applies an unchanged reference when the form submits an
		 * empty value.
		 */
		if ( '' !== $secret_reference && preg_match( '/[\x00-\x1F\x7F]/', $secret_reference ) ) {
			return false;
		}

		if ( strlen( $secret_reference ) > 255 ) {
			return false;
		}

		if ( null !== $profile['settings_json'] ) {
			$settings = json_decode( $profile['settings_json'], true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				return false;
			}

			if ( $this->contains_plaintext_secret( $settings ) ) {
				return false;
			}
		}

		return $profile;
	}

	protected function contains_plaintext_secret( $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}

		foreach ( $value as $key => $item ) {
			if (
				is_string( $key ) &&
				preg_match(
					'/password|secret|token|credential|authorization|private[_-]?key|signed[_-]?url|api[_-]?key/i',
					$key
				)
			) {
				return true;
			}

			if ( is_array( $item ) && $this->contains_plaintext_secret( $item ) ) {
				return true;
			}
		}

		return false;
	}


	protected function get_token_cache_ttl( string $expires_at ): int {
		$expires_timestamp = strtotime( $expires_at );

		if ( false === $expires_timestamp ) {
			return HOUR_IN_SECONDS;
		}

		return max( 1, $expires_timestamp - time() );
	}

	/**
	 * Normalize a per-file shortcode_display override value.
	 *
	 * Allowed values: 'default' (inherit from global shortcode_display
	 * setting), 'text', 'button'. Anything else falls back to 'default'.
	 *
	 * @param mixed $value Raw input.
	 * @return string One of 'default' | 'text' | 'button'.
	 */
	protected function normalize_shortcode_display_mode( $value ): string {
		$mode = is_string( $value ) ? sanitize_key( $value ) : '';
		if ( in_array( $mode, array( 'default', 'text', 'button' ), true ) ) {
			return $mode;
		}
		return 'default';
	}
}
