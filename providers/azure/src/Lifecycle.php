<?php

namespace WpObjectAzure;

final class Lifecycle {
	/** @param mixed $manifest
	 *  @param callable(string): (array{size:int,sha256:string}|null) $stat
	 *  @return list<string>|null
	 */
	public static function plan( mixed $manifest, string $provider, callable $stat ): ?array {
		if ( ! Manifest::complete( $manifest, $provider ) ) {
			return null;
		}
		$relatives = array();
		foreach ( $manifest['objects'] as $relative => $object ) {
			$remote = $stat( $object['key'] );
			if ( ! is_array( $remote ) || $object['size'] !== $remote['size'] || ! hash_equals( $object['sha256'], strtolower( $remote['sha256'] ) ) ) {
				return null;
			}
			$relatives[] = $relative;
		}
		return $relatives;
	}

	/** @param list<int> $ids
	 *  @param callable(int): (?list<string>) $prepare
	 *  @param callable(int,list<string>): int $execute
	 *  @return array<int, int>|null
	 */
	public static function batch( array $ids, callable $prepare, callable $execute ): ?array {
		$plans = array();
		$valid = true;
		foreach ( $ids as $id ) {
			$plan = $prepare( $id );
			if ( null === $plan || array() === $plan ) {
				$valid = false;
				continue;
			}
			$plans[ $id ] = $plan;
		}
		if ( ! $valid ) {
			return null;
		}
		$results = array();
		foreach ( $plans as $id => $plan ) {
			$results[ $id ] = $execute( $id, $plan );
		}
		return $results;
	}

	/**
	 * Verify the complete remote set before performing any local deletion.
	 *
	 * @param mixed $manifest
	 * @param callable(string): (array{size:int,sha256:string}|null) $stat
	 * @param callable(string): bool $local_exists
	 * @param callable(string): void $delete_local
	 */
	public static function cleanup( mixed $manifest, string $provider, callable $stat, callable $local_exists, callable $delete_local, bool $execute ): int {
		$relatives = self::plan( $manifest, $provider, $stat );
		if ( null === $relatives ) {
			return 0;
		}
		return self::delete_local( $relatives, $local_exists, $delete_local, $execute );
	}

	/** @param list<string> $relatives
	 *  @param callable(string): bool $local_exists
	 *  @param callable(string): void $delete_local
	 */
	public static function delete_local( array $relatives, callable $local_exists, callable $delete_local, bool $execute ): int {
		$count = 0;
		foreach ( $relatives as $relative ) {
			if ( ! $local_exists( $relative ) ) {
				continue;
			}
			++$count;
			if ( $execute ) {
				$delete_local( $relative );
			}
		}
		return $count;
	}

	/** @param mixed $manifest
	 *  @param callable(string): (array{size:int,sha256:string}|null) $stat
	 */
	public static function verify( mixed $manifest, string $provider, callable $stat ): bool {
		return 0 < self::cleanup( $manifest, $provider, $stat, static fn (): bool => true, static function (): void {}, false );
	}
}
