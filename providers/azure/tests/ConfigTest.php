<?php

namespace WpObjectAzure\Tests;

use PHPUnit\Framework\TestCase;
use WpObjectAzure\Config;

final class ConfigTest extends TestCase {
	public function test_sanitize_rejects_unknown_delivery_mode_and_bounds_ttl(): void {
		$config = Config::sanitize(
			array(
				'delivery_mode' => 'unsafe',
				'signed_ttl'    => 1,
				'prefix'        => '/media/',
			)
		);
		self::assertSame( 'public', $config['delivery_mode'] );
		self::assertSame( 60, $config['signed_ttl'] );
		self::assertSame( 'media', $config['prefix'] );
	}

	public function test_private_delivery_requires_a_signing_credential(): void {
		putenv( 'AZURE_STORAGE_CONNECTION_STRING' );
		self::assertFalse( Config::private_delivery_supported() );
		putenv( 'AZURE_STORAGE_CONNECTION_STRING=DefaultEndpointsProtocol=https;AccountName=test;AccountKey=runtime-secret' );
		try {
			self::assertTrue( Config::private_delivery_supported() );
		} finally {
			putenv( 'AZURE_STORAGE_CONNECTION_STRING' );
		}
	}
}
