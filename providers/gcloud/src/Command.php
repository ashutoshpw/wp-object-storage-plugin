<?php

declare(strict_types=1);

namespace Ashutosh\WPObject\GCloud;

use WP_CLI;

final class Command {

	public function __construct( private readonly Media $media, private readonly Storage $storage ) {
	}

	/**
	 * @param list<string>        $args  Positional arguments.
	 * @param array<string,mixed> $assoc Associative arguments.
	 */
	public function offload( array $args, array $assoc ): void {
		if ( ! Config::active() || ! $this->storage->configured() ) {
			WP_CLI::error( 'Google Cloud provider is inactive or not configured.' );
		}
		$failed = array();
		foreach ( $this->ids( $args, $assoc ) as $id ) {
			$metadata = wp_get_attachment_metadata( $id );
			if ( is_array( $metadata ) ) {
				$this->media->reconcile( $metadata, $id );
				if ( $this->media->verified( $id ) ) {
					WP_CLI::log( "Offloaded attachment {$id}." );
					continue;
				}
			}
			$failed[] = $id;
		}
		if ( $failed ) {
			WP_CLI::error( 'Failed attachment IDs: ' . implode( ', ', $failed ) );
		}
		WP_CLI::success( 'Offload complete.' );
	}

	/**
	 * @param list<string>        $args  Positional arguments.
	 * @param array<string,mixed> $assoc Associative arguments.
	 */
	public function verify( array $args, array $assoc ): void {
		$failed = 0;
		foreach ( $this->ids( $args, $assoc ) as $id ) {
			if ( ! $this->media->verified( $id ) ) {
				++$failed;
				WP_CLI::warning( "Attachment {$id} failed remote integrity verification." );
			}
		}
		$failed ? WP_CLI::error( "{$failed} attachments failed verification." ) : WP_CLI::success( 'All recorded objects passed integrity verification.' );
	}

	/**
	 * @param list<string>        $args  Positional arguments.
	 * @param array<string,mixed> $assoc Associative arguments.
	 */
	public function cleanup_local( array $args, array $assoc ): void {
		$execute = isset( $assoc['execute'] );
		$ids     = $this->ids( $args, $assoc );
		$failed  = array_values( array_filter( $ids, fn ( int $id ): bool => ! $this->media->verified( $id ) ) );
		if ( $failed ) {
			WP_CLI::error( 'Attachments failed remote integrity verification; no local files were removed: ' . implode( ', ', $failed ) );
		}
		foreach ( $ids as $id ) {
			$manifest = Media::manifest( $id );
			foreach ( (array) ( $manifest['objects'] ?? array() ) as $relative => $object ) {
				if ( ! is_array( $object ) ) {
					continue;
				}
				$uploads = wp_get_upload_dir();
				$path    = trailingslashit( (string) $uploads['basedir'] ) . $relative;
				WP_CLI::log( ( $execute ? 'Removing ' : 'Would remove ' ) . $path );
				if ( $execute && is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
			if ( $execute ) {
				update_post_meta( $id, '_wp_object_local_cleanup', 'gcloud' );
			}
		}
		WP_CLI::success( $execute ? 'Verified local files removed.' : 'Dry run complete; pass --execute to remove files.' );
	}

	/**
	 * @param list<string>        $args  Positional arguments.
	 * @param array<string,mixed> $assoc Associative arguments.
	 */
	public function restore( array $args, array $assoc ): void {
		$failed = array();
		foreach ( $this->ids( $args, $assoc ) as $id ) {
			if ( ! $this->media->restore( $id ) ) {
				$failed[] = $id;
			}
		}
		if ( $failed ) {
			WP_CLI::error( 'Restore failed for attachment IDs: ' . implode( ', ', $failed ) );
		}
		WP_CLI::success( 'Restore complete.' );
	}

	/** Retry durable remote deletions for the current site.
	 * @param list<string>        $args  Positional arguments.
	 * @param array<string,mixed> $assoc Associative arguments.
	 */
	public function retry_deletes( array $args, array $assoc ): void {
		$result = $this->media->retryDeletes();
		if ( 0 < $result['remaining'] ) {
			WP_CLI::error( sprintf( '%d remote deletion(s) remain queued.', $result['remaining'] ) );
		}
		WP_CLI::success( sprintf( 'Retried %d queued remote deletion(s).', $result['retried'] ) );
	}

	/**
	 * @param list<string>        $args  Positional arguments.
	 * @param array<string,mixed> $assoc Associative arguments.
	 * @return list<int>
	 */
	private function ids( array $args, array $assoc ): array {
		if ( isset( $assoc['all'] ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'fields'         => 'ids',
					'posts_per_page' => -1,
				)
			);
			return array_map( 'intval', $ids );
		}
		$ids = array_values( array_filter( array_map( 'intval', $args ) ) );
		if ( array() === $ids ) {
			WP_CLI::error( 'Provide one or more attachment IDs or pass --all.' );
		}
		return $ids;
	}
}
