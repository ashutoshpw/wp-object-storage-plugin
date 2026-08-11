<?php

namespace WpObjectAws;

final class Config {
	public const OPTION = 'wp_object_aws_settings';

	/** @return array<string, mixed> */
	public static function all(): array {
		$stored = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$stored = is_array( $stored ) ? $stored : array();
		$config = array_merge(
			array(
				'bucket'        => '',
				'region'        => 'us-east-1',
				'prefix'        => '',
				'delivery_mode' => 'public',
				'public_url'    => '',
				'signed_ttl'    => 3600,
				'endpoint'      => defined( 'WP_OBJECT_AWS_ENDPOINT' ) ? (string) WP_OBJECT_AWS_ENDPOINT : '',
			),
			$stored
		);

		foreach ( array( 'bucket', 'region', 'prefix', 'delivery_mode', 'public_url', 'signed_ttl' ) as $key ) {
			$constant = 'WP_OBJECT_AWS_' . strtoupper( $key );
			if ( defined( $constant ) ) {
				$config[ $key ] = constant( $constant );
			}
		}

		/** @var array<string, mixed> $config */
		return apply_filters( 'wp_object_provider_config', $config, 'aws' );
	}

	public static function active(): bool {
		return defined( 'WP_OBJECT_ACTIVE_PROVIDER' ) && 'aws' === WP_OBJECT_ACTIVE_PROVIDER;
	}

	/** @param array<string, mixed> $input
	 *  @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$mode = isset( $input['delivery_mode'] ) && 'private' === $input['delivery_mode'] ? 'private' : 'public';
		return array(
			'bucket'        => sanitize_text_field( (string) ( $input['bucket'] ?? '' ) ),
			'region'        => sanitize_text_field( (string) ( $input['region'] ?? 'us-east-1' ) ),
			'prefix'        => trim( sanitize_text_field( (string) ( $input['prefix'] ?? '' ) ), '/' ),
			'delivery_mode' => $mode,
			'public_url'    => esc_url_raw( (string) ( $input['public_url'] ?? '' ), array( 'https' ) ),
			'signed_ttl'    => min( DAY_IN_SECONDS, max( 60, absint( $input['signed_ttl'] ?? 3600 ) ) ),
		);
	}

	public static function ready(): bool {
		$config = self::all();
		return self::active() && '' !== $config['bucket'] && ( 'private' === $config['delivery_mode'] || '' !== $config['public_url'] );
	}
}
