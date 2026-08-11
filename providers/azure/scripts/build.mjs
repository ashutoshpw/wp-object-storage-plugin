import { $ } from "bun";

await $`rm -rf build && mkdir -p build/wp-object-azure`;
await $`cp -R azure.php src composer.json composer.lock LICENSE readme.txt uninstall.php build/wp-object-azure/`;
await $`cd build/wp-object-azure && composer install --prefer-dist --no-interaction && vendor/bin/strauss --updateCallSites=src --no-interaction && rm -rf vendor`;
await $`cd build && zip -qr wp-object-azure.zip wp-object-azure`;
console.log("Built build/wp-object-azure.zip");
