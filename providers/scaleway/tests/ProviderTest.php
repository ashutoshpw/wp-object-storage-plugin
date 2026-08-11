<?php

namespace WpObjectScaleway\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use WpObjectScaleway\DeletionLedger;
use WpObjectScaleway\Cli;
use WpObjectScaleway\Plugin;
use WpObjectScaleway\Provider;

final class StorageClientDouble {
	public array $put = array();
	public array $head = array();

	public function putObject( array $request ): array {
		$this->put = $request;
		return array( 'ETag' => '"etag"' );
	}

	public function headObject( array $request ): array {
		return $this->head;
	}
}

final class StorageProviderDouble extends Provider {
	public array $match_results = array();
	public array $matched = array();
	public string $download_content = '';
	public array $deleted = array();

	public function __construct() {}

	public function matches( string $key, int $size, string $checksum ): bool {
		$this->matched[] = array( $key, $size, $checksum );
		return $this->match_results[ $key ] ?? false;
	}

	public function delivery_url( string $key ): string {
		return 'https://signed.example/' . rawurlencode( $key );
	}
	public function download( string $key, string $path ): void { file_put_contents( $path, $this->download_content ); }
	public function delete( string $key ): void { $this->deleted[] = $key; }
}

final class TestPlugin extends Plugin {
	public function __construct( private Provider $storage ) {}

	public function provider(): Provider {
		return $this->storage;
	}
}

final class ProviderTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_test_meta']         = array();
		$GLOBALS['wp_test_metadata']     = array();
		$GLOBALS['wp_test_intermediate'] = array();
		$GLOBALS['wp_test_deleted']      = array();
		$GLOBALS['wp_test_actions']      = array();
		$GLOBALS['wp_test_attached']     = array();
		$GLOBALS['wp_test_options']      = array();
		$GLOBALS['wp_test_site_options'] = array();
		$GLOBALS['wp_test_blog_id']      = 1;
		$GLOBALS['wp_test_post_ids']     = array();
		$_REQUEST['action']              = 'regeneratethumbnail';
	}

	public function test_missing_credentials_are_rejected(): void {
		$this->expectException( RuntimeException::class );
		new Provider( array( 'bucket' => '', 'access_key' => '', 'secret_key' => '' ) );
	}

	public function test_unknown_region_is_rejected(): void {
		$this->expectException( RuntimeException::class );
		new Provider( array( 'bucket' => 'bucket', 'access_key' => 'access', 'secret_key' => 'secret', 'region' => 'attacker-region' ) );
	}

	public function test_upload_sets_sha256_metadata_and_verification_checks_it(): void {
		$client   = new StorageClientDouble();
		$provider = ( new ReflectionClass( Provider::class ) )->newInstanceWithoutConstructor();
		$property = ( new ReflectionClass( Provider::class ) )->getProperty( 'client' );
		$property->setValue( $provider, $client );
		$config = ( new ReflectionClass( Provider::class ) )->getProperty( 'config' );
		$config->setValue( $provider, array( 'bucket' => 'bucket' ) );
		$file = tempnam( sys_get_temp_dir(), 'wp-object-' );
		file_put_contents( $file, 'checksum-content' );
		$checksum = hash_file( 'sha256', $file );

		$result = $provider->put( $file, 'key.jpg', 'image/jpeg' );
		self::assertSame( $checksum, $client->put['Metadata']['sha256'] );
		self::assertSame( $checksum, $result['checksum'] );

		$client->head = array( 'ContentLength' => filesize( $file ), 'Metadata' => array( 'sha256' => $checksum ) );
		self::assertTrue( $provider->matches( 'key.jpg', filesize( $file ), $checksum ) );
		$client->head['Metadata']['sha256'] = str_repeat( '0', 64 );
		self::assertFalse( $provider->matches( 'key.jpg', filesize( $file ), $checksum ) );
		unlink( $file );
	}

	public function test_image_downsize_uses_exact_manifest_key_and_missing_variant_falls_back(): void {
		$id = 42;
		$GLOBALS['wp_test_meta'][ $id ]['_wp_attached_file'] = '2026/08/photo.jpg';
		$GLOBALS['wp_test_metadata'][ $id ] = array( 'file' => '2026/08/photo.jpg', 'width' => 1200, 'height' => 800 );
		$GLOBALS['wp_test_intermediate'][ $id ]['medium'] = array( 'file' => 'photo-300x200.jpg', 'width' => 300, 'height' => 200 );
		$GLOBALS['wp_test_intermediate'][ $id ]['thumbnail'] = array( 'file' => 'photo-150x150.jpg', 'width' => 150, 'height' => 150 );
		$GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ] = $this->manifest(
			array(
				'2026/08/photo-300x200.jpg' => $this->object( 'site/2026/08/photo-300x200.jpg', 12 ),
				'2026/08/photo-150x150.jpg' => $this->object( 'site/2026/08/photo-150x150.jpg', 8 ),
			)
		);
		$plugin = new TestPlugin( new StorageProviderDouble() );

		$medium = $plugin->filter_image_downsize( false, $id, 'medium' );
		$thumb  = $plugin->filter_image_downsize( false, $id, 'thumbnail' );
		self::assertStringContainsString( rawurlencode( 'site/2026/08/photo-300x200.jpg' ), $medium[0] );
		self::assertStringContainsString( rawurlencode( 'site/2026/08/photo-150x150.jpg' ), $thumb[0] );
		self::assertNotSame( $medium[0], $thumb[0] );

		unset( $GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ]['objects']['2026/08/photo-150x150.jpg'] );
		self::assertSame( 'https://local.example/uploads/2026/08/photo-150x150.jpg', $plugin->filter_image_downsize( false, $id, 'thumbnail' )[0] );
		$GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ]['status'] = 'failed';
		self::assertSame( 'https://local.example/uploads/2026/08/photo-300x200.jpg', $plugin->filter_image_downsize( false, $id, 'medium' )[0] );
	}

	public function test_cleanup_deletes_nothing_when_any_manifest_object_fails_verification(): void {
		$id = 84;
		$GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ] = $this->manifest(
			array(
				'2026/08/one.jpg' => $this->object( 'site/2026/08/one.jpg', 10 ),
				'2026/08/two.jpg' => $this->object( 'site/2026/08/two.jpg', 20 ),
			)
		);
		$storage = new StorageProviderDouble();
		$storage->match_results = array( 'site/2026/08/one.jpg' => true, 'site/2026/08/two.jpg' => false );
		$plugin = new TestPlugin( $storage );

		self::assertSame( array(), $plugin->cleanup_local( $id, true ) );
		self::assertSame( array(), $GLOBALS['wp_test_deleted'] );
		self::assertCount( 2, $storage->matched );
	}

	public function test_switch_blog_discards_cached_provider_and_reads_new_site_config(): void {
		$plugin = new Plugin(); $property = ( new ReflectionClass( Plugin::class ) )->getProperty( 'provider' ); $property->setValue( $plugin, new StorageProviderDouble() );
		$GLOBALS['wp_test_blog_id'] = 2; $GLOBALS['wp_test_options'][ Plugin::OPTION_KEY ] = array( 'bucket' => 'site-two', 'prefix' => 'two' );
		$plugin->switch_blog();
		self::assertNull( $property->getValue( $plugin ) ); self::assertSame( 'site-two', $plugin->config()['bucket'] ); self::assertSame( 'two', $plugin->config()['prefix'] );
	}

	public function test_durable_deletion_retry_is_site_scoped_and_recovers(): void {
		DeletionLedger::record( Plugin::PROVIDER, 'one' ); DeletionLedger::record( Plugin::PROVIDER, 'two' );
		$GLOBALS['wp_test_blog_id'] = 2; self::assertSame( array( 'retried' => 0, 'remaining' => 0 ), DeletionLedger::retry( Plugin::PROVIDER, static fn (): bool => true ) );
		$GLOBALS['wp_test_blog_id'] = 1; $first = DeletionLedger::retry( Plugin::PROVIDER, static function ( string $key ): void { if ( 'two' === $key ) { throw new RuntimeException( 'temporary' ); } } );
		self::assertSame( array( 'retried' => 2, 'remaining' => 1 ), $first ); self::assertSame( array( 'retried' => 1, 'remaining' => 0 ), DeletionLedger::retry( Plugin::PROVIDER, static fn (): bool => true ) );
		DeletionLedger::record( Plugin::PROVIDER, 'active-again' ); $deleted = array(); self::assertSame( array( 'retried' => 0, 'remaining' => 1 ), DeletionLedger::retry( Plugin::PROVIDER, static function ( string $key ) use ( &$deleted ): void { $deleted[] = $key; }, array( 'active-again' ) ) ); self::assertSame( array(), $deleted ); DeletionLedger::forget( Plugin::PROVIDER, 'active-again' );
	}

	public function test_missing_source_restores_only_after_cleanup_marker(): void {
		$id = 93; $content = 'scaleway-restore'; $path = '/tmp/uploads/compat-scaleway/source.jpg';
		$GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ] = $this->manifest( array( 'compat-scaleway/source.jpg' => array( 'key' => 'remote/source.jpg', 'size' => strlen( $content ), 'checksum' => hash( 'sha256', $content ), 'status' => 'uploaded' ) ) );
		$storage = new StorageProviderDouble(); $storage->download_content = $content; $plugin = new TestPlugin( $storage );
		self::assertSame( $path, $plugin->restore_missing_source( $path, $id ) ); self::assertFalse( is_file( $path ) );
		$GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] = Plugin::PROVIDER; self::assertSame( $path, $plugin->restore_missing_source( $path, $id ) ); self::assertSame( $content, file_get_contents( $path ) ); unlink( $path ); self::assertFalse( $plugin->restore_missing_source( false, $id ) );
	}

	public function test_offload_preserves_metadata_listed_objects_when_locals_are_cleaned(): void {
		$id = 94; $GLOBALS['wp_test_attached'][ $id ] = '/tmp/uploads/compat-scaleway/cleaned.jpg'; $original = $this->object( 'site/cleaned.jpg', 10 ); $thumb = $this->object( 'site/cleaned-150x150.jpg', 5 ); $GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ] = $this->manifest( array( 'compat-scaleway/cleaned.jpg' => $original, 'compat-scaleway/cleaned-150x150.jpg' => $thumb ) ); $storage = new StorageProviderDouble(); $plugin = new TestPlugin( $storage ); self::assertTrue( $plugin->offload( $id, array( 'sizes' => array( 'thumbnail' => array( 'file' => 'cleaned-150x150.jpg' ) ) ) ) ); self::assertSame( $original, $GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ]['objects']['compat-scaleway/cleaned.jpg'] ); self::assertSame( $thumb, $GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ]['objects']['compat-scaleway/cleaned-150x150.jpg'] ); self::assertSame( array(), $storage->deleted );
	}

	public function test_cli_ids_accept_multiple_and_require_explicit_all_for_bulk(): void { $method = new ReflectionMethod( Cli::class, 'ids' ); self::assertSame( array( 11, 12 ), $method->invoke( null, array( '11', '12' ), array() ) ); self::assertSame( array(), $method->invoke( null, array(), array() ) ); }

	public function test_restore_rejects_corrupt_and_partial_manifest_without_clearing_marker(): void { $id = 95; $path = '/tmp/uploads/compat-scaleway/corrupt.jpg'; $GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] = Plugin::PROVIDER; $GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ] = $this->manifest( array( 'compat-scaleway/corrupt.jpg' => $this->object( 'remote/corrupt.jpg', 8 ) ) ); $storage = new StorageProviderDouble(); $storage->download_content = 'corrupt'; $plugin = new TestPlugin( $storage ); self::assertFalse( $plugin->restore( $id ) ); self::assertFalse( is_file( $path ) ); self::assertSame( Plugin::PROVIDER, $GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] ); $GLOBALS['wp_test_meta'][ $id ][ Plugin::META_KEY ]['status'] = 'failed'; self::assertFalse( $plugin->restore( $id ) ); self::assertSame( Plugin::PROVIDER, $GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] ); }

	public function test_keys_are_attachment_scoped_and_cross_attachment_active_keys_are_protected(): void { $storage = new StorageProviderDouble(); $plugin = new TestPlugin( $storage ); $key = new ReflectionMethod( Plugin::class, 'object_key' ); $first = $key->invoke( $plugin, '2026/08/photo.jpg', 21 ); $second = $key->invoke( $plugin, '2026/08/photo.jpg', 22 ); self::assertNotSame( $first, $second ); self::assertStringContainsString( '/attachments/21/', $first ); $other = 23; $active = 'legacy/shared/photo.jpg'; $GLOBALS['wp_test_post_ids'] = array( $other ); $GLOBALS['wp_test_meta'][ $other ][ Plugin::META_KEY ] = $this->manifest( array( '2026/08/photo.jpg' => array( 'key' => $active, 'size' => 1, 'checksum' => 'x', 'status' => 'uploaded' ) ) ); DeletionLedger::record( Plugin::PROVIDER, $active ); self::assertSame( array( 'retried' => 0, 'remaining' => 1 ), $plugin->retry_deletions() ); self::assertSame( array(), $storage->deleted ); DeletionLedger::forget( Plugin::PROVIDER, $active ); }

	public function test_deleting_unrelated_attachment_does_not_construct_unconfigured_provider(): void { ( new Plugin() )->delete_attachment( 999 ); self::assertArrayNotHasKey( 999, $GLOBALS['wp_test_meta'] ); }

	private function manifest( array $objects ): array {
		return array( 'version' => 1, 'provider' => 'scaleway', 'status' => 'complete', 'objects' => $objects );
	}

	private function object( string $key, int $size ): array {
		return array( 'key' => $key, 'size' => $size, 'checksum' => str_repeat( 'a', 64 ), 'status' => 'uploaded' );
	}
}
