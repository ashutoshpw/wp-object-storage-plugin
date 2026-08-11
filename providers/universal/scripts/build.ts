import { mkdir, rm, cp, readdir } from "node:fs/promises";
import { join } from "node:path";
const root = join(import.meta.dir, "..");
const stage = join(root, "build", "wp-object-universal");
await rm(join(root, "build"), { recursive: true, force: true });
await mkdir(stage, { recursive: true });
const run = async (command: string[], cwd = root) => {
  const proc = Bun.spawn(command, { cwd, stdout: "inherit", stderr: "inherit" });
  if ((await proc.exited) !== 0) throw new Error(`${command.join(" ")} failed`);
};
for (const entry of ["wp-object-universal.php", "src", "readme.txt", "LICENSE.md", "composer.json", "composer.lock"]) {
  await cp(join(root, entry), join(stage, entry), { recursive: true });
}
await run(["composer", "install", "--no-interaction", "--prefer-dist"], stage);
await run(["php", "vendor/bin/strauss", "--no-interaction", "--updateCallSites=src"], stage);
if (!(await readdir(join(stage, "vendor-prefixed"))).includes("autoload.php")) throw new Error("Strauss did not generate vendor-prefixed/autoload.php");
await rm(join(stage, "vendor"), { recursive: true, force: true });
await cp(join(stage, "vendor-prefixed"), join(stage, "vendor"), { recursive: true });
await rm(join(stage, "vendor-prefixed"), { recursive: true, force: true });
await rm(join(stage, "composer.json"), { force: true });
await rm(join(stage, "composer.lock"), { force: true });
await run(["php", "-r", "$GLOBALS['site_options'] = []; function get_current_blog_id() { return 7; } function get_site_option($name, $default = false) { return $GLOBALS['site_options'][$name] ?? $default; } function update_site_option($name, $value) { $GLOBALS['site_options'][$name] = $value; return true; } require 'vendor/autoload.php'; foreach (['Config','Storage','DeletionLedger','Media','Delivery','Admin','Command','Plugin'] as $file) { require 'src/' . $file . '.php'; } Ashutosh\\WPObject\\Universal\\DeletionLedger::record('universal', 'smoke-key'); $result = Ashutosh\\WPObject\\Universal\\DeletionLedger::retry('universal', static fn(string $key): bool => 'smoke-key' === $key); exit(class_exists('Ashutosh\\WPObject\\Universal\\DeletionLedger') && method_exists('Ashutosh\\WPObject\\Universal\\Media', 'retryDeletes') && 1 === $result['retried'] && 0 === $result['remaining'] ? 0 : 1);"], stage);
await run(["zip", "-qr", "wp-object-universal.zip", "wp-object-universal"], join(root, "build"));
