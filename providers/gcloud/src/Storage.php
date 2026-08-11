<?php

declare(strict_types=1);

namespace Ashutosh\WPObject\GCloud;

use DateTimeImmutable;
use Google\Cloud\Storage\StorageClient;
use RuntimeException;

class Storage {

	private ?StorageClient $client = null;

	/** @param array{bucket:string,project_id:string,prefix:string,cdn_url:string,private:bool,signed_url_ttl:int} $config */
	public function __construct( private array $config ) {
	}

	public function switchBlog( int $newBlogId = 0, int $previousBlogId = 0 ): void {
		$this->config = Config::get();
		$this->client = null;
	}

	public function configured(): bool {
		return '' !== $this->config['bucket'];
	}

	/** @return array{etag:string,generation:string} */
	public function upload( string $path, string $key, string $contentType, string $checksum ): array {
		$this->assertConfigured();
		$stream = fopen( $path, 'rb' );
		if ( false === $stream ) {
			throw new RuntimeException( 'Unable to read the local media file.' );
		}
		try {
			$object = $this->client()->bucket( $this->config['bucket'] )->upload(
				$stream,
				array(
					'name'     => $key,
					'metadata' => self::objectMetadata( $contentType, $checksum ),
				)
			);
			$info   = $object->info();
			return array(
				'etag'       => trim( (string) ( $info['etag'] ?? '' ), '"' ),
				'generation' => (string) ( $info['generation'] ?? '' ),
			);
		} finally {
			fclose( $stream );
		}
	}

	public function verify( string $key, int $size, string $checksum ): bool {
		try {
			$this->assertConfigured();
			$object = $this->client()->bucket( $this->config['bucket'] )->object( $key );
			if ( ! $object->exists() ) {
				return false;
			}
			return self::matchesObjectInfo( $object->info(), $size, $checksum );
		} catch ( \Throwable ) {
			return false;
		}
	}

	/** @return array{contentType:string,metadata:array{wp-object-sha256:string}} */
	public static function objectMetadata( string $contentType, string $checksum ): array {
		return array(
			'contentType' => $contentType,
			'metadata'    => array( 'wp-object-sha256' => $checksum ),
		);
	}

	/** @param array<string,mixed> $info Google Cloud object resource metadata. */
	public static function matchesObjectInfo( array $info, int $size, string $checksum ): bool {
		$metadata = is_array( $info['metadata'] ?? null ) ? $info['metadata'] : array();
		$remote   = is_string( $metadata['wp-object-sha256'] ?? null ) ? $metadata['wp-object-sha256'] : '';
		return (int) ( $info['size'] ?? -1 ) === $size && '' !== $checksum && hash_equals( $checksum, $remote );
	}

	public function delete( string $key ): void {
		$object = $this->client()->bucket( $this->config['bucket'] )->object( $key );
		if ( $object->exists() ) {
			$object->delete();
		}
	}

	public function download( string $key, string $destination ): void {
		$this->assertConfigured();
		$directory = dirname( $destination );
		if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
			throw new RuntimeException( 'Unable to create the local upload directory.' );
		}
		$this->client()->bucket( $this->config['bucket'] )->object( $key )->downloadToFile( $destination );
	}

	public function url( string $key ): string {
		if ( $this->config['private'] ) {
			return (string) $this->client()->bucket( $this->config['bucket'] )->object( $key )->signedUrl(
				new DateTimeImmutable( '+' . $this->config['signed_url_ttl'] . ' seconds' ),
				array( 'version' => 'v4' )
			);
		}
		if ( '' !== $this->config['cdn_url'] ) {
			return $this->config['cdn_url'] . '/' . self::encodeKey( $key );
		}
		throw new RuntimeException( 'Public delivery requires an explicit HTTPS CDN or public base URL.' );
	}

	public function test(): void {
		$this->assertConfigured();
		$this->client()->bucket( $this->config['bucket'] )->info();
	}

	private function client(): StorageClient {
		if ( null === $this->client ) {
			$options = array();
			if ( '' !== $this->config['project_id'] ) {
				$options['projectId'] = $this->config['project_id'];
			}
			$this->client = new StorageClient( $options );
		}
		return $this->client;
	}

	private function assertConfigured(): void {
		if ( ! $this->configured() ) {
			throw new RuntimeException( 'Google Cloud Storage bucket is not configured.' );
		}
	}

	private static function encodeKey( string $key ): string {
		return implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( $key, '/' ) ) ) );
	}
}
