import { $ } from "bun";

await $`rm -rf build && mkdir -p build/wp-object-aws`;
await $`cp -R aws3.php src composer.json composer.lock LICENSE readme.txt uninstall.php build/wp-object-aws/`;
await $`cd build/wp-object-aws && composer install --prefer-dist --no-interaction && vendor/bin/strauss --updateCallSites=src --no-interaction && rm -rf vendor`;
await $`cd build && zip -qr wp-object-aws.zip wp-object-aws`;
console.log("Built build/wp-object-aws.zip");
