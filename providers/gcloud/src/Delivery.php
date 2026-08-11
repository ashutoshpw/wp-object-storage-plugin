<?php

declare(strict_types=1);

namespace Ashutosh\WPObject\GCloud;

use Throwable;

final class Delivery {

	public function __construct( private readonly Storage $storage ) {
	}

	public function attachmentUrl( string $url, int $attachmentId ): string {
		return $this->rewrite( $url, $attachmentId );
	}

	/**
	 * @param array{0:string,1:int,2:int,3:bool}|false $downsize Existing short-circuit value.
	 * @param string|array{0:int,1:int}               $size     Requested image size.
	 * @return array{0:string,1:int,2:int,3:bool}|false
	 */
	public function imageDownsize( array|false $downsize, int $attachmentId, string|array $size ): array|false {
		if ( false !== $downsize ) {
			return $downsize;
		}
		if ( ! Config::active() || ! $this->storage->configured() ) {
			return false;
		}
		$metadata = wp_get_attachment_metadata( $attachmentId );
		$attached = get_attached_file( $attachmentId );
		if ( ! is_array( $metadata ) || ! is_string( $attached ) || '' === $attached ) {
			return $downsize;
		}
		$relative = $this->relativePath( $attached );
		if ( '' === $relative ) {
			return $downsize;
		}
		$width    = (int) $metadata['width'];
		$height   = (int) $metadata['height'];
		$isSized  = 'full' !== $size;
		if ( $isSized ) {
			$intermediate = image_get_intermediate_size( $attachmentId, $size );
			if ( ! is_array( $intermediate ) || empty( $intermediate['file'] ) ) {
				return $downsize;
			}
			$relative = ltrim( dirname( $relative ) . '/' . (string) $intermediate['file'], './' );
			$width    = (int) $intermediate['width'];
			$height   = (int) $intermediate['height'];
		}
		$local  = trailingslashit( (string) wp_get_upload_dir()['baseurl'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
		$remote = $this->remoteForRelative( $attachmentId, $relative );
		return array( $remote ?? $local, $width, $height, $isSized );
	}

	/**
	 * @param array<string,array<string,mixed>> $sources Source candidates.
	 * @param array<int,int>                    $sizeArray Requested dimensions.
	 * @param array<string,mixed>               $imageMeta Image metadata.
	 * @return array<string,array<string,mixed>>
	 */
	public function srcset( array $sources, array $sizeArray, string $imageSrc, array $imageMeta, int $attachmentId ): array {
		foreach ( $sources as &$source ) {
			if ( isset( $source['url'] ) && is_string( $source['url'] ) ) {
				$source['url'] = $this->rewrite( $source['url'], $attachmentId );
			}
		}
		return $sources;
	}

	/**
	 * @param array<string,mixed> $response Attachment response.
	 * @return array<string,mixed>
	 */
	public function prepare( array $response, object $attachment ): array {
		$id = isset( $attachment->ID ) ? (int) $attachment->ID : 0;
		foreach ( array( 'url', 'link' ) as $field ) {
			if ( isset( $response[ $field ] ) && is_string( $response[ $field ] ) ) {
				$response[ $field ] = $this->rewrite( $response[ $field ], $id );
			}
		}
		return $response;
	}

	/**
	 * Rewrite attachment URLs exposed by the REST API.
	 *
	 * @param \WP_REST_Response $response   REST response.
	 * @param \WP_Post          $attachment Attachment post.
	 * @param \WP_REST_Request  $request    REST request.
	 */
	public function rest( \WP_REST_Response $response, \WP_Post $attachment, \WP_REST_Request $request ): \WP_REST_Response {
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		if ( isset( $data['source_url'] ) && is_string( $data['source_url'] ) ) {
			$data['source_url'] = $this->rewrite( $data['source_url'], (int) $attachment->ID );
		}
		if ( isset( $data['media_details']['sizes'] ) && is_array( $data['media_details']['sizes'] ) ) {
			foreach ( $data['media_details']['sizes'] as &$size ) {
				if ( is_array( $size ) && isset( $size['source_url'] ) && is_string( $size['source_url'] ) ) {
					$size['source_url'] = $this->rewrite( $size['source_url'], (int) $attachment->ID );
				}
			}
		}
		$response->set_data( $data );
		return $response;
	}

	private function rewrite( string $url, int $attachmentId ): string {
		if ( ! Config::active() ) {
			return $url;
		}
		$manifest = Media::manifest( $attachmentId );
		if ( 'complete' !== ( $manifest['status'] ?? '' ) || empty( $manifest['objects'] ) || ! is_array( $manifest['objects'] ) ) {
			return $url;
		}
		$uploads = wp_get_upload_dir();
		$baseurl = trailingslashit( (string) $uploads['baseurl'] );
		if ( ! str_starts_with( $url, $baseurl ) ) {
			return $url;
		}
		$relative = rawurldecode( strtok( substr( $url, strlen( $baseurl ) ), '?' ) ?: '' );
		return $this->remoteForRelative( $attachmentId, $relative ) ?? $url;
	}

	private function remoteForRelative( int $attachmentId, string $relative ): ?string {
		if ( ! Config::active() ) {
			return null;
		}
		$manifest = Media::manifest( $attachmentId );
		$object   = 'complete' === ( $manifest['status'] ?? '' ) && is_array( $manifest['objects'] ?? null )
			? ( $manifest['objects'][ $relative ] ?? null )
			: null;
		if ( ! is_array( $object ) || 'uploaded' !== ( $object['status'] ?? '' ) || empty( $object['key'] ) ) {
			return null;
		}
		try {
			$key = (string) $object['key'];
			return (string) apply_filters( 'wp_object_delivery_url', $this->storage->url( $key ), $key, $attachmentId, 'gcloud' );
		} catch ( Throwable ) {
			return null;
		}
	}

	private function relativePath( string $path ): string {
		$base = trailingslashit( wp_normalize_path( (string) wp_get_upload_dir()['basedir'] ) );
		$path = wp_normalize_path( $path );
		return str_starts_with( $path, $base ) ? ltrim( substr( $path, strlen( $base ) ), '/' ) : '';
	}
}
