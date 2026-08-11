<?php

namespace WpObjectAzure;

final class Cli {
	public function __construct( private Plugin $plugin ) {}

	/** Offload attachment media. ## OPTIONS [<ids>...] [--all]
	 * @param list<int|string> $args Attachment IDs.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function offload( array $args, array $assoc ): void {
		$this->each( $args, $assoc, fn ( int $id ): bool => $this->plugin->offload( $id ) ); }
	/** Verify every recorded remote object. ## OPTIONS [<ids>...] [--all]
	 * @param list<int|string> $args Attachment IDs.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function verify( array $args, array $assoc ): void {
		$this->each( $args, $assoc, fn ( int $id ): bool => $this->plugin->verify( $id ) ); }
	/** Remove verified local copies. Dry-run unless --execute is supplied. ## OPTIONS [<ids>...] [--all] [--execute]
	 * @param list<int|string> $args Attachment IDs.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function cleanup_local( array $args, array $assoc ): void {
		$execute = isset( $assoc['execute'] );
		$ids     = $this->attachment_ids( $args, $assoc );
		$failed  = array();
		$results = Lifecycle::batch(
			$ids,
			function ( int $id ) use ( &$failed ): ?array {
				try {
					$plan = $this->plugin->prepare_cleanup( $id );
					if ( null === $plan || array() === $plan ) {
						$failed[] = $id;
					}
					return $plan;
				} catch ( \Throwable $error ) {
					$failed[] = $id;
					\WP_CLI::warning( sprintf( 'Attachment %d preflight failed; provider details were redacted.', $id ) );
					return null;
				}
			},
			function ( int $id, array $plan ) use ( $execute ): int {
				return $this->plugin->execute_cleanup_plan( $plan, $execute, $id );
			}
		);
		if ( null === $results ) {
			\WP_CLI::error( 'Cleanup preflight failed; no local files were deleted. Failed attachment IDs: ' . implode( ', ', $failed ) );
		}
		foreach ( $results as $id => $count ) {
			\WP_CLI::log( sprintf( '%s attachment %d: %d file(s)', $execute ? 'Cleaned' : 'Would clean', $id, $count ) );
		}
		\WP_CLI::success( sprintf( 'Processed %d attachment(s).', count( $ids ) ) );
	}
	/** Restore missing local copies. ## OPTIONS [<ids>...] [--all]
	 * @param list<int|string> $args Attachment IDs.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function restore( array $args, array $assoc ): void {
		$this->each(
			$args,
			$assoc,
			function ( int $id ): bool {
				$count = $this->plugin->restore( $id );
				if ( null === $count ) {
					return false;
				}
				\WP_CLI::log( sprintf( 'Restored attachment %d: %d file(s)', $id, $count ) );
				return true;
			}
		); }

	/** Retry the durable remote deletion ledger while protecting active keys.
	 * @param list<int|string> $args Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function retry_deletes( array $args, array $assoc ): void {
		$count = $this->plugin->retry_deletions();
		\WP_CLI::success( sprintf( 'Deleted %d queued remote object(s).', $count ) );
	}

	/** @param list<int|string> $args Attachment IDs.
	 * @param array<string, mixed> $assoc Named arguments.
	 * @param callable(int): bool $operation Operation.
	 */
	private function each( array $args, array $assoc, callable $operation ): void {
		$ids    = $this->attachment_ids( $args, $assoc );
		$failed = array();
		foreach ( $ids as $id ) {
			try {
				if ( ! $operation( (int) $id ) ) {
					$failed[] = $id;
				}
			} catch ( \Throwable $error ) {
				$failed[] = $id;
				\WP_CLI::warning( sprintf( 'Attachment %d failed; provider details were redacted.', $id ) ); }
		}
		if ( $failed ) {
			\WP_CLI::error( 'Failed attachment IDs: ' . implode( ', ', $failed ) ); }
		\WP_CLI::success( sprintf( 'Processed %d attachment(s).', count( $ids ) ) );
	}

	/** @param list<int|string> $args Attachment IDs.
	 *  @param array<string, mixed> $assoc Named arguments.
	 *  @return list<int>
	 */
	private function attachment_ids( array $args, array $assoc ): array {
		$ids = array_map( 'absint', $args );
		if ( isset( $assoc['all'] ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
		}
		if ( empty( $ids ) ) {
			\WP_CLI::error( 'Provide attachment IDs or --all.' ); }
		return array_values( array_map( 'intval', $ids ) );
	}
}
