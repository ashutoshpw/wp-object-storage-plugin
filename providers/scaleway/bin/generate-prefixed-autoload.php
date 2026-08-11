<?php
/**
 * Generate the runtime loader for Strauss-prefixed production dependencies.
 *
 * @package WpObject
 */

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Composer\ClassMapGenerator\ClassMapGenerator;

$root   = dirname(__DIR__);
$target = $root . '/vendor-prefixed';
if (! is_dir($target)) {
    fwrite(STDERR, "vendor-prefixed is missing. Run Strauss first.\n");
    exit(1);
}

$map = ClassMapGenerator::createMap($target);
$class_lines = [];
foreach ($map as $class => $path) {
    $relative      = ltrim(str_replace($target, '', $path), DIRECTORY_SEPARATOR);
    $class_lines[] = '    ' . var_export($class, true) . ' => $base . ' . var_export('/' . str_replace(DIRECTORY_SEPARATOR, '/', $relative), true) . ',';
}
$classmap = "<?php\n\n\$base = __DIR__;\nreturn [\n" . implode("\n", $class_lines) . "\n];\n";
file_put_contents($target . '/autoload-classmap.php', $classmap);

$files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ('composer.json' !== $file->getFilename()) {
        continue;
    }
    $package = json_decode((string) file_get_contents($file->getPathname()), true, 512, JSON_THROW_ON_ERROR);
    foreach (($package['autoload']['files'] ?? []) as $autoload_file) {
        $path = $file->getPath() . '/' . $autoload_file;
        if (is_file($path)) {
            $files[] = ltrim(str_replace($target, '', $path), DIRECTORY_SEPARATOR);
        }
    }
}
$files = array_values(array_unique($files));
sort($files);
$file_lines = array_map(static fn(string $path): string => 'require_once __DIR__ . ' . var_export('/' . str_replace(DIRECTORY_SEPARATOR, '/', $path), true) . ';', $files);
file_put_contents($target . '/autoload-files.php', "<?php\n\n" . implode("\n", $file_lines) . "\n");

$autoload = <<<'PHP'
<?php
$classmap = require __DIR__ . '/autoload-classmap.php';
spl_autoload_register(
    static function (string $class) use ($classmap): void {
        if (isset($classmap[$class]) && is_file($classmap[$class])) {
            require_once $classmap[$class];
        }
    }
);
require_once __DIR__ . '/autoload-files.php';
unset($classmap);
PHP;
file_put_contents($target . '/autoload.php', $autoload . "\n");

echo "Generated scoped runtime autoloader.\n";
