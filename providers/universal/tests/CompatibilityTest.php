<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal\Tests;

use Ashutosh\WPObject\Universal\Config;
use Ashutosh\WPObject\Universal\Command;
use Ashutosh\WPObject\Universal\DeletionLedger;
use Ashutosh\WPObject\Universal\Media;
use Ashutosh\WPObject\Universal\Storage;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use ReflectionMethod;
use RuntimeException;

final class CompatibilityTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_test_options']      = array();
		$GLOBALS['wp_test_site_options'] = array();
		$GLOBALS['wp_test_meta']         = array();
		$GLOBALS['wp_test_attached']     = array();
		$GLOBALS['wp_test_blog_id']      = 1;
		$GLOBALS['wp_test_post_ids']     = array();
		$_REQUEST['action']              = 'regeneratethumbnail';
		putenv( 'WP_OBJECT_ACTIVE_PROVIDER=universal' );
	}

	public function test_switch_blog_reloads_site_configuration(): void {
		$storage = new Storage( self::config( 'site-one' ) );
		$GLOBALS['wp_test_blog_id'] = 2;
		$GLOBALS['wp_test_options'][ Config::OPTION ] = array(
			'bucket' => 'site-two',
			'region' => 'gra',
			'endpoint' => 'https://objects.example.net',
			'prefix' => 'two',
		);
		$storage->switchBlog();
		$config = ( new ReflectionProperty( Storage::class, 'config' ) )->getValue( $storage );
		self::assertSame( 'site-two', $config['bucket'] );
		self::assertSame( 'two', $config['prefix'] );
	}

	public function test_deletion_ledger_is_site_scoped_and_eventually_recovers(): void {
		DeletionLedger::record( 'universal', 'one' );
		DeletionLedger::record( 'universal', 'two' );
		$GLOBALS['wp_test_blog_id'] = 2;
		self::assertSame(
			array(
				'retried' => 0,
				'remaining' => 0,
			),
			DeletionLedger::retry( 'universal', static fn (): bool => true )
		);
		$GLOBALS['wp_test_blog_id'] = 1;
		$first = DeletionLedger::retry(
			'universal',
			static function ( string $key ): void {
				if ( 'two' === $key ) {
					throw new RuntimeException( 'temporary' );
				} }
		);
		self::assertSame(
			array(
				'retried' => 2,
				'remaining' => 1,
			),
			$first
		);
		self::assertSame(
			array(
				'retried' => 1,
				'remaining' => 0,
			),
			DeletionLedger::retry( 'universal', static fn (): bool => true )
		);
		DeletionLedger::record( 'universal', 'active-again' );
		$deleted = array();
		self::assertSame(
			array(
				'retried' => 0,
				'remaining' => 1,
			),
			DeletionLedger::retry(
				'universal',
				static function ( string $key ) use ( &$deleted ): void {
					$deleted[] = $key;
				},
				array( 'active-again' )
			)
		);
		self::assertSame( array(), $deleted );
		DeletionLedger::forget( 'universal', 'active-again' );
	}

	public function test_missing_original_requires_cleanup_marker_and_preserves_false(): void {
		$id = 10;
		$content = 'restored-universal';
		$path = '/tmp/uploads/compat-universal/original.jpg';
		$GLOBALS['wp_test_meta'][ $id ][ Media::META ] = array(
			'status' => 'complete',
			'objects' => array(
				'compat-universal/original.jpg' => array(
					'key' => 'remote/original.jpg',
					'size' => strlen( $content ),
					'checksum' => hash( 'sha256', $content ),
					'status' => 'uploaded',
				),
			),
		);
		$media = new Media( new OvhRestoreStorage( $content ) );
		self::assertSame( $path, $media->restoreMissingSource( $path, $id ) );
		self::assertFalse( is_file( $path ) );
		$GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] = 'universal';
		self::assertSame( $path, $media->restoreMissingSource( $path, $id ) );
		self::assertSame( $content, file_get_contents( $path ) );
		unlink( $path );
		self::assertFalse( $media->restoreMissingSource( false, $id ) );
	}

	public function test_reconcile_keeps_cleaned_original_and_derivative_remote(): void {
		$id = 13;
		$storage = new OvhRestoreStorage( '' );
		$media = new Media( $storage );
		$GLOBALS['wp_test_attached'][ $id ] = '/tmp/uploads/compat-universal/cleaned.jpg';
		$original = array(
			'key' => 'sites/1/cleaned.jpg',
			'size' => 10,
			'checksum' => str_repeat( 'a', 64 ),
			'status' => 'uploaded',
		);
		$thumb = array(
			'key' => 'sites/1/cleaned-150x150.jpg',
			'size' => 5,
			'checksum' => str_repeat( 'b', 64 ),
			'status' => 'uploaded',
		);
		$GLOBALS['wp_test_meta'][ $id ][ Media::META ] = array(
			'status' => 'complete',
			'objects' => array(
				'compat-universal/cleaned.jpg' => $original,
				'compat-universal/cleaned-150x150.jpg' => $thumb,
			),
		);
		$metadata = array( 'sizes' => array( 'thumbnail' => array( 'file' => 'cleaned-150x150.jpg' ) ) );
		$media->reconcile( $metadata, $id );
		self::assertSame( $original, Media::manifest( $id )['objects']['compat-universal/cleaned.jpg'] );
		self::assertSame( $thumb, Media::manifest( $id )['objects']['compat-universal/cleaned-150x150.jpg'] );
		self::assertSame( array(), $storage->deleted );
	}

	public function test_cli_accepts_multiple_ids_and_requires_explicit_all(): void {
		$storage = new OvhRestoreStorage( '' );
		$command = new Command( new Media( $storage ), $storage );
		$method = new ReflectionMethod( Command::class, 'ids' );
		self::assertSame( array( 11, 12 ), $method->invoke( $command, array( '11', '12' ), array() ) );
		$this->expectException( RuntimeException::class );
		$method->invoke( $command, array(), array() );
	}

	public function test_restore_rejects_corrupt_or_partial_manifest_and_retains_marker(): void {
		$id = 15;
		$path = '/tmp/uploads/compat-universal/corrupt.jpg';
		$expected = 'expected';
		$GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] = 'universal';
		$GLOBALS['wp_test_meta'][ $id ][ Media::META ] = array(
			'status' => 'complete',
			'objects' => array(
				'compat-universal/corrupt.jpg' => array(
					'key' => 'remote/corrupt.jpg',
					'size' => strlen( $expected ),
					'checksum' => hash( 'sha256', $expected ),
					'status' => 'uploaded',
				),
			),
		);
		$media = new Media( new OvhRestoreStorage( 'corrupt' ) );
		self::assertFalse( $media->restore( $id ) );
		self::assertFalse( is_file( $path ) );
		self::assertSame( 'universal', $GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] );
		$GLOBALS['wp_test_meta'][ $id ][ Media::META ]['status'] = 'failed';
		self::assertFalse( $media->restore( $id ) );
		self::assertSame( 'universal', $GLOBALS['wp_test_meta'][ $id ]['_wp_object_local_cleanup'] );
	}

	public function test_keys_are_attachment_scoped_and_cross_attachment_active_keys_are_protected(): void {
		$storage = new OvhRestoreStorage( '' );
		$media = new Media( $storage );
		$key = new ReflectionMethod( Media::class, 'key' );
		$first = $key->invoke( $media, '2026/08/photo.jpg', 21 );
		$second = $key->invoke( $media, '2026/08/photo.jpg', 22 );
		self::assertNotSame( $first, $second );
		self::assertStringContainsString( '/attachments/21/', $first );
		$other = 23;
		$active = 'legacy/shared/photo.jpg';
		$GLOBALS['wp_test_post_ids'] = array( $other );
		$GLOBALS['wp_test_meta'][ $other ][ Media::META ] = array( 'objects' => array( '2026/08/photo.jpg' => array( 'key' => $active ) ) );
		DeletionLedger::record( 'universal', $active );
		self::assertSame(
			array(
				'retried' => 0,
				'remaining' => 1,
			),
			$media->retryDeletes()
		);
		self::assertSame( array(), $storage->deleted );
		DeletionLedger::forget( 'universal', $active );
	}

	public static function config( string $bucket ): array {
		return array(
			'bucket' => $bucket,
			'region' => 'gra',
			'endpoint' => 'https://objects.example.net',
			'prefix' => '',
			'cdn_url' => '',
			'private' => false,
			'signed_url_ttl' => 3600,
		);
	}
}

final class OvhRestoreStorage extends Storage {
	public array $deleted = array();
	public function __construct( private readonly string $content ) {
		parent::__construct( CompatibilityTest::config( 'test' ) ); }
	public function download( string $key, string $destination ): void {
		file_put_contents( $destination, $this->content ); }
	public function delete( string $key ): void {
		$this->deleted[] = $key; }
}
