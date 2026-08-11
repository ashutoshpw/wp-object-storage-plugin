<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\GCloud\Tests;

use Ashutosh\WPObject\GCloud\Storage;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase {

	public function testUploadMetadataUsesGoogleObjectResourceShape(): void {
		self::assertSame(
			array(
				'contentType' => 'image/jpeg',
				'metadata'    => array( 'wp-object-sha256' => 'abc123' ),
			),
			Storage::objectMetadata( 'image/jpeg', 'abc123' )
		);
	}

	public function testObjectInfoRequiresMatchingSizeAndCustomChecksum(): void {
		$info = array(
			'size'     => '42',
			'metadata' => array( 'wp-object-sha256' => 'abc123' ),
		);
		self::assertTrue( Storage::matchesObjectInfo( $info, 42, 'abc123' ) );
		self::assertFalse( Storage::matchesObjectInfo( $info, 41, 'abc123' ) );
		self::assertFalse( Storage::matchesObjectInfo( $info, 42, 'different' ) );
		self::assertFalse( Storage::matchesObjectInfo( array( 'size' => '42' ), 42, 'abc123' ) );
	}
}
