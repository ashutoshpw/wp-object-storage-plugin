<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\OVH;

final class Config {

	public const OPTION = 'wp_object_ovh';
	/** @return array{bucket:string,region:string,endpoint:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} */
	public static function get(): array {
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$region   = self::value( 'WP_OBJECT_OVH_REGION', 'AWS_REGION', $stored, 'region' );
		$endpoint = self::value( 'WP_OBJECT_OVH_ENDPOINT', 'OVH_S3_ENDPOINT', $stored, 'endpoint' );
		if ( '' === $endpoint && '' !== $region ) {
			$endpoint = 'https://s3.' . $region . '.io.cloud.ovh.net'; }
		$config = array(
			'bucket'         => self::value( 'WP_OBJECT_OVH_BUCKET', 'OVH_S3_BUCKET', $stored, 'bucket' ),
			'region'         => $region,
			'endpoint'       => untrailingslashit( $endpoint ),
			'prefix'         => trim( (string) ( $stored['prefix'] ?? '' ), '/' ),
			'cdn_url'        => untrailingslashit( (string) ( $stored['cdn_url'] ?? '' ) ),
			'private'        => (bool) ( $stored['private'] ?? false ),
			'signed_url_ttl' => min( 86400, max( 60, (int) ( $stored['signed_url_ttl'] ?? 3600 ) ) ),
		);
		/** @var array{bucket:string,region:string,endpoint:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} $config */
		return apply_filters( 'wp_object_provider_config', $config, 'ovh' );
	}
	public static function active(): bool {
		$active = defined( 'WP_OBJECT_ACTIVE_PROVIDER' ) ? (string) constant( 'WP_OBJECT_ACTIVE_PROVIDER' ) : (string) getenv( 'WP_OBJECT_ACTIVE_PROVIDER' );
		return 'ovh' === strtolower( $active );
	}
	public static function validEndpoint( string $endpoint ): bool {
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false; }
		if ( isset( $parts['path'] ) && ! in_array( $parts['path'], array( '', '/' ), true ) ) {
			return false; }
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		return str_ends_with( $host, '.cloud.ovh.net' ) && ( str_starts_with( $host, 's3.' ) || str_contains( $host, '.s3.' ) );
	}
	/** @param array<string,mixed> $stored */
	private static function value( string $constant, string $environment, array $stored, string $key ): string {
		if ( defined( $constant ) ) {
			return trim( (string) constant( $constant ) ); }
		$value = getenv( $environment );
		return false !== $value ? trim( $value ) : trim( (string) ( $stored[ $key ] ?? '' ) );
	}
}
