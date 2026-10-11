<?php
/**
 * Bounded identifier-list parsing shared by Connector read adapters.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Parse the `ids` collection parameter without accepting implicit coercions. */
final class Welldosu_Connector_Ids {

	/**
	 * Parse up to 100 positive, comma-separated object IDs.
	 *
	 * @param string $raw Raw `ids` query parameter.
	 * @return array<int>|WP_Error
	 */
	public static function parse( string $raw ): array|\WP_Error {
		if ( '' === trim( $raw ) ) {
			return array();
		}
		if ( ! preg_match( '/^\d+(?:,\d+)*$/', $raw ) ) {
			return new \WP_Error( 'welldosu_ids_invalid', __( 'ids must contain positive numeric identifiers.', 'well-done-suite-connector' ) );
		}

		$ids = array_map( 'absint', explode( ',', $raw ) );
		if ( in_array( 0, $ids, true ) ) {
			return new \WP_Error( 'welldosu_ids_invalid', __( 'ids must contain positive numeric identifiers.', 'well-done-suite-connector' ) );
		}
		$ids = array_values( array_unique( $ids ) );
		if ( count( $ids ) > 100 ) {
			return new \WP_Error( 'welldosu_ids_limit', __( 'ids may contain at most 100 identifiers.', 'well-done-suite-connector' ) );
		}

		return $ids;
	}
}
