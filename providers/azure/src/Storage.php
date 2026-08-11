<?php

namespace WpObjectAzure;

use AzureOss\Identity\DefaultAzureCredential;
use AzureOss\Storage\Blob\BlobServiceClient;
use AzureOss\Storage\Blob\Models\BlobHttpHeaders;
use AzureOss\Storage\Blob\Models\UploadBlobOptions;
use AzureOss\Storage\Blob\Sas\BlobSasBuilder;
use AzureOss\Storage\Blob\Sas\BlobSasPermissions;
use GuzzleHttp\Psr7\Uri;

final class Storage {
	private BlobServiceClient $service;

	/** @param array<string, mixed> $config */
	public function __construct( private array $config ) {
		if ( '' !== Config::connection_string() ) {
			$this->service = BlobServiceClient::fromConnectionString( Config::connection_string() );
			return;
		}
		$account_url = Config::account_url();
		if ( '' === $account_url ) {
			throw new \RuntimeException( 'Azure account endpoint is not configured.' );
		}
		$uri           = new Uri( $account_url );
		$this->service = new BlobServiceClient( $uri, '' !== $uri->getQuery() ? null : new DefaultAzureCredential() );
	}

	/** @return array{etag:string,sha256:string} */
	public function put( string $path, string $key, string $content_type ): array {
		$sha256 = hash_file( 'sha256', $path );
		$stream = fopen( $path, 'rb' );
		if ( false === $sha256 || false === $stream ) {
			throw new \RuntimeException( 'Unable to read the local media file.' ); }
		$blob = $this->blob( $key );
		try {
			$blob->upload( $stream, new UploadBlobOptions( httpHeaders: new BlobHttpHeaders( contentType: $content_type ) ) );
			$blob->setMetadata( array( 'sha256' => $sha256 ) );
		} finally {
			fclose( $stream );
		}
		$properties = $blob->getProperties();
		return array(
			'etag'   => null === $properties->eTag ? '' : trim( (string) $properties->eTag, '"' ),
			'sha256' => $sha256,
		);
	}

	/** @return array{size:int,sha256:string}|null */
	public function stat( string $key ): ?array {
		try {
			$properties = $this->blob( $key )->getProperties();
			return array(
				'size'   => $properties->contentLength,
				'sha256' => strtolower( (string) ( $properties->metadata['sha256'] ?? '' ) ),
			);
		} catch ( \Throwable $error ) {
			return null;
		}
	}

	public function delete( string $key ): void {
		$this->blob( $key )->deleteIfExists();
	}

	public function download( string $key, string $path ): void {
		$result      = $this->blob( $key )->downloadStreaming();
		$destination = fopen( $path, 'wb' );
		if ( false === $destination ) {
			$result->content->close();
			throw new \RuntimeException( 'Unable to create the local media file.' );
		}
		try {
			while ( ! $result->content->eof() ) {
				if ( false === fwrite( $destination, $result->content->read( 1048576 ) ) ) {
					throw new \RuntimeException( 'Unable to write the local media file.' );
				}
			}
		} finally {
			fclose( $destination );
			$result->content->close();
		}
	}

	public function url( string $key ): string {
		$blob = $this->blob( $key );
		if ( 'private' === $this->config['delivery_mode'] ) {
			if ( ! $blob->canGenerateSasUri() && '' !== $blob->uri->getQuery() ) {
				return (string) $blob->uri;
			}
			$builder = BlobSasBuilder::new()
				->setExpiresOn( new \DateTimeImmutable( '+' . absint( $this->config['signed_ttl'] ) . ' seconds' ) )
				->setPermissions( new BlobSasPermissions( read: true ) );
			return (string) $blob->generateSasUri( $builder );
		}
		if ( '' !== (string) $this->config['public_url'] ) {
			return trailingslashit( (string) $this->config['public_url'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
		}
		return (string) $blob->uri;
	}

	private function blob( string $key ): \AzureOss\Storage\Blob\BlobClient {
		return $this->service->getContainerClient( (string) $this->config['container'] )->getBlobClient( $key );
	}
}
