<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\Universal\Tests;

use Ashutosh\WPObject\Universal\Storage;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase {

	public function testUploadMetadataUsesBareS3MetadataKey(): void {
		self::assertSame( array( 'wp-object-sha256' => 'abc123' ), Storage::objectMetadata( 'abc123' ) );
	}

	public function testHeadObjectMetadataIsHandledCaseInsensitively(): void {
		$result = array(
			'ContentLength' => 42,
			'Metadata'      => array( 'WP-OBJECT-SHA256' => 'abc123' ),
		);
		self::assertTrue( Storage::matchesHeadObject( $result, 42, 'abc123' ) );
		self::assertFalse( Storage::matchesHeadObject( $result, 41, 'abc123' ) );
		self::assertFalse( Storage::matchesHeadObject( $result, 42, 'different' ) );
		self::assertFalse( Storage::matchesHeadObject( array( 'ContentLength' => 42 ), 42, 'abc123' ) );
	}
}
