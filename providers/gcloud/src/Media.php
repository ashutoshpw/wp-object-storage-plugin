<?php

declare(strict_types=1);

namespace Ashutosh\WPObject\GCloud;

use Throwable;

final class Media {

	public const META = '_wp_object_gcloud_manifest';

	public function __construct( private readonly Storage $storage ) {
	}

	/** @return mixed */
	public function reconcile( mixed $metadata, int $attachmentId ): mixed {
		if ( ! is_array( $metadata ) || ! Config::active() || ! $this->storage->configured() ) {
			return $metadata;
		}
		$files   = $this->files( $attachmentId, $metadata );
		$old     = self::manifest( $attachmentId );
		$objects = array();
		$stale   = is_array( $old['stale_objects'] ?? null ) ? $old['stale_objects'] : array();
		foreach ( $files as $relative => $path ) {
			if ( ! is_readable( $path ) ) {
				$existing = $old['objects'][ $relative ] ?? null;
				if ( is_array( $existing ) && ! empty( $existing['key'] ) ) {
					$objects[ $relative ] = $existing;
				}
				continue;
			}
			$checksum = hash_file( 'sha256', $path ) ?: '';
			$size     = (int) filesize( $path );
			$key      = $this->key( $relative, $attachmentId );
			$existing = $old['objects'][ $relative ] ?? null;
			if ( $this->reusable( $existing, $key, $size, $checksum ) ) {
				$objects[ $relative ] = $existing;
				continue;
			}
			try {
				$filetype             = wp_check_filetype( $path );
				$contentType          = is_string( $filetype['type'] ) ? $filetype['type'] : 'application/octet-stream';
				$result               = $this->storage->upload( $path, $key, $contentType, $checksum );
				$objects[ $relative ] = array(
					'key'         => $key,
					'size'        => $size,
					'contentType' => $contentType,
					'checksum'    => $checksum,
					'etag'        => $result['etag'],
					'generation'  => $result['generation'],
					'status'      => 'uploaded',
				);
				if ( is_array( $existing ) && ! empty( $existing['key'] ) && $existing['key'] !== $key ) {
					$stale[] = $existing;
				}
				do_action( 'wp_object_offloaded', $attachmentId, $key, $objects[ $relative ], 'gcloud' );
			} catch ( Throwable $error ) {
				$objects[ $relative ] = array(
					'key'      => $key,
					'size'     => $size,
					'checksum' => $checksum,
					'status'   => 'failed',
					'error'    => 'remote_write_failed',
				);
				if ( is_array( $existing ) && ! empty( $existing['key'] ) && $existing['key'] !== $key ) {
					$stale[] = $existing;
				}
				$objects = array_replace( (array) ( $old['objects'] ?? array() ), $objects );
				update_post_meta(
					$attachmentId,
					self::META,
					array(
						'version'    => 1,
						'provider'   => 'gcloud',
						'objects'    => $objects,
						'stale_objects' => $stale,
						'status'     => 'failed',
						'last_error' => 'remote_write_failed',
						'updated_at' => gmdate( 'c' ),
					)
				);
				do_action( 'wp_object_offload_failed', $attachmentId, $key, 'remote_write_failed', 'gcloud', $error );
				return $metadata;
			}
		}
		foreach ( array_diff( array_keys( (array) ( $old['objects'] ?? array() ) ), array_keys( $objects ) ) as $removed ) {
			$stale[] = $old['objects'][ $removed ];
		}
		$remaining_stale = array();
		$active_keys     = array_values(
			array_filter(
				array_map( static fn ( array $object ): string => (string) ( $object['key'] ?? '' ), $objects )
			)
		);
		$this->retryDeletionLedger( $active_keys );
		foreach ( $stale as $stale_object ) {
			if ( ! is_array( $stale_object ) || empty( $stale_object['key'] ) ) {
				continue;
			}
			if ( in_array( (string) $stale_object['key'], $active_keys, true ) ) {
				continue;
			}
			if ( ! $this->deleteRemote( (string) $stale_object['key'], $attachmentId ) ) {
				$remaining_stale[] = $stale_object;
			}
		}
		$status = array() === $remaining_stale ? 'complete' : 'cleanup_failed';
		update_post_meta(
			$attachmentId,
			self::META,
			array(
				'version'    => 1,
				'provider'   => 'gcloud',
				'objects'    => $objects,
				'stale_objects' => $remaining_stale,
				'status'     => $status,
				'last_error' => 'complete' === $status ? null : 'remote_delete_failed',
				'updated_at' => gmdate( 'c' ),
			)
		);
		return $metadata;
	}

	public function delete( int $attachmentId ): void {
		$this->retryDeletes();
		$manifest  = self::manifest( $attachmentId );
		$remaining = array();
		$candidates = array_merge( (array) ( $manifest['objects'] ?? array() ), (array) ( $manifest['stale_objects'] ?? array() ) );
		foreach ( $candidates as $relative => $object ) {
			if ( ! is_array( $object ) || empty( $object['key'] ) ) {
				continue;
			}
			try {
				$this->storage->delete( (string) $object['key'] );
				DeletionLedger::forget( 'gcloud', (string) $object['key'] );
				do_action( 'wp_object_deleted', $attachmentId, (string) $object['key'], 'gcloud' );
			} catch ( Throwable $error ) {
				DeletionLedger::record( 'gcloud', (string) $object['key'] );
				$remaining[ $relative ] = $object;
				do_action( 'wp_object_offload_failed', $attachmentId, (string) $object['key'], 'remote_delete_failed', 'gcloud', $error );
			}
		}
		if ( array() === $remaining ) {
			delete_post_meta( $attachmentId, self::META );
		} else {
			update_post_meta(
				$attachmentId,
				self::META,
				array(
					'version'    => 1,
					'provider'   => 'gcloud',
					'objects'    => $remaining,
					'status'     => 'delete_failed',
					'last_error' => 'remote_delete_failed',
					'updated_at' => gmdate( 'c' ),
				)
			);
		}
	}

	/** @return array{retried:int,remaining:int} */
	public function retryDeletes(): array {
		$active = array();
		foreach (
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'fields'         => 'ids',
					'posts_per_page' => -1,
				)
			) as $attachmentId
		) {
			foreach ( (array) ( self::manifest( (int) $attachmentId )['objects'] ?? array() ) as $object ) {
				if ( is_array( $object ) && ! empty( $object['key'] ) ) {
					$active[] = (string) $object['key'];
				}
			}
		}
		return $this->retryDeletionLedger( array_values( array_unique( $active ) ) );
	}

	/** @param list<string> $activeKeys
	 * @return array{retried:int,remaining:int}
	 */
	private function retryDeletionLedger( array $activeKeys ): array {
		foreach ( get_posts(
			array(
				'post_type' => 'attachment',
				'post_status' => 'inherit',
				'fields' => 'ids',
				'posts_per_page' => -1,
			)
		) as $attachmentId ) {
			foreach ( (array) ( self::manifest( (int) $attachmentId )['objects'] ?? array() ) as $object ) {
				if ( is_array( $object ) && ! empty( $object['key'] ) ) {
					$activeKeys[] = (string) $object['key']; }
			}
		}
		$activeKeys = array_values( array_unique( $activeKeys ) );
		return DeletionLedger::retry(
			'gcloud',
			function ( string $key ): void {
				$this->storage->delete( $key );
			},
			$activeKeys
		);
	}

	public function restoreMissingSource( mixed $file, int $attachmentId ): mixed {
		if ( ! is_string( $file ) || '' === $file || is_file( $file ) || ! $this->shouldRestoreSource( $file, $attachmentId ) ) {
			return $file;
		}
		$relative = $this->relativePath( $file );
		if ( '' === $relative ) {
			return $file;
		}
		$manifest = self::manifest( $attachmentId );
		$object   = 'complete' === ( $manifest['status'] ?? '' ) ? ( $manifest['objects'][ $relative ] ?? null ) : null;
		if ( ! is_array( $object ) || 'uploaded' !== ( $object['status'] ?? '' ) || empty( $object['key'] ) ) {
			return $file;
		}
		$this->restoreObject( $file, $object, $attachmentId );
		return $file;
	}

	public function restore( int $attachmentId ): bool {
		$manifest = self::manifest( $attachmentId );
		if ( 'complete' !== ( $manifest['status'] ?? '' ) || empty( $manifest['objects'] ) || ! is_array( $manifest['objects'] ) ) {
			return false;
		}
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) );
		foreach ( $manifest['objects'] as $relative => $object ) {
			if ( ! is_array( $object ) || 'uploaded' !== ( $object['status'] ?? '' ) || empty( $object['key'] ) || empty( $object['checksum'] ) || ! isset( $object['size'] ) ) {
				return false;
			}
			$path = wp_normalize_path( $base . ltrim( (string) $relative, '/' ) );
			if ( ! str_starts_with( $path, $base ) || str_contains( (string) $relative, '../' ) ) {
				return false;
			}
			if ( ! is_file( $path ) && ! $this->restoreObject( $path, $object, $attachmentId ) ) {
				return false;
			}
		}
		delete_post_meta( $attachmentId, '_wp_object_local_cleanup' );
		return true;
	}

	/** @return array<string,mixed> */
	public static function manifest( int $attachmentId ): array {
		$manifest = get_post_meta( $attachmentId, self::META, true );
		return is_array( $manifest ) ? $manifest : array();
	}

	public function verified( int $attachmentId ): bool {
		$manifest = self::manifest( $attachmentId );
		if ( 'complete' !== ( $manifest['status'] ?? '' ) || empty( $manifest['objects'] ) || ! is_array( $manifest['objects'] ) ) {
			return false;
		}
		foreach ( $manifest['objects'] as $object ) {
			if (
				! is_array( $object )
				|| 'uploaded' !== ( $object['status'] ?? '' )
				|| empty( $object['key'] )
				|| ! $this->storage->verify( (string) $object['key'], (int) ( $object['size'] ?? -1 ), (string) ( $object['checksum'] ?? '' ) )
			) {
				return false;
			}
		}
		return true;
	}

	private function reusable( mixed $existing, string $key, int $size, string $checksum ): bool {
		return is_array( $existing )
			&& 'uploaded' === ( $existing['status'] ?? '' )
			&& ( $existing['key'] ?? '' ) === $key
			&& (int) ( $existing['size'] ?? -1 ) === $size
			&& '' !== $checksum
			&& hash_equals( (string) ( $existing['checksum'] ?? '' ), $checksum )
			&& $this->storage->verify( $key, $size, $checksum );
	}

	private function deleteRemote( string $key, int $attachmentId ): bool {
		try {
			$this->storage->delete( $key );
			DeletionLedger::forget( 'gcloud', $key );
			do_action( 'wp_object_deleted', $attachmentId, $key, 'gcloud' );
			return true;
		} catch ( Throwable $error ) {
			DeletionLedger::record( 'gcloud', $key );
			do_action( 'wp_object_offload_failed', $attachmentId, $key, 'remote_delete_failed', 'gcloud', $error );
			return false;
		}
	}

	private function shouldRestoreSource( string $file, int $attachmentId ): bool {
		$explicit = (bool) apply_filters( 'wp_object_restore_missing_local_source', false, $attachmentId, $file, 'gcloud' );
		if ( $explicit ) {
			return true;
		}
		if ( 'gcloud' !== get_post_meta( $attachmentId, '_wp_object_local_cleanup', true ) ) {
			return false;
		}
		if ( ! wp_doing_ajax() || ! current_user_can( 'upload_files' ) ) {
			return false;
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';
		return in_array( $action, array( 'image-editor', 'regeneratethumbnail' ), true );
	}

	/** @param array<string,mixed> $object */
	private function restoreObject( string $destination, array $object, int $attachmentId ): bool {
		$directory = dirname( $destination );
		if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
			return false;
		}
		$temporary = tempnam( $directory, '.wp-object-restore-' );
		if ( false === $temporary ) {
			return false;
		}
		try {
			$this->storage->download( (string) $object['key'], $temporary );
			$size     = filesize( $temporary );
			$checksum = hash_file( 'sha256', $temporary );
			if ( (int) ( $object['size'] ?? -1 ) !== $size || ! is_string( $checksum ) || ! hash_equals( (string) ( $object['checksum'] ?? '' ), $checksum ) ) {
				throw new \RuntimeException( 'Restored object failed integrity verification.' );
			}
			if ( ! rename( $temporary, $destination ) ) {
				throw new \RuntimeException( 'Unable to publish restored media file.' );
			}
			return true;
		} catch ( Throwable $error ) {
			do_action( 'wp_object_offload_failed', $attachmentId, (string) $object['key'], 'restore_failed', 'gcloud', $error );
			return false;
		} finally {
			if ( is_file( $temporary ) ) {
				wp_delete_file( $temporary );
			}
		}
	}

	/**
	 * @param array<string,mixed> $metadata Attachment metadata.
	 * @return array<string,string>
	 */
	private function files( int $attachmentId, array $metadata ): array {
		$attached = get_attached_file( $attachmentId );
		if ( ! is_string( $attached ) || '' === $attached ) {
			return array();
		}
		$uploads   = wp_get_upload_dir();
		$base      = wp_normalize_path( (string) $uploads['basedir'] );
		$directory = dirname( $attached );
		$paths     = array( $attached );
		foreach ( (array) ( $metadata['sizes'] ?? array() ) as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) ) {
				$paths[] = $directory . '/' . $size['file'];
			}
		}
		$backup_sizes = get_post_meta( $attachmentId, '_wp_attachment_backup_sizes', true );
		foreach ( is_array( $backup_sizes ) ? $backup_sizes : array() as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) ) {
				$paths[] = $directory . '/' . $size['file'];
			}
		}
		if ( ! empty( $metadata['original_image'] ) ) {
			$paths[] = $directory . '/' . $metadata['original_image'];
		}
		$files = array();
		foreach ( array_unique( $paths ) as $path ) {
			$normalized = wp_normalize_path( (string) $path );
			if ( str_starts_with( $normalized, trailingslashit( $base ) ) ) {
				$files[ ltrim( substr( $normalized, strlen( $base ) ), '/' ) ] = $normalized;
			}
		}
		return $files;
	}

	private function key( string $relative, int $attachmentId ): string {
		$config = Config::get();
		$site   = is_multisite() ? (string) get_current_blog_id() : '1';
		$key    = trim( $config['prefix'] . '/sites/' . $site . '/attachments/' . $attachmentId . '/' . ltrim( $relative, '/' ), '/' );
		return (string) apply_filters( 'wp_object_object_key', $key, $relative, $attachmentId, 'gcloud' );
	}

	private function relativePath( string $path ): string {
		$base = trailingslashit( wp_normalize_path( (string) wp_get_upload_dir()['basedir'] ) );
		$path = wp_normalize_path( $path );
		return str_starts_with( $path, $base ) ? ltrim( substr( $path, strlen( $base ) ), '/' ) : '';
	}
}
