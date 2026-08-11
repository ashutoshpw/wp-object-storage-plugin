<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal\Tests;

use Ashutosh\WPObject\Universal\Delivery;
use Ashutosh\WPObject\Universal\Storage;
use PHPUnit\Framework\TestCase;

final class DeliveryTest extends TestCase {

	public function testImageDownsizeHonorsAnExistingShortCircuit(): void {
		$existing = array( 'https://example.test/image.jpg', 640, 480, true );
		$storage  = new Storage(
			array(
				'bucket' => '',
				'region' => '',
				'endpoint' => '',
				'prefix' => '',
				'cdn_url' => '',
				'private' => false,
				'signed_url_ttl' => 3600,
			)
		);
		self::assertSame( $existing, ( new Delivery( $storage ) )->imageDownsize( $existing, 123, 'medium' ) );
	}

	public function testInactiveUnconfiguredProviderLeavesDownsizeOpen(): void {
		$storage = new Storage(
			array(
				'bucket' => '',
				'region' => '',
				'endpoint' => '',
				'prefix' => '',
				'cdn_url' => '',
				'private' => false,
				'signed_url_ttl' => 3600,
			)
		);
		self::assertFalse( ( new Delivery( $storage ) )->imageDownsize( false, 123, 'medium' ) );
	}
}
