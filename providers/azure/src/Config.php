<?php

namespace WpObjectAzure;

final class Config {
	public const OPTION = 'wp_object_azure_settings';

	/** @return array<string, mixed> */
	public static function all(): array {
		$stored = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$config = array_merge(
			array(
				'container'     => '',
				'prefix'        => '',
				'delivery_mode' => 'public',
				'public_url'    => '',
				'signed_ttl'    => 3600,
			),
			is_array( $stored ) ? $stored : array()
		);
		foreach ( array( 'container', 'prefix', 'delivery_mode', 'public_url', 'signed_ttl' ) as $key ) {
			$constant = 'WP_OBJECT_AZURE_' . strtoupper( $key );
			if ( defined( $constant ) ) {
				$config[ $key ] = constant( $constant ); }
		}
		/** @var array<string, mixed> $config */
		return apply_filters( 'wp_object_provider_config', $config, 'azure' );
	}

	public static function active(): bool {
		return defined( 'WP_OBJECT_ACTIVE_PROVIDER' ) && 'azure' === WP_OBJECT_ACTIVE_PROVIDER;
	}

	public static function connection_string(): string {
		if ( defined( 'WP_OBJECT_AZURE_CONNECTION_STRING' ) ) {
			return (string) WP_OBJECT_AZURE_CONNECTION_STRING; }
		$value = getenv( 'AZURE_STORAGE_CONNECTION_STRING' );
		return false === $value ? '' : $value;
	}

	public static function account_url(): string {
		return defined( 'WP_OBJECT_AZURE_ACCOUNT_URL' ) ? esc_url_raw( (string) WP_OBJECT_AZURE_ACCOUNT_URL, array( 'https' ) ) : '';
	}

	public static function private_delivery_supported(): bool {
		$connection = self::connection_string();
		if ( '' !== $connection && ( str_contains( $connection, 'AccountKey=' ) || str_contains( $connection, 'SharedAccessSignature=' ) || str_contains( $connection, 'UseDevelopmentStorage=true' ) ) ) {
			return true;
		}
		return '' !== (string) parse_url( self::account_url(), PHP_URL_QUERY );
	}

	/** @param array<string, mixed> $input
	 *  @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		return array(
			'container'     => sanitize_text_field( (string) ( $input['container'] ?? '' ) ),
			'prefix'        => trim( sanitize_text_field( (string) ( $input['prefix'] ?? '' ) ), '/' ),
			'delivery_mode' => isset( $input['delivery_mode'] ) && 'private' === $input['delivery_mode'] ? 'private' : 'public',
			'public_url'    => esc_url_raw( (string) ( $input['public_url'] ?? '' ), array( 'https' ) ),
			'signed_ttl'    => min( DAY_IN_SECONDS, max( 60, absint( $input['signed_ttl'] ?? 3600 ) ) ),
		);
	}

	public static function ready(): bool {
		$config         = self::all();
		$delivery_ready = 'private' === $config['delivery_mode'] ? self::private_delivery_supported() : '' !== $config['public_url'];
		return self::active() && ( '' !== self::connection_string() || '' !== self::account_url() ) && '' !== $config['container'] && $delivery_ready;
	}
}
