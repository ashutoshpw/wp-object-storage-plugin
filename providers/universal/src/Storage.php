<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal;

use Aws\S3\S3Client;
use RuntimeException;
class Storage {

	private ?S3Client $client = null;
	/** @param array{bucket:string,region:string,endpoint:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} $config */
	public function __construct( private array $config ) {}
	public function switchBlog( int $newBlogId = 0, int $previousBlogId = 0 ): void {
		$this->config = Config::get();
		$this->client = null; }
	public function configured(): bool {
		return '' !== $this->config['bucket'] && '' !== $this->config['region'] && Config::validEndpoint( $this->config['endpoint'] ); }
	/** @return array{etag:string,version:string} */
	public function upload( string $path, string $key, string $contentType, string $checksum ): array {
		$this->assertConfigured();
		$stream = fopen( $path, 'rb' );
		if ( false === $stream ) {
			throw new RuntimeException( 'Unable to read the local media file.' ); }
		try {
			$result = $this->client()->putObject(
				array(
					'Bucket'      => $this->config['bucket'],
					'Key'         => $key,
					'Body'        => $stream,
					'ContentType' => $contentType,
					'Metadata'    => self::objectMetadata( $checksum ),
				)
			);
			return array(
				'etag'    => trim( (string) ( $result['ETag'] ?? '' ), '"' ),
				'version' => (string) ( $result['VersionId'] ?? '' ),
			);
		} finally {
			fclose( $stream ); }
	}
	public function verify( string $key, int $size, string $checksum ): bool {
		$this->assertConfigured();
		try {
			$result   = $this->client()->headObject(
				array(
					'Bucket' => $this->config['bucket'],
					'Key'    => $key,
				)
			);
			return self::matchesHeadObject( $result->toArray(), $size, $checksum );
		} catch ( \Throwable ) {
			return false;
		}
	}
	/** @return array{wp-object-sha256:string} */
	public static function objectMetadata( string $checksum ): array {
		return array( 'wp-object-sha256' => $checksum );
	}
	/** @param array<string,mixed> $result S3 HeadObject response. */
	public static function matchesHeadObject( array $result, int $size, string $checksum ): bool {
		$metadata = is_array( $result['Metadata'] ?? null ) ? array_change_key_case( $result['Metadata'], CASE_LOWER ) : array();
		$remote   = is_string( $metadata['wp-object-sha256'] ?? null ) ? $metadata['wp-object-sha256'] : '';
		return (int) ( $result['ContentLength'] ?? -1 ) === $size && '' !== $checksum && hash_equals( $checksum, $remote );
	}
	public function delete( string $key ): void {
		$this->assertConfigured();
		$this->client()->deleteObject(
			array(
				'Bucket' => $this->config['bucket'],
				'Key'    => $key,
			)
		);
	}
	public function download( string $key, string $destination ): void {
		$this->assertConfigured();
		if ( ! is_dir( dirname( $destination ) ) && ! wp_mkdir_p( dirname( $destination ) ) ) {
			throw new RuntimeException( 'Unable to create the local upload directory.' ); }
		$this->client()->getObject(
			array(
				'Bucket' => $this->config['bucket'],
				'Key'    => $key,
				'SaveAs' => $destination,
			)
		);
	}
	public function url( string $key ): string {
		if ( $this->config['private'] ) {
			$request = $this->client()->createPresignedRequest(
				$this->client()->getCommand(
					'GetObject',
					array(
						'Bucket' => $this->config['bucket'],
						'Key'    => $key,
					)
				),
				'+' . $this->config['signed_url_ttl'] . ' seconds'
			);
			return (string) $request->getUri();
		}
		if ( '' !== $this->config['cdn_url'] ) {
			return $this->config['cdn_url'] . '/' . self::encodeKey( $key ); }
		throw new RuntimeException( 'Public delivery requires an explicit HTTPS CDN or public base URL.' );
	}
	public function test(): void {
		$this->assertConfigured();
		$this->client()->headBucket( array( 'Bucket' => $this->config['bucket'] ) );
	}
	private function client(): S3Client {
		if ( null === $this->client ) {
			$options = array(
				'version'                 => 'latest',
				'region'                  => $this->config['region'],
				'endpoint'                => $this->config['endpoint'],
				'signature_version'       => 'v4',
				'use_path_style_endpoint' => false,
			);
			if ( defined( 'WP_OBJECT_UNIVERSAL_ACCESS_KEY_ID' ) && defined( 'WP_OBJECT_UNIVERSAL_SECRET_ACCESS_KEY' ) ) {
				$options['credentials'] = array(
					'key'    => (string) constant( 'WP_OBJECT_UNIVERSAL_ACCESS_KEY_ID' ),
					'secret' => (string) constant( 'WP_OBJECT_UNIVERSAL_SECRET_ACCESS_KEY' ),
					'token'  => defined( 'WP_OBJECT_UNIVERSAL_SESSION_TOKEN' ) ? (string) constant( 'WP_OBJECT_UNIVERSAL_SESSION_TOKEN' ) : null,
				);
			}
			$this->client = new S3Client( $options );
		}
		return $this->client;
	}
	private function assertConfigured(): void {
		if ( ! $this->configured() ) {
			throw new RuntimeException( 'Universal S3-compatible bucket, region, or HTTPS endpoint is not configured or allowed.' ); }
	}
	private static function encodeKey( string $key ): string {
		return implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( $key, '/' ) ) ) ); }
}
