<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\GCloud\Tests;

use Ashutosh\WPObject\GCloud\Delivery;
use Ashutosh\WPObject\GCloud\Storage;
use PHPUnit\Framework\TestCase;

final class DeliveryTest extends TestCase {

	public function testImageDownsizeHonorsAnExistingShortCircuit(): void {
		$existing = array( 'https://example.test/image.jpg', 640, 480, true );
		$storage  = new Storage(
			array(
				'bucket' => '',
				'project_id' => '',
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
				'project_id' => '',
				'prefix' => '',
				'cdn_url' => '',
				'private' => false,
				'signed_url_ttl' => 3600,
			)
		);
		self::assertFalse( ( new Delivery( $storage ) )->imageDownsize( false, 123, 'medium' ) );
	}
}
