<?php
/**
 * WP-CLI commands.
 *
 * @package WpObjectIbmCloud
 */

namespace WpObjectIbmCloud;

defined( 'ABSPATH' ) || exit;

final class Cli {
	public static function register( Plugin $plugin ): void {
		foreach ( array( 'offload', 'verify', 'cleanup-local', 'restore', 'retry-deletes' ) as $command ) {
			\WP_CLI::add_command(
				'wp-object ' . Plugin::PROVIDER . ' ' . $command,
				static function ( array $args, array $assoc ) use ( $plugin, $command ): void {
					self::run( $plugin, $command, $args, $assoc );
				}
			);
		}
	}

	private static function run( Plugin $plugin, string $command, array $args, array $assoc ): void {
		if ( 'retry-deletes' === $command ) {
			$result = $plugin->retry_deletions();
			if ( 0 < $result['remaining'] ) {
				\WP_CLI::error( sprintf( '%d remote deletion(s) remain queued.', $result['remaining'] ) );
			}
			\WP_CLI::success( sprintf( 'Retried %d queued remote deletion(s).', $result['retried'] ) );
			return;
		}
		$ids = self::ids( $args, $assoc );
		if ( empty( $ids ) ) {
			\WP_CLI::error( 'Provide an attachment ID or --all.' );
		}
		if ( 'cleanup-local' === $command ) {
			$unverified = array_values( array_filter( $ids, static fn ( int $id ): bool => ! $plugin->verify( $id ) ) );
			if ( $unverified ) {
				\WP_CLI::error( 'Attachments failed remote integrity verification; no local files were removed: ' . implode( ', ', $unverified ) );
			}
		}
		$failed = 0;
		foreach ( $ids as $id ) {
			if ( 'offload' === $command ) {
				$ok = $plugin->offload( $id );
			} elseif ( 'verify' === $command ) {
				$ok = $plugin->verify( $id );
			} elseif ( 'restore' === $command ) {
				$ok = $plugin->restore( $id );
			} else {
				$files = $plugin->cleanup_local( $id, isset( $assoc['execute'] ) );
				$ok    = ! empty( $files );
				foreach ( $files as $file ) {
					\WP_CLI::line( ( isset( $assoc['execute'] ) ? 'Deleted ' : 'Would delete ' ) . $file );
				}
			}
			$ok ? \WP_CLI::log( "$command succeeded for attachment $id." ) : ++$failed;
		}
		$failed ? \WP_CLI::error( "$failed attachment(s) failed." ) : \WP_CLI::success( "$command complete." );
	}

	private static function ids( array $args, array $assoc ): array {
		if ( isset( $assoc['all'] ) ) {
			return get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'posts_per_page' => -1 ) );
		}
		return array_values( array_filter( array_map( static fn ( mixed $id ): int => absint( $id ), $args ) ) );
	}
}
