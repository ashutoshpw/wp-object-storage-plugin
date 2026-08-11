<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal\Tests;

use Ashutosh\WPObject\Universal\Media;
use Ashutosh\WPObject\Universal\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class MediaReuseTest extends TestCase {

	#[DataProvider( 'remoteResults' )]
	public function testMatchingManifestIsReusedOnlyAfterRemoteVerification( bool $remote_matches, bool $expected ): void {
		$storage  = new OvhVerificationStorage( $remote_matches );
		$method   = new ReflectionMethod( Media::class, 'reusable' );
		$existing = array(
			'status' => 'uploaded',
			'key' => 'sites/1/file.jpg',
			'size' => 42,
			'checksum' => 'abc123',
		);
		self::assertSame( $expected, $method->invoke( new Media( $storage ), $existing, 'sites/1/file.jpg', 42, 'abc123' ) );
		self::assertSame( 1, $storage->verify_calls );
	}

	/** @return iterable<string,array{bool,bool}> */
	public static function remoteResults(): iterable {
		yield 'remote intact' => array( true, true );
		yield 'remote missing or corrupt' => array( false, false );
	}
}

final class OvhVerificationStorage extends Storage {
	public int $verify_calls = 0;
	public function __construct( private readonly bool $remote_matches ) {
		parent::__construct(
			array(
				'bucket' => 'test',
				'region' => 'gra',
				'endpoint' => 'https://objects.example.net',
				'prefix' => '',
				'cdn_url' => '',
				'private' => false,
				'signed_url_ttl' => 3600,
			)
		);
	}
	public function verify( string $key, int $size, string $checksum ): bool {
		++$this->verify_calls;
		return $this->remote_matches;
	}
}
