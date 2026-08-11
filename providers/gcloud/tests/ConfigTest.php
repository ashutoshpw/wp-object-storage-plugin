<?php
declare(strict_types=1);
namespace Ashutosh\WPObject\GCloud\Tests;

use Ashutosh\WPObject\GCloud\Config;
use PHPUnit\Framework\TestCase;
final class ConfigTest extends TestCase {

	public function testProviderOptionNameIsStable(): void {
		self::assertSame( 'wp_object_gcloud', Config::OPTION );
	}
}
