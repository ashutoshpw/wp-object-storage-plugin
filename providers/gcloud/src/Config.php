<?php

declare(strict_types=1);

namespace Ashutosh\WPObject\GCloud;

final class Config {

	public const OPTION = 'wp_object_gcloud';

	/** @return array{bucket:string,project_id:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$config = array(
			'bucket'         => self::value( 'WP_OBJECT_GCLOUD_BUCKET', 'GOOGLE_CLOUD_BUCKET', $stored, 'bucket' ),
			'project_id'     => self::value( 'WP_OBJECT_GCLOUD_PROJECT_ID', 'GOOGLE_CLOUD_PROJECT', $stored, 'project_id' ),
			'prefix'         => trim( (string) ( $stored['prefix'] ?? '' ), '/' ),
			'cdn_url'        => untrailingslashit( (string) ( $stored['cdn_url'] ?? '' ) ),
			'private'        => (bool) ( $stored['private'] ?? false ),
			'signed_url_ttl' => min( 86400, max( 60, (int) ( $stored['signed_url_ttl'] ?? 3600 ) ) ),
		);

		/** @var array{bucket:string,project_id:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} $config */
		return apply_filters( 'wp_object_provider_config', $config, 'gcloud' );
	}

	public static function active(): bool {
		$active = defined( 'WP_OBJECT_ACTIVE_PROVIDER' ) ? (string) constant( 'WP_OBJECT_ACTIVE_PROVIDER' ) : (string) getenv( 'WP_OBJECT_ACTIVE_PROVIDER' );
		return 'gcloud' === strtolower( $active );
	}

	/** @param array<string,mixed> $stored */
	private static function value( string $constant, string $environment, array $stored, string $key ): string {
		if ( defined( $constant ) ) {
			return trim( (string) constant( $constant ) );
		}
		$value = getenv( $environment );
		return false !== $value ? trim( $value ) : trim( (string) ( $stored[ $key ] ?? '' ) );
	}
}
