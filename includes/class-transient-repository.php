<?php
/**
 * Bounded database access for transient storage.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and deletes transient rows in the options table and, on multisite, the
 * network sitemeta table. Every dynamic query uses $wpdb->prepare() and LIMIT.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery -- Transient storage must be inspected directly; the transient API cannot enumerate or bypass cache.
 */
class Transient_Repository {

	const PREFIX_TRANSIENT              = '_transient_';
	const PREFIX_TRANSIENT_TIMEOUT      = '_transient_timeout_';
	const PREFIX_SITE_TRANSIENT         = '_site_transient_';
	const PREFIX_SITE_TRANSIENT_TIMEOUT = '_site_transient_timeout_';

	/**
	 * Parses a storage key into its transient role.
	 *
	 * @param string $name Option name or sitemeta key.
	 * @return array{type: string, timeout: bool, key: string}|null Null if not a transient row.
	 */
	public static function parse_name( $name ) {
		$map = array(
			self::PREFIX_SITE_TRANSIENT_TIMEOUT => array( 'site_transient', true ),
			self::PREFIX_SITE_TRANSIENT         => array( 'site_transient', false ),
			self::PREFIX_TRANSIENT_TIMEOUT      => array( 'transient', true ),
			self::PREFIX_TRANSIENT              => array( 'transient', false ),
		);
		foreach ( $map as $prefix => $role ) {
			if ( 0 === strpos( (string) $name, $prefix ) ) {
				$key = substr( (string) $name, strlen( $prefix ) );
				if ( '' === $key ) {
					return null;
				}
				return array(
					'type'    => $role[0],
					'timeout' => $role[1],
					'key'     => $key,
				);
			}
		}
		return null;
	}

	/**
	 * Returns the timeout row name for a value row.
	 *
	 * @param string $value_name Value row name.
	 * @return string|null
	 */
	public static function timeout_name_for( $value_name ) {
		$parsed = self::parse_name( $value_name );
		if ( ! $parsed || $parsed['timeout'] ) {
			return null;
		}
		return ( 'site_transient' === $parsed['type'] ? self::PREFIX_SITE_TRANSIENT_TIMEOUT : self::PREFIX_TRANSIENT_TIMEOUT ) . $parsed['key'];
	}

	/**
	 * Returns the value row name for a timeout row.
	 *
	 * @param string $timeout_name Timeout row name.
	 * @return string|null
	 */
	public static function value_name_for( $timeout_name ) {
		$parsed = self::parse_name( $timeout_name );
		if ( ! $parsed || ! $parsed['timeout'] ) {
			return null;
		}
		return ( 'site_transient' === $parsed['type'] ? self::PREFIX_SITE_TRANSIENT : self::PREFIX_TRANSIENT ) . $parsed['key'];
	}

	/**
	 * Stores to inspect for a scope.
	 *
	 * On single site, site transients live in the options table. On multisite they
	 * live in sitemeta, which is only included for network administrators on the main site.
	 *
	 * @param string $scope 'all', 'transients' or 'site_transients'.
	 * @return array<int, array{store: string, types: string[]}>
	 */
	public static function stores_for_scope( $scope ) {
		$want_regular = in_array( $scope, array( 'all', 'transients' ), true );
		$want_site    = in_array( $scope, array( 'all', 'site_transients' ), true );
		$stores       = array();

		if ( ! is_multisite() ) {
			$types = array();
			if ( $want_regular ) {
				$types[] = 'transient';
			}
			if ( $want_site ) {
				$types[] = 'site_transient';
			}
			if ( $types ) {
				$stores[] = array(
					'store' => 'options',
					'types' => $types,
				);
			}
			return $stores;
		}

		if ( $want_regular ) {
			$stores[] = array(
				'store' => 'options',
				'types' => array( 'transient' ),
			);
		}
		if ( $want_site && Capabilities::current_user_can_manage_network() ) {
			$stores[] = array(
				'store' => 'sitemeta',
				'types' => array( 'site_transient' ),
			);
		}
		return $stores;
	}

	/**
	 * Table and column names for a store.
	 *
	 * @param string $store 'options' or 'sitemeta'.
	 * @return array{table: string, id: string, name: string, value: string, where: string}
	 */
	private function schema( $store ) {
		global $wpdb;
		if ( 'sitemeta' === $store ) {
			return array(
				'table' => $wpdb->sitemeta,
				'id'    => 'meta_id',
				'name'  => 'meta_key',
				'value' => 'meta_value',
				'where' => $wpdb->prepare( 'site_id = %d', get_current_network_id() ),
			);
		}
		return array(
			'table' => $wpdb->options,
			'id'    => 'option_id',
			'name'  => 'option_name',
			'value' => 'option_value',
			'where' => '1=1',
		);
	}

	/**
	 * Prefix LIKE patterns for the given types (value and timeout rows share the prefix).
	 *
	 * @param string[] $types Transient types.
	 * @return string[]
	 */
	private function like_patterns( array $types ) {
		global $wpdb;
		$patterns = array();
		if ( in_array( 'transient', $types, true ) ) {
			$patterns[] = $wpdb->esc_like( self::PREFIX_TRANSIENT ) . '%';
		}
		if ( in_array( 'site_transient', $types, true ) ) {
			$patterns[] = $wpdb->esc_like( self::PREFIX_SITE_TRANSIENT ) . '%';
		}
		return $patterns;
	}

	/**
	 * Fetches one page of transient rows (names and byte sizes only, never payloads).
	 *
	 * @param string   $store    Store.
	 * @param string[] $types    Transient types.
	 * @param int      $after_id Cursor: last processed row ID.
	 * @param int      $limit    Page size.
	 * @return array<int, array{id: int, name: string, bytes: int}>|\WP_Error
	 */
	public function fetch_page( $store, array $types, $after_id, $limit ) {
		global $wpdb;
		$s        = $this->schema( $store );
		$patterns = $this->like_patterns( $types );
		if ( ! $patterns ) {
			return array();
		}

		$like_sql = implode( ' OR ', array_fill( 0, count( $patterns ), "{$s['name']} LIKE %s" ) );
		$args     = array_merge( array( (int) $after_id ), $patterns, array( (int) $limit ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table/column names come from $wpdb and fixed strings.
		$sql  = "SELECT {$s['id']} AS id, {$s['name']} AS name, LENGTH({$s['value']}) AS bytes FROM {$s['table']} WHERE {$s['where']} AND {$s['id']} > %d AND ( {$like_sql} ) ORDER BY {$s['id']} ASC LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( $wpdb->last_error ) {
			return new \WP_Error( 'thguard_db_error', __( 'Database query failed while reading transient rows.', 'transient-heartbeat-guard' ) );
		}

		return array_map(
			static function ( $row ) {
				return array(
					'id'    => (int) $row['id'],
					'name'  => (string) $row['name'],
					'bytes' => (int) $row['bytes'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Fetches raw values for a set of short rows (used for timeout rows only).
	 *
	 * @param string   $store Store.
	 * @param string[] $names Row names.
	 * @return array<string, string> name => value.
	 */
	public function fetch_values( $store, array $names ) {
		global $wpdb;
		if ( ! $names ) {
			return array();
		}
		$s     = $this->schema( $store );
		$in    = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$sql   = "SELECT {$s['name']} AS name, {$s['value']} AS value FROM {$s['table']} WHERE {$s['where']} AND {$s['name']} IN ( {$in} )";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_values( $names ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found = array();
		foreach ( (array) $rows as $row ) {
			$found[ $row['name'] ] = (string) $row['value'];
		}
		return $found;
	}

	/**
	 * Returns which of the given row names exist, with their byte sizes.
	 *
	 * @param string   $store Store.
	 * @param string[] $names Row names.
	 * @return array<string, int> name => bytes.
	 */
	public function fetch_sizes( $store, array $names ) {
		global $wpdb;
		if ( ! $names ) {
			return array();
		}
		$s     = $this->schema( $store );
		$in    = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$sql   = "SELECT {$s['name']} AS name, LENGTH({$s['value']}) AS bytes FROM {$s['table']} WHERE {$s['where']} AND {$s['name']} IN ( {$in} )";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_values( $names ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found = array();
		foreach ( (array) $rows as $row ) {
			$found[ $row['name'] ] = (int) $row['bytes'];
		}
		return $found;
	}

	/**
	 * Fetches expired timeout rows after a cursor. Only strictly numeric timeouts match,
	 * so malformed values are never treated as expired.
	 *
	 * @param string   $store    Store.
	 * @param string[] $types    Transient types.
	 * @param int      $after_id Cursor.
	 * @param int      $limit    Batch size.
	 * @param int      $now      Current timestamp.
	 * @return array<int, array{id: int, name: string, timeout: int}>|\WP_Error
	 */
	public function fetch_expired_timeouts( $store, array $types, $after_id, $limit, $now ) {
		global $wpdb;
		$s        = $this->schema( $store );
		$patterns = array();
		if ( in_array( 'transient', $types, true ) ) {
			$patterns[] = $wpdb->esc_like( self::PREFIX_TRANSIENT_TIMEOUT ) . '%';
		}
		if ( in_array( 'site_transient', $types, true ) ) {
			$patterns[] = $wpdb->esc_like( self::PREFIX_SITE_TRANSIENT_TIMEOUT ) . '%';
		}
		if ( ! $patterns ) {
			return array();
		}
		$like_sql = implode( ' OR ', array_fill( 0, count( $patterns ), "{$s['name']} LIKE %s" ) );
		$args     = array_merge( array( (int) $after_id ), $patterns, array( (int) $now, (int) $limit ) );
		$sql      = "SELECT {$s['id']} AS id, {$s['name']} AS name, {$s['value']} AS timeout FROM {$s['table']} WHERE {$s['where']} AND {$s['id']} > %d AND ( {$like_sql} ) AND {$s['value']} REGEXP '^[0-9]{1,20}$' AND CAST({$s['value']} AS UNSIGNED) < %d ORDER BY {$s['id']} ASC LIMIT %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		if ( $wpdb->last_error ) {
			return new \WP_Error( 'thguard_db_error', __( 'Database query failed while selecting expired transients.', 'transient-heartbeat-guard' ) );
		}

		return array_map(
			static function ( $row ) {
				return array(
					'id'      => (int) $row['id'],
					'name'    => (string) $row['name'],
					'timeout' => (int) $row['timeout'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Atomically deletes a timeout row only if it is still expired at this moment.
	 *
	 * @param string $store        Store.
	 * @param string $timeout_name Timeout row name.
	 * @param int    $now          Current timestamp.
	 * @return int|false Rows deleted (0 or 1), false on database error.
	 */
	public function delete_timeout_if_expired( $store, $timeout_name, $now ) {
		global $wpdb;
		$s      = $this->schema( $store );
		$sql    = "DELETE FROM {$s['table']} WHERE {$s['where']} AND {$s['name']} = %s AND {$s['value']} REGEXP '^[0-9]{1,20}$' AND CAST({$s['value']} AS UNSIGNED) < %d";
		$result = $wpdb->query( $wpdb->prepare( $sql, $timeout_name, (int) $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( false === $result ) {
			return false;
		}
		if ( $result > 0 ) {
			$this->flush_cache( $store, $timeout_name );
		}
		return (int) $result;
	}

	/**
	 * Deletes a value row through the options API so object caches stay consistent.
	 *
	 * @param string $store      Store.
	 * @param string $value_name Value row name.
	 * @return bool True if a row was deleted.
	 */
	public function delete_value( $store, $value_name ) {
		if ( 'sitemeta' === $store ) {
			return delete_network_option( get_current_network_id(), $value_name );
		}
		return delete_option( $value_name );
	}

	/**
	 * Clears cached copies of a row deleted with raw SQL.
	 *
	 * @param string $store Store.
	 * @param string $name  Row name.
	 * @return void
	 */
	private function flush_cache( $store, $name ) {
		if ( 'sitemeta' === $store ) {
			wp_cache_delete( get_current_network_id() . ':' . $name, 'site-options' );
			return;
		}
		wp_cache_delete( $name, 'options' );
		$alloptions = wp_load_alloptions();
		if ( is_array( $alloptions ) && isset( $alloptions[ $name ] ) ) {
			unset( $alloptions[ $name ] );
			wp_cache_set( 'alloptions', $alloptions, 'options' );
		}
	}

	/**
	 * Counts transient rows that are autoloaded (options table only).
	 *
	 * @return int|null Null on error.
	 */
	public function count_autoloaded_transient_rows() {
		global $wpdb;
		$autoload = function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes' );
		$in       = implode( ',', array_fill( 0, count( $autoload ), '%s' ) );
		$args     = array_merge(
			array(
				$wpdb->esc_like( self::PREFIX_TRANSIENT ) . '%',
				$wpdb->esc_like( self::PREFIX_SITE_TRANSIENT ) . '%',
			),
			$autoload
		);
		$sql      = "SELECT COUNT(*) FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND autoload IN ( {$in} )";
		$count    = $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return null === $count ? null : (int) $count;
	}
}
