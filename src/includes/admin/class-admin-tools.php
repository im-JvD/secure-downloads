<?php
/**
 * Tools tab maintenance & export helpers.
 *
 * Builds the SQL database backup (four plugin tables + plugin options) and
 * the logs export (native OpenXML .xlsx with RTL sheet view and Latin digits,
 * falling back to CSV when the ZipArchive extension is unavailable). No
 * third-party vendor libraries are used.
 *
 * @package SecureDownloads
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SD_Admin_Tools {

	/**
	 * @var SD_Repository
	 */
	private $repository;

	public function __construct() {
		$this->repository = new SD_Repository();
	}

	/* =========================================================================
	 * SQL backup.
	 * ========================================================================= */

	/**
	 * Rows fetched per batch when streaming the SQL dump. Keeps peak memory
	 * bounded regardless of table size.
	 */
	private const SQL_DUMP_BATCH = 500;

	/**
	 * Build a complete SQL backup of the four plugin tables plus the plugin
	 * options (sd_settings, sd_remote_downloads_enabled, sd_db_version).
	 *
	 * The dump is intentionally self-contained and restorable: each table is
	 * preceded by a DROP TABLE IF EXISTS and followed by its INSERT rows.
	 *
	 * @return string
	 */
	public function build_sql_backup(): string {
		$lines = array();

		$this->emit_sql_backup(
			static function ( string $line ) use ( &$lines ): void {
				$lines[] = $line;
			}
		);

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Stream the SQL backup as an attachment download.
	 *
	 * The dump is emitted incrementally (batched SELECT + echo) so very large
	 * tables never exhaust the PHP memory limit.
	 *
	 * @return never
	 */
	public function serve_sql_download(): never {
		$filename = 'secure-downloads-backup-' . gmdate( 'Ymd-His' ) . '.sql';

		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$this->emit_sql_backup(
			static function ( string $line ): void {
				echo $line . "\n";
			}
		);

		exit;
	}

	/**
	 * Emit the SQL dump line-by-line through a sink callable.
	 *
	 * Table rows are read in bounded batches (LIMIT/OFFSET) so the dump never
	 * materializes an entire table in memory at once.
	 *
	 * @param callable $sink void function( string $line ).
	 * @return void
	 */
	private function emit_sql_backup( callable $sink ): void {
		global $wpdb;

		$sink( '-- Secure Downloads database backup' );
		$sink( '-- Generated: ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC' );
		$sink( '-- Plugin version: ' . ( defined( 'SD_VERSION' ) ? SD_VERSION : 'unknown' ) );
		$sink( '' );

		$tables = array(
			$wpdb->prefix . 'sd_files'             => SD_Schema::get_files_table_schema(),
			$wpdb->prefix . 'sd_provider_profiles' => SD_Schema::get_provider_profiles_table_schema(),
			$wpdb->prefix . 'sd_tokens'            => SD_Schema::get_tokens_table_schema(),
			$wpdb->prefix . 'sd_logs'              => SD_Schema::get_logs_table_schema(),
		);

		foreach ( $tables as $table_name => $create_sql ) {
			$sink( 'DROP TABLE IF EXISTS `' . $table_name . '`;' );
			$sink( $create_sql . ';' );
			$sink( '' );

			$limit  = self::SQL_DUMP_BATCH;
			$offset = 0;
			$guard  = 0;

			do {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM `{$table_name}` LIMIT %d OFFSET %d",
						$limit,
						$offset
					),
					ARRAY_A
				);

				$count = is_array( $rows ) ? count( $rows ) : 0;

				if ( is_array( $rows ) ) {
					foreach ( $rows as $row ) {
						$sink( $this->build_insert_statement( $table_name, $row ) );
					}
				}

				$offset += $count;
				$guard++;

				if ( $count < $limit || $guard > 100000 ) {
					break;
				}
			} while ( true );

			$sink( '' );
		}

		$options_table = isset( $wpdb->options ) && '' !== (string) $wpdb->options
			? $wpdb->options
			: $wpdb->prefix . 'options';

		foreach (
			array(
				SD_Settings::OPTION_NAME,
				SD_Settings::REMOTE_DOWNLOADS_OPTION,
				SD_Migrations::DB_VERSION_OPTION,
			) as $option_name
		) {
			$value = get_option( $option_name, null );

			if ( null === $value || false === $value ) {
				continue;
			}

			$sink( $this->build_option_insert_statement( $options_table, $option_name, $value ) );
		}
	}

	/**
	 * Build a single INSERT statement for a dump row.
	 *
	 * @param string $table Table name.
	 * @param array  $row   Associative row.
	 * @return string
	 */
	private function build_insert_statement( string $table, array $row ): string {
		$columns = array();
		$values  = array();

		foreach ( $row as $column => $value ) {
			$columns[] = '`' . str_replace( '`', '', (string) $column ) . '`';

			if ( null === $value ) {
				$values[] = 'NULL';
			} else {
				$values[] = "'" . $this->escape_sql_value( $value ) . "'";
			}
		}

		return 'INSERT INTO `' . $table . '` ('
			. implode( ', ', $columns )
			. ') VALUES ('
			. implode( ', ', $values )
			. ');';
	}

	/**
	 * Build an INSERT statement for a plugin option row.
	 *
	 * @param string $table Options table name.
	 * @param string $name  Option name.
	 * @param mixed  $value Option value.
	 * @return string
	 */
	private function build_option_insert_statement( string $table, string $name, $value ): string {
		$serialized = is_scalar( $value ) ? (string) $value : serialize( $value );

		return 'INSERT INTO `' . $table . '` (`option_name`, `option_value`, `autoload`) VALUES (\''
			. $this->escape_sql_value( $name )
			. '\', \''
			. $this->escape_sql_value( $serialized )
			. '\', \'yes\');';
	}

	/**
	 * Escape a value for a SQL string literal.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function escape_sql_value( $value ): string {
		return str_replace(
			array( '\\', "'", "\0", "\n", "\r", "\x1a" ),
			array( '\\\\', "\\'", '\\0', '\\n', '\\r', '\\Z' ),
			(string) $value
		);
	}

	/* =========================================================================
	 * Logs export (XLSX with CSV fallback).
	 * ========================================================================= */

	/**
	 * Column headers for the logs export (Persian, right-to-left).
	 *
	 * @return string[]
	 */
	public function xlsx_headers(): array {
		return array(
			__( 'شناسه', 'secure-downloads' ),
			__( 'وضعیت', 'secure-downloads' ),
			__( 'نوع رویداد', 'secure-downloads' ),
			__( 'ارائه‌دهنده', 'secure-downloads' ),
			__( 'فایل', 'secure-downloads' ),
			__( 'کاربر', 'secure-downloads' ),
			__( 'آدرس IP', 'secure-downloads' ),
			__( 'علت / جزئیات', 'secure-downloads' ),
			__( 'شناسه درخواست', 'secure-downloads' ),
			__( 'تاریخ و زمان (UTC)', 'secure-downloads' ),
		);
	}

	/**
	 * Build the .xlsx binary payload, or false when ZipArchive is missing.
	 *
	 * @return string|false
	 */
	public function get_logs_xlsx_binary() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return false;
		}

		$rows = $this->repository->get_logs(
			array(
				'orderby' => 'id',
				'order'   => 'ASC',
				'limit'   => 1000,
			)
		);

		$tmp = @tempnam( sys_get_temp_dir(), 'sdxlsx' );
		if ( false === $tmp ) {
			return false;
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			@unlink( $tmp );
			return false;
		}

		$zip->addFromString( '[Content_Types].xml', $this->xlsx_content_types() );
		$zip->addFromString( '_rels/.rels', $this->xlsx_root_rels() );
		$zip->addFromString( 'xl/workbook.xml', $this->xlsx_workbook() );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $this->xlsx_workbook_rels() );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $this->build_sheet_xml( $rows ) );
		$zip->close();

		$data = @file_get_contents( $tmp );
		@unlink( $tmp );

		return is_string( $data ) ? $data : false;
	}

	/**
	 * Stream the logs export as an attachment (.xlsx or CSV fallback).
	 *
	 * @return never
	 */
	public function serve_xlsx_download(): never {
		$binary = $this->get_logs_xlsx_binary();

		if ( false !== $binary ) {
			nocache_headers();
			header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			header( 'Content-Disposition: attachment; filename="secure-downloads-logs-' . gmdate( 'Ymd-His' ) . '.xlsx"' );
			echo $binary;
			exit;
		}

		$csv = $this->get_logs_csv();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="secure-downloads-logs-' . gmdate( 'Ymd-His' ) . '.csv"' );
		echo $csv;
		exit;
	}

	/**
	 * Build a UTF-8 CSV (with BOM) of the logs, Latin digits, RTL columns.
	 *
	 * @return string
	 */
	public function get_logs_csv(): string {
		$rows = $this->repository->get_logs(
			array(
				'orderby' => 'id',
				'order'   => 'ASC',
				'limit'   => 1000,
			)
		);

		$handle = fopen( 'php://temp', 'w+b' );
		if ( false === $handle ) {
			return '';
		}

		fwrite( $handle, "\xEF\xBB\xBF" );
		fputcsv( $handle, $this->xlsx_headers(), ',', '"', '\\' );

		foreach ( $rows as $row ) {
			fputcsv( $handle, $this->format_log_row( $row ), ',', '"', '\\' );
		}

		rewind( $handle );
		$csv = stream_get_contents( $handle );
		fclose( $handle );

		return is_string( $csv ) ? $csv : '';
	}

	/**
	 * Build the worksheet XML (RTL sheet view) for a set of log rows.
	 *
	 * @param array $rows Log rows.
	 * @return string
	 */
	public function build_sheet_xml( array $rows ): string {
		$headers = $this->xlsx_headers();

		$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
		$xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<sheetViews><sheetView workbookViewId="0" rightToLeft="1"/></sheetViews>'
			. '<sheetData>';

		$xml .= '<row r="1">';
		foreach ( $headers as $index => $header ) {
			$ref = $this->column_ref( $index + 1 ) . '1';
			$xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $this->xml_escape( $header ) . '</t></is></c>';
		}
		$xml .= '</row>';

		$row_index = 1;
		foreach ( $rows as $row ) {
			$row_index++;
			$xml .= '<row r="' . $row_index . '">';

			foreach ( $this->format_log_row( $row ) as $index => $value ) {
				$ref = $this->column_ref( $index + 1 ) . $row_index;
				$xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $this->xml_escape( (string) $value ) . '</t></is></c>';
			}

			$xml .= '</row>';
		}

		$xml .= '</sheetData></worksheet>';

		return $xml;
	}

	/**
	 * Map a log row into the export column order (Latin digits where numeric).
	 *
	 * @param array $row Log row.
	 * @return array
	 */
	private function format_log_row( array $row ): array {
		return array(
			isset( $row['id'] ) ? absint( $row['id'] ) : '',
			isset( $row['status'] ) ? sanitize_key( (string) $row['status'] ) : '',
			isset( $row['event_type'] ) ? sanitize_key( (string) $row['event_type'] ) : '',
			isset( $row['provider_key'] ) ? sanitize_key( (string) $row['provider_key'] ) : '',
			isset( $row['file_id'] ) ? absint( $row['file_id'] ) : '',
			isset( $row['user_id'] ) ? absint( $row['user_id'] ) : '',
			isset( $row['ip_address'] ) ? sanitize_text_field( (string) $row['ip_address'] ) : '',
			isset( $row['reason'] ) ? sanitize_text_field( (string) $row['reason'] ) : '',
			isset( $row['request_id'] ) ? sanitize_text_field( (string) $row['request_id'] ) : '',
			isset( $row['created_at'] ) ? sanitize_text_field( (string) $row['created_at'] ) : '',
		);
	}

	/**
	 * Convert a 1-based column index into an Excel column reference (A, B, …).
	 *
	 * @param int $index 1-based index.
	 * @return string
	 */
	private function column_ref( int $index ): string {
		$letters = '';
		while ( $index > 0 ) {
			$index--;
			$letters = chr( 65 + ( $index % 26 ) ) . $letters;
			$index   = intdiv( $index, 26 );
		}
		return $letters;
	}

	/**
	 * Escape a value for XML character data.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function xml_escape( string $value ): string {
		return str_replace(
			array( '&', '<', '>', '"', "'" ),
			array( '&amp;', '&lt;', '&gt;', '&quot;', '&apos;' ),
			$value
		);
	}

	/**
	 * [Content_Types].xml part.
	 *
	 * @return string
	 */
	private function xlsx_content_types(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '</Types>';
	}

	/**
	 * _rels/.rels part.
	 *
	 * @return string
	 */
	private function xlsx_root_rels(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>';
	}

	/**
	 * xl/workbook.xml part.
	 *
	 * @return string
	 */
	private function xlsx_workbook(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="Logs" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>';
	}

	/**
	 * xl/_rels/workbook.xml.rels part.
	 *
	 * @return string
	 */
	private function xlsx_workbook_rels(): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '</Relationships>';
	}
}
