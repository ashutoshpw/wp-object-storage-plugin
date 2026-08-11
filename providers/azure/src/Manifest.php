<?php

namespace WpObjectAzure;

final class Manifest {
	/** @param mixed $manifest */
	public static function complete( mixed $manifest, string $provider ): bool {
		if ( ! is_array( $manifest ) || 1 !== ( $manifest['version'] ?? null ) || ( $manifest['provider'] ?? null ) !== $provider || 'complete' !== ( $manifest['status'] ?? null ) || empty( $manifest['objects'] ) || ! is_array( $manifest['objects'] ) ) {
			return false;
		}

		foreach ( $manifest['objects'] as $relative => $object ) {
			if ( ! is_string( $relative ) || '' === $relative || ! self::valid_object( $object ) ) {
				return false;
			}
		}
		return true;
	}

	/** @param mixed $manifest
	 *  @return array<string, mixed>|null
	 */
	public static function object( mixed $manifest, string $relative, string $provider ): ?array {
		if ( ! self::complete( $manifest, $provider ) ) {
			return null;
		}
		$object = $manifest['objects'][ $relative ] ?? null;
		return self::valid_object( $object ) ? $object : null;
	}

	/** @param array<string, mixed> $metadata
	 *  @param string|array{0:int,1:int} $size
	 *  @return array{relative:string,width:int,height:int,intermediate:bool}|null
	 */
	public static function image_variant( string $full_relative, array $metadata, string|array $size ): ?array {
		if ( 'full' === $size || ( is_array( $size ) && (int) ( $metadata['width'] ?? 0 ) === $size[0] && (int) ( $metadata['height'] ?? 0 ) === $size[1] ) ) {
			return array(
				'relative'     => $full_relative,
				'width'        => (int) ( $metadata['width'] ?? 0 ),
				'height'       => (int) ( $metadata['height'] ?? 0 ),
				'intermediate' => false,
			);
		}

		$candidate = is_string( $size ) ? ( $metadata['sizes'][ $size ] ?? null ) : null;
		if ( is_array( $size ) ) {
			$matches = array();
			foreach ( $metadata['sizes'] ?? array() as $item ) {
				if ( ! is_array( $item ) || empty( $item['file'] ) || 0 >= (int) ( $item['width'] ?? 0 ) || 0 >= (int) ( $item['height'] ?? 0 ) ) {
					continue;
				}
				$width  = (int) $item['width'];
				$height = (int) $item['height'];
				if ( $width === $size[0] && $height === $size[1] ) {
					$candidate = $item;
					break;
				}
				if ( $width <= $size[0] && $height <= $size[1] ) {
					$matches[ $width * $height ] = $item;
				}
			}
			if ( null === $candidate && $matches ) {
				ksort( $matches );
				$candidate = array_pop( $matches );
			}
		}
		if ( ! is_array( $candidate ) || empty( $candidate['file'] ) ) {
			return null;
		}
		$directory = dirname( $full_relative );
		return array(
			'relative'     => ( '.' === $directory ? '' : $directory . '/' ) . $candidate['file'],
			'width'        => (int) ( $candidate['width'] ?? 0 ),
			'height'       => (int) ( $candidate['height'] ?? 0 ),
			'intermediate' => true,
		);
	}

	public static function local_url( string $base_url, string $relative ): string {
		return rtrim( $base_url, '/' ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( $relative, '/' ) ) ) );
	}

	/** @param mixed $entry */
	private static function valid_object( mixed $entry ): bool {
		return is_array( $entry )
			&& 'uploaded' === ( $entry['status'] ?? null )
			&& is_string( $entry['key'] ?? null )
			&& '' !== $entry['key']
			&& is_int( $entry['size'] ?? null )
			&& 0 <= $entry['size']
			&& is_string( $entry['sha256'] ?? null )
			&& 1 === preg_match( '/\A[a-f0-9]{64}\z/', $entry['sha256'] );
	}
}
