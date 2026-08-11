<?php

namespace WpObjectAzure\Tests;

use PHPUnit\Framework\TestCase;
use WpObjectAzure\Lifecycle;
use WpObjectAzure\DeletionLedger;
use WpObjectAzure\LocalRestore;
use WpObjectAzure\Manifest;
use WpObjectAzure\ObjectState;

final class ManifestLifecycleTest extends TestCase {
	public function test_image_variants_follow_wordpress_best_fit_selection(): void {
		$metadata = array(
			'width'  => 1200,
			'height' => 800,
			'sizes'  => array(
				'thumbnail' => array(
					'file'   => 'photo-150x150.jpg',
					'width'  => 150,
					'height' => 150,
				),
				'medium'    => array(
					'file'   => 'photo-300x200.jpg',
					'width'  => 300,
					'height' => 200,
				),
			),
		);
		self::assertSame( '2026/08/photo.jpg', Manifest::image_variant( '2026/08/photo.jpg', $metadata, 'full' )['relative'] );
		self::assertSame( '2026/08/photo-300x200.jpg', Manifest::image_variant( '2026/08/photo.jpg', $metadata, 'medium' )['relative'] );
		self::assertSame( '2026/08/photo-300x200.jpg', Manifest::image_variant( '2026/08/photo.jpg', $metadata, array( 300, 200 ) )['relative'] );
		self::assertSame( '2026/08/photo-300x200.jpg', Manifest::image_variant( '2026/08/photo.jpg', $metadata, array( 301, 200 ) )['relative'] );
		self::assertSame( '2026/08/photo-150x150.jpg', Manifest::image_variant( '2026/08/photo.jpg', $metadata, array( 299, 200 ) )['relative'] );
	}

	public function test_partial_manifest_cannot_supply_any_delivery_object(): void {
		$manifest           = $this->manifest();
		$manifest['status'] = 'failed';
		$manifest['objects']['2026/08/photo-300x200.jpg']['status'] = 'failed';
		self::assertNull( Manifest::object( $manifest, '2026/08/photo.jpg', 'azure' ) );
		self::assertSame( 'https://example.test/uploads/2026/08/photo-300x200.jpg', Manifest::local_url( 'https://example.test/uploads', '2026/08/photo-300x200.jpg' ) );
		self::assertSame( 'https://example.test/uploads/2026/08/photo%20copy.jpg', Manifest::local_url( 'https://example.test/uploads/', '2026/08/photo copy.jpg' ) );
		self::assertNull( Manifest::object( $this->manifest(), '2026/08/missing.jpg', 'azure' ) );
	}

	public function test_size_or_hash_mismatch_prevents_all_local_deletion(): void {
		foreach ( array( 'size', 'sha256' ) as $mismatch ) {
			$deleted      = array();
			$local_checks = 0;
			$count        = Lifecycle::cleanup(
				$this->manifest(),
				'azure',
				function ( string $key ) use ( $mismatch ): array {
					$second = str_contains( $key, '300x200' );
					return array(
						'size'   => $second && 'size' === $mismatch ? 99 : ( $second ? 5 : 10 ),
						'sha256' => $second && 'sha256' === $mismatch ? str_repeat( 'c', 64 ) : ( $second ? str_repeat( 'b', 64 ) : str_repeat( 'a', 64 ) ),
					);
				},
				function () use ( &$local_checks ): bool {
					++$local_checks;
					return true; },
				function ( string $relative ) use ( &$deleted ): void {
					$deleted[] = $relative; },
				true
			);
			self::assertSame( 0, $count );
			self::assertSame( 0, $local_checks );
			self::assertSame( array(), $deleted );
		}
	}

	public function test_cleanup_verifies_every_remote_before_deleting(): void {
		$events = array();
		$count  = Lifecycle::cleanup(
			$this->manifest(),
			'azure',
			function ( string $key ) use ( &$events ): array {
				$events[] = 'stat:' . $key;
				return str_contains( $key, '300x200' ) ? array(
					'size'   => 5,
					'sha256' => str_repeat( 'b', 64 ),
				) : array(
					'size'   => 10,
					'sha256' => str_repeat( 'a', 64 ),
				);
			},
			static fn (): bool => true,
			function ( string $relative ) use ( &$events ): void {
				$events[] = 'delete:' . $relative; },
			true
		);
		self::assertSame( 2, $count );
		self::assertStringStartsWith( 'stat:', $events[0] );
		self::assertStringStartsWith( 'stat:', $events[1] );
		self::assertStringStartsWith( 'delete:', $events[2] );
	}

	public function test_batch_cleanup_preflights_every_id_before_any_deletion(): void {
		$events = array();
		$result = Lifecycle::batch(
			array( 10, 20, 30 ),
			function ( int $id ) use ( &$events ): ?array {
				$events[] = 'prepare:' . $id;
				return 20 === $id ? null : array( '2026/08/photo.jpg' );
			},
			function ( int $id, array $plan ) use ( &$events ): int {
				$events[] = 'delete:' . $id;
				return count( $plan );
			}
		);
		self::assertNull( $result );
		self::assertSame( array( 'prepare:10', 'prepare:20', 'prepare:30' ), $events );

		$events = array();
		$result = Lifecycle::batch(
			array( 10, 20 ),
			function ( int $id ) use ( &$events ): array {
				$events[] = 'prepare:' . $id;
				return array( (string) $id );
			},
			function ( int $id, array $plan ) use ( &$events ): int {
				$events[] = 'delete:' . $id;
				return count( $plan );
			}
		);
		self::assertSame(
			array(
				10 => 1,
				20 => 1,
			),
			$result
		);
		self::assertSame( array( 'prepare:10', 'prepare:20', 'delete:10', 'delete:20' ), $events );
	}

	public function test_key_rotation_never_deletes_an_active_key(): void {
		$old     = array(
			'photo' => array(
				'key'    => 'old-key',
				'status' => 'uploaded',
			),
		);
		$current = array(
			'photo' => array(
				'key'    => 'new-key',
				'status' => 'uploaded',
			),
		);
		$stale   = ObjectState::stale_after_success( $old, $current, array( array( 'key' => 'new-key' ) ) );
		self::assertSame( array( 'old-key' ), array_column( $stale, 'key' ) );
	}

	public function test_delete_failures_remain_retryable(): void {
		$deleted   = array();
		$remaining = ObjectState::cleanup(
			array( array( 'key' => 'good' ), array( 'key' => 'bad' ), array( 'key' => 'active' ) ),
			array( 'active' ),
			function ( string $key ) use ( &$deleted ): void {
				$deleted[] = $key;
				if ( 'bad' === $key ) {
					throw new \RuntimeException( 'test' );
				}
			}
		);
		self::assertSame( array( 'good', 'bad' ), $deleted );
		self::assertSame( 'bad', $remaining[0]['key'] );
		self::assertSame( 'cleanup_failed', $remaining[0]['status'] );
	}

	public function test_upload_failure_preserves_prior_and_stale_references(): void {
		$old    = array(
			'photo' => array(
				'key'    => 'old-key',
				'status' => 'uploaded',
			),
			'thumb' => array(
				'key'    => 'old-thumb',
				'status' => 'uploaded',
			),
		);
		$result = ObjectState::preserve_failure(
			$old,
			array(
				'photo' => array(
					'key'    => 'new-key',
					'status' => 'uploaded',
				),
			),
			array(
				array(
					'key'    => 'older-stale',
					'status' => 'cleanup_failed',
				),
			),
			'failed-new-thumb'
		);
		self::assertSame( array( 'photo', 'thumb' ), array_keys( $result['objects'] ) );
		self::assertSame( 'new-key', $result['objects']['photo']['key'] );
		self::assertSame( 'old-thumb', $result['objects']['thumb']['key'] );
		self::assertSame( array( 'older-stale', 'old-key', 'failed-new-thumb' ), array_column( $result['stale_objects'], 'key' ) );
	}

	public function test_missing_metadata_derivative_keeps_prior_remote_object_active(): void {
		$old       = array(
			'2026/08/photo.jpg'         => array(
				'key'    => 'main-old',
				'status' => 'uploaded',
			),
			'2026/08/photo-300x200.jpg' => array(
				'key'    => 'medium-old',
				'status' => 'uploaded',
			),
		);
		$preserved = ObjectState::preserve_missing_desired(
			$old,
			array( '2026/08/photo.jpg', '2026/08/photo-300x200.jpg' ),
			array( '2026/08/photo.jpg' )
		);
		$current   = array_replace(
			$preserved,
			array(
				'2026/08/photo.jpg' => array(
					'key'    => 'main-new',
					'status' => 'uploaded',
				),
			)
		);
		self::assertSame( 'medium-old', $current['2026/08/photo-300x200.jpg']['key'] );
		self::assertSame( array( 'main-old' ), array_column( ObjectState::stale_after_success( $old, $current, array() ), 'key' ) );
	}

	public function test_restore_requires_explicit_cleanup_and_complete_exact_object(): void {
		self::assertNull( LocalRestore::object( $this->manifest(), 'azure', '2026/08/photo.jpg', false ) );
		self::assertSame( '2026/08/photo.jpg', LocalRestore::object( $this->manifest(), 'azure', '2026/08/photo.jpg', true )['key'] );
		$failed           = $this->manifest();
		$failed['status'] = 'failed';
		self::assertNull( LocalRestore::object( $failed, 'azure', '2026/08/photo.jpg', true ) );
	}

	public function test_deletion_ledger_is_provider_site_and_active_key_safe(): void {
		$state     = DeletionLedger::record_state( array(), 'azure', 7, 'queued' );
		$state     = DeletionLedger::record_state( $state, 'azure', 7, 'active' );
		$deleted   = array();
		$remaining = DeletionLedger::retry_state(
			$state,
			'azure',
			7,
			array( 'active' ),
			function ( string $key ) use ( &$deleted ): void {
				$deleted[] = $key;
			}
		);
		self::assertSame( array( 'queued' ), $deleted );
		self::assertSame( array( 'active' ), array_column( $remaining, 'key' ) );
	}

	public function test_cross_attachment_active_keys_protect_ledger_retry(): void {
		$manifests = array(
			array(
				'provider' => 'azure',
				'objects'  => array( 'other.jpg' => array( 'key' => 'other-active' ) ),
			),
		);
		$active    = DeletionLedger::active_keys( $manifests, 'azure', array( 'inflight-active' ) );
		$state     = DeletionLedger::record_state( array(), 'azure', 7, 'other-active' );
		$deleted   = array();
		$remaining = DeletionLedger::retry_state(
			$state,
			'azure',
			7,
			$active,
			function ( string $key ) use ( &$deleted ): void {
				$deleted[] = $key;
			}
		);
		self::assertSame( array(), $deleted );
		self::assertSame( array( 'other-active' ), array_column( $remaining, 'key' ) );
	}

	public function test_default_keys_isolate_attachments_with_same_relative_path(): void {
		$first  = ObjectState::default_key( 'media', '2026/08/photo.jpg', 10, 'sites/2/' );
		$second = ObjectState::default_key( 'media', '2026/08/photo.jpg', 11, 'sites/2/' );
		self::assertSame( 'sites/2/media/attachments/10/2026/08/photo.jpg', $first );
		self::assertNotSame( $first, $second );
	}

	public function test_owned_manifest_remains_deletable_when_provider_is_inactive(): void {
		self::assertFalse( \WpObjectAzure\Config::active() );
		self::assertTrue( ObjectState::owned_manifest( $this->manifest(), 'azure' ) );
		self::assertFalse( ObjectState::owned_manifest( $this->manifest(), 'aws' ) );
	}

	public function test_restore_requires_complete_manifest_and_atomic_integrity(): void {
		$failed           = $this->manifest();
		$failed['status'] = 'failed';
		self::assertNull( LocalRestore::complete_objects( $failed, 'azure' ) );

		$path = tempnam( sys_get_temp_dir(), 'wp-object-azure-' );
		self::assertIsString( $path );
		unlink( $path );
		$entry = array(
			'size'   => 4,
			'sha256' => hash( 'sha256', 'good' ),
		);
		self::assertFalse(
			LocalRestore::download_atomic(
				$path,
				$entry,
				static function ( string $temporary ): void {
					file_put_contents( $temporary, 'bad' );
				}
			)
		);
		self::assertFileDoesNotExist( $path );
		self::assertTrue(
			LocalRestore::download_atomic(
				$path,
				$entry,
				static function ( string $temporary ): void {
					file_put_contents( $temporary, 'good' );
				}
			)
		);
		self::assertSame( 'good', file_get_contents( $path ) );
		unlink( $path );
	}

	/** @return array<string, mixed> */
	private function manifest(): array {
		return array(
			'version'  => 1,
			'provider' => 'azure',
			'status'   => 'complete',
			'objects'  => array(
				'2026/08/photo.jpg'         => array(
					'key'    => '2026/08/photo.jpg',
					'size'   => 10,
					'sha256' => str_repeat( 'a', 64 ),
					'status' => 'uploaded',
				),
				'2026/08/photo-300x200.jpg' => array(
					'key'    => '2026/08/photo-300x200.jpg',
					'size'   => 5,
					'sha256' => str_repeat( 'b', 64 ),
					'status' => 'uploaded',
				),
			),
		);
	}
}
