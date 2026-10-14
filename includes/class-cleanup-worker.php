<?php
/**
 * Deletes validated transient pairs.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Performs the actual deletions with expiration re-verified at delete time.
 *
 * The timeout row is removed first with a conditional DELETE that only matches if
 * the timeout is still numeric and in the past. If another request renewed the
 * transient after the scan, nothing is deleted. Only after the timeout row is gone
 * is the value row removed through the options API (keeping object caches in sync).
 */
class Cleanup_Worker {

	/**
	 * Repository.
	 *
	 * @var Transient_Repository
	 */
	private $repo;

	/**
	 * Constructor.
	 *
	 * @param Transient_Repository $repo Repository.
	 */
	public function __construct( Transient_Repository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Deletes pairs of value and timeout rows.
	 *
	 * @param string $store Store.
	 * @param array  $pairs List of array{value: string, timeout: string}.
	 * @param int    $now   Timestamp used for re-verification.
	 * @return array<int, array{name: string, outcome: string, reason: string, bytes: int}>
	 */
	public function delete_pairs( $store, array $pairs, $now ) {
		if ( ! $pairs ) {
			return array();
		}
		$names = array();
		foreach ( $pairs as $pair ) {
			$names[] = $pair['value'];
			$names[] = $pair['timeout'];
		}
		$sizes   = $this->repo->fetch_sizes( $store, $names );
		$results = array();

		foreach ( $pairs as $pair ) {
			$results[] = $this->delete_pair( $store, $pair['value'], $pair['timeout'], $now, $sizes );
		}
		return $results;
	}

	/**
	 * Deletes one pair.
	 *
	 * @param string $store        Store.
	 * @param string $value_name   Value row name.
	 * @param string $timeout_name Timeout row name.
	 * @param int    $now          Timestamp.
	 * @param array  $sizes        Byte sizes keyed by row name.
	 * @return array{name: string, outcome: string, reason: string, bytes: int}
	 */
	private function delete_pair( $store, $value_name, $timeout_name, $now, array $sizes ) {
		$result = array(
			'name'    => $value_name,
			'outcome' => 'skipped',
			'reason'  => '',
			'bytes'   => 0,
		);

		$deleted = $this->repo->delete_timeout_if_expired( $store, $timeout_name, $now );

		if ( false === $deleted ) {
			$result['outcome'] = 'failed';
			$result['reason']  = 'db_error';
			return $result;
		}

		if ( 0 === $deleted ) {
			$still            = $this->repo->fetch_values( $store, array( $timeout_name ) );
			$result['reason'] = $still ? 'renewed' : 'gone';
			return $result;
		}

		$timeout_bytes = isset( $sizes[ $timeout_name ] ) ? $sizes[ $timeout_name ] : 0;
		$value_bytes   = isset( $sizes[ $value_name ] ) ? $sizes[ $value_name ] : 0;

		if ( ! isset( $sizes[ $value_name ] ) ) {
			$result['outcome'] = 'orphan_removed';
			$result['name']    = $timeout_name;
			$result['bytes']   = $timeout_bytes;
			return $result;
		}

		$this->repo->delete_value( $store, $value_name );

		if ( $this->repo->fetch_sizes( $store, array( $value_name ) ) ) {
			$result['outcome'] = 'failed';
			$result['reason']  = 'value_delete_failed';
			return $result;
		}

		$result['outcome'] = 'removed';
		$result['bytes']   = $timeout_bytes + $value_bytes;
		return $result;
	}
}
