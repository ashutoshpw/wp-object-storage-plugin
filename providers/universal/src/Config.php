<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal;

final class Config {

	public const OPTION = 'wp_object_universal';
	/** @return array{bucket:string,region:string,endpoint:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} */
	public static function get(): array {
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$region   = self::value( 'WP_OBJECT_UNIVERSAL_REGION', 'AWS_REGION', $stored, 'region' );
		$endpoint = self::value( 'WP_OBJECT_UNIVERSAL_ENDPOINT', 'S3_ENDPOINT', $stored, 'endpoint' );
		$config = array(
			'bucket'         => self::value( 'WP_OBJECT_UNIVERSAL_BUCKET', 'S3_BUCKET', $stored, 'bucket' ),
			'region'         => $region,
			'endpoint'       => untrailingslashit( $endpoint ),
			'prefix'         => trim( (string) ( $stored['prefix'] ?? '' ), '/' ),
			'cdn_url'        => untrailingslashit( (string) ( $stored['cdn_url'] ?? '' ) ),
			'private'        => (bool) ( $stored['private'] ?? false ),
			'signed_url_ttl' => min( 86400, max( 60, (int) ( $stored['signed_url_ttl'] ?? 3600 ) ) ),
		);
		/** @var array{bucket:string,region:string,endpoint:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} $config */
		return apply_filters( 'wp_object_provider_config', $config, 'universal' );
	}
	public static function active(): bool {
		$active = defined( 'WP_OBJECT_ACTIVE_PROVIDER' ) ? (string) constant( 'WP_OBJECT_ACTIVE_PROVIDER' ) : (string) getenv( 'WP_OBJECT_ACTIVE_PROVIDER' );
		return 'universal' === strtolower( $active );
	}
	public static function validEndpoint( string $endpoint ): bool {
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false; }
		if ( isset( $parts['path'] ) && ! in_array( $parts['path'], array( '', '/' ), true ) ) {
			return false; }
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		return '' !== $host && false !== filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME );
	}
	/** @param array<string,mixed> $stored */
	private static function value( string $constant, string $environment, array $stored, string $key ): string {
		if ( defined( $constant ) ) {
			return trim( (string) constant( $constant ) ); }
		$value = getenv( $environment );
		return false !== $value ? trim( $value ) : trim( (string) ( $stored[ $key ] ?? '' ) );
	}
}
