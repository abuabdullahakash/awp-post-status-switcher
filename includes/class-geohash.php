<?php
/**
 * Simple Geohash Encoding
 * Used to create Geohashes for the Custom Geo Table.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Geohash {
	/**
	 * Base32 encoding mapping for Geohash.
	 */
	const BASE32 = '0123456789bcdefghjkmnpqrstuvwxyz';

	/**
	 * Encode latitude/longitude into a Geohash string.
	 *
	 * @param float $latitude  The latitude.
	 * @param float $longitude The longitude.
	 * @param int   $precision The desired precision (length of the geohash). Default 12.
	 * @return string The Geohash.
	 */
	public static function encode( $latitude, $longitude, $precision = 12 ) {
		$lat_interval = array( -90.0, 90.0 );
		$lon_interval = array( -180.0, 180.0 );
		$geohash      = '';
		$is_even      = true;
		$bit          = 0;
		$ch           = 0;

		while ( strlen( $geohash ) < $precision ) {
			if ( $is_even ) {
				$mid = ( $lon_interval[0] + $lon_interval[1] ) / 2;
				if ( $longitude > $mid ) {
					$ch |= ( 1 << ( 4 - $bit ) );
					$lon_interval[0] = $mid;
				} else {
					$lon_interval[1] = $mid;
				}
			} else {
				$mid = ( $lat_interval[0] + $lat_interval[1] ) / 2;
				if ( $latitude > $mid ) {
					$ch |= ( 1 << ( 4 - $bit ) );
					$lat_interval[0] = $mid;
				} else {
					$lat_interval[1] = $mid;
				}
			}

			$is_even = ! $is_even;
			if ( $bit < 4 ) {
				$bit++;
			} else {
				$geohash .= self::BASE32[ $ch ];
				$bit = 0;
				$ch  = 0;
			}
		}

		return $geohash;
	}
}

