<?php

namespace WpObjectAws;

use Aws\S3\S3Client;
use Throwable;

final class Storage {
	private S3Client $client;

	/** @param array<string, mixed> $config */
	public function __construct( private array $config ) {
		$args = array(
			'version' => 'latest',
			'region'  => (string) $config['region'],
		);
		if ( ! empty( $config['endpoint'] ) ) {
			$args['endpoint']                = $config['endpoint'];
			$args['use_path_style_endpoint'] = true;
		}
		if ( defined( 'WP_OBJECT_AWS_ACCESS_KEY_ID' ) && defined( 'WP_OBJECT_AWS_SECRET_ACCESS_KEY' ) ) {
			$args['credentials'] = array(
				'key'    => (string) WP_OBJECT_AWS_ACCESS_KEY_ID,
				'secret' => (string) WP_OBJECT_AWS_SECRET_ACCESS_KEY,
				'token'  => defined( 'WP_OBJECT_AWS_SESSION_TOKEN' ) ? (string) WP_OBJECT_AWS_SESSION_TOKEN : null,
			);
		}
		$this->client = new S3Client( $args );
	}

	/** @return array{etag:string,sha256:string} */
	public function put( string $path, string $key, string $content_type ): array {
		$sha256 = hash_file( 'sha256', $path );
		$stream = fopen( $path, 'rb' );
		if ( false === $sha256 || false === $stream ) {
			throw new \RuntimeException( 'Unable to read the local media file.' );
		}
		try {
			$result = $this->client->putObject(
				array(
					'Bucket'      => $this->config['bucket'],
					'Key'         => $key,
					'Body'        => $stream,
					'ContentType' => $content_type,
					'Metadata'    => array( 'sha256' => $sha256 ),
				)
			);
		} finally {
			fclose( $stream );
		}
		return array(
			'etag'   => trim( (string) ( $result['ETag'] ?? '' ), '"' ),
			'sha256' => $sha256,
		);
	}

	/** @return array{size:int,sha256:string}|null */
	public function stat( string $key ): ?array {
		try {
			$result   = $this->client->headObject(
				array(
					'Bucket' => $this->config['bucket'],
					'Key'    => $key,
				)
			);
			$metadata = $result['Metadata'] ?? array();
			return array(
				'size'   => (int) ( $result['ContentLength'] ?? -1 ),
				'sha256' => strtolower( (string) ( $metadata['sha256'] ?? '' ) ),
			);
		} catch ( Throwable $error ) {
			return null;
		}
	}

	public function delete( string $key ): void {
		$this->client->deleteObject(
			array(
				'Bucket' => $this->config['bucket'],
				'Key'    => $key,
			)
		);
	}

	public function download( string $key, string $path ): void {
		$this->client->getObject(
			array(
				'Bucket' => $this->config['bucket'],
				'Key'    => $key,
				'SaveAs' => $path,
			)
		);
	}

	public function url( string $key ): string {
		if ( 'private' === $this->config['delivery_mode'] ) {
			$command = $this->client->getCommand(
				'GetObject',
				array(
					'Bucket' => $this->config['bucket'],
					'Key'    => $key,
				)
			);
			return (string) $this->client->createPresignedRequest( $command, '+' . absint( $this->config['signed_ttl'] ) . ' seconds' )->getUri();
		}
		return trailingslashit( (string) $this->config['public_url'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
	}
}
