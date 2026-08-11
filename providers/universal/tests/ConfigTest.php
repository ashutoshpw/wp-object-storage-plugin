<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal\Tests;

use Ashutosh\WPObject\Universal\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class ConfigTest extends TestCase {

	#[DataProvider( 'endpoints' )]
	public function testEndpointAllowlist( string $endpoint, bool $expected ): void {
		self::assertSame( $expected, Config::validEndpoint( $endpoint ) ); }
	/** @return iterable<string,array{string,bool}> */
	public static function endpoints(): iterable {
		yield 'canonical' => array( 'https://objects.example.net', true );
		yield 'custom provider domain' => array( 'https://s3.eu.example.org', true );
		yield 'no tls' => array( 'http://objects.example.net', false );
		yield 'missing host' => array( 'https://', false );
		yield 'userinfo' => array( 'https://user@objects.example.net', false );
		yield 'path' => array( 'https://objects.example.net/bucket', false );
	}
}
