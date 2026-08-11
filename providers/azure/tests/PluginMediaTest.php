<?php

namespace WpObjectAzure\Tests;

use PHPUnit\Framework\TestCase;
use WpObjectAzure\Plugin;
use WpObjectAzure\Storage;

final class PluginMediaTest extends TestCase {
	public function test_existing_downsize_is_never_overridden(): void {
		$existing = array( 'https://other.test/image.jpg', 300, 200, true );
		self::assertSame( $existing, ( new Plugin() )->image_downsize( $existing, 1, 'medium' ) );
	}

	public function test_inactive_provider_leaves_media_filters_unchanged(): void {
		$plugin  = new Plugin();
		$sources = array(
			300 => array(
				'url'        => 'https://local.test/image-300x200.jpg',
				'descriptor' => 'w',
				'value'      => 300,
			),
		);
		self::assertFalse( $plugin->image_downsize( false, 1, array( 301, 200 ) ) );
		self::assertSame( $sources, $plugin->image_srcset( $sources, array( 301, 200 ), '', array(), 1 ) );
		self::assertFalse( $plugin->restore_missing_source( false, 1 ) );
	}

	public function test_switch_blog_discards_provider_client_state(): void {
		$plugin   = new Plugin();
		$property = new \ReflectionProperty( Plugin::class, 'storage' );
		$storage  = ( new \ReflectionClass( Storage::class ) )->newInstanceWithoutConstructor();
		$property->setValue( $plugin, $storage );
		$plugin->switch_blog( 2, 1, 'switch' );
		self::assertNull( $property->getValue( $plugin ) );
	}
}
