<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\OVH\Tests;

use Ashutosh\WPObject\OVH\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class ConfigTest extends TestCase {

	#[DataProvider( 'endpoints' )]
	public function testEndpointAllowlist( string $endpoint, bool $expected ): void {
		self::assertSame( $expected, Config::validEndpoint( $endpoint ) ); }
	/** @return iterable<string,array{string,bool}> */
	public static function endpoints(): iterable {
		yield 'canonical' => array( 'https://s3.gra.io.cloud.ovh.net', true );
		yield 'alternate' => array( 'https://gra.s3.cloud.ovh.net', true );
		yield 'no tls' => array( 'http://s3.gra.io.cloud.ovh.net', false );
		yield 'lookalike' => array( 'https://s3.gra.io.cloud.ovh.net.example.com', false );
		yield 'userinfo' => array( 'https://user@s3.gra.io.cloud.ovh.net', false );
		yield 'path' => array( 'https://s3.gra.io.cloud.ovh.net/bucket', false );
	}
}
