<?php
/**
 * IBM Cloud Object Storage adapter.
 *
 * @package WpObjectIbmCloud
 */

namespace WpObjectIbmCloud;

use RuntimeException;
use Throwable;

defined( 'ABSPATH' ) || exit;

class Provider {
	private array $config;
	private object $client;

	public function __construct( array $config ) {
		$this->config = $config;
		if ( empty( $config['bucket'] ) || empty( $config['access_key'] ) || empty( $config['secret_key'] ) ) {
			throw new RuntimeException( 'IBM Cloud Object Storage bucket and credentials are not configured.' );
		}
		if ( ! preg_match( '#^https://s3(?:\\.[a-z0-9-]+)*\\.cloud-object-storage\\.appdomain\\.cloud$#', $config['endpoint'] ) ) {
			throw new RuntimeException( 'The IBM Cloud Object Storage endpoint is not allowlisted.' );
		}
		$client_class = class_exists( __NAMESPACE__ . '\\Vendor\\Aws\\S3\\S3Client' ) ? __NAMESPACE__ . '\\Vendor\\Aws\\S3\\S3Client' : 'Aws\\S3\\S3Client';
		if ( ! class_exists( $client_class ) ) {
			throw new RuntimeException( 'The bundled AWS SDK is missing. Install production dependencies before activating the plugin.' );
		}
		$this->client = new $client_class(
			array(
				'version'                 => 'latest',
				'region'                  => $config['region'],
				'endpoint'                => $config['endpoint'],
				'use_path_style_endpoint' => false,
				'credentials'             => array(
					'key'    => $config['access_key'],
					'secret' => $config['secret_key'],
				),
				'http'                    => array(
					'connect_timeout' => 5,
					'timeout'         => 30,
					'verify'          => true,
				),
			)
		);
	}

	public function put( string $path, string $key, string $content_type ): array {
		$checksum = hash_file( 'sha256', $path );
		$stream   = fopen( $path, 'rb' );
		if ( ! is_string( $checksum ) || false === $stream ) {
			throw new RuntimeException( 'Unable to read the local media file.' );
		}
		try {
			$result = $this->client->putObject(
				array(
					'Bucket'      => $this->config['bucket'],
					'Key'         => $key,
					'Body'        => $stream,
					'ContentType' => $content_type,
					'Metadata'    => array( 'sha256' => $checksum ),
				)
			);
		} finally {
			fclose( $stream );
		}
		return array(
			'etag'     => trim( (string) ( $result['ETag'] ?? '' ), '"' ),
			'checksum' => $checksum,
		);
	}

	public function matches( string $key, int $size, string $checksum ): bool {
		try {
			$result = $this->client->headObject( array( 'Bucket' => $this->config['bucket'], 'Key' => $key ) );
			$remote_checksum = (string) ( $result['Metadata']['sha256'] ?? '' );
			return $size === (int) ( $result['ContentLength'] ?? -1 ) && '' !== $checksum && hash_equals( $checksum, $remote_checksum );
		} catch ( Throwable $error ) {
			if ( method_exists( $error, 'getStatusCode' ) && 404 === $error->getStatusCode() ) {
				return false;
			}
			throw $error;
		}
	}

	public function test(): void {
		$this->client->headBucket( array( 'Bucket' => $this->config['bucket'] ) );
	}

	public function delete( string $key ): void {
		$this->client->deleteObject( array( 'Bucket' => $this->config['bucket'], 'Key' => $key ) );
	}

	public function download( string $key, string $path ): void {
		$directory = dirname( $path );
		if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
			throw new RuntimeException( 'Unable to create the local uploads directory.' );
		}
		$this->client->getObject( array( 'Bucket' => $this->config['bucket'], 'Key' => $key, 'SaveAs' => $path ) );
	}

	public function delivery_url( string $key ): string {
		$base = trim( (string) $this->config['cdn_url'] );
		if ( 'public' === $this->config['delivery_mode'] && '' !== $base ) {
			return untrailingslashit( $base ) . '/' . self::encode_key( $key );
		}
		if ( 'private' !== $this->config['delivery_mode'] ) {
			throw new RuntimeException( 'Remote delivery is not configured.' );
		}
		$command = $this->client->getCommand( 'GetObject', array( 'Bucket' => $this->config['bucket'], 'Key' => $key ) );
		$request = $this->client->createPresignedRequest( $command, '+' . $this->config['signed_url_ttl'] . ' seconds' );
		return (string) $request->getUri();
	}

	private static function encode_key( string $key ): string {
		return implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
	}
}
