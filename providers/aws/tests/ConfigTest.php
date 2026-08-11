<?php

namespace WpObjectAws\Tests;

use PHPUnit\Framework\TestCase;
use WpObjectAws\Config;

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
}
