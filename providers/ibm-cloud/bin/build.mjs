import { mkdir, rm, cp, readdir } from "node:fs/promises";
import { basename, join } from "node:path";

const root = new URL("../", import.meta.url).pathname;
const slug = "wp-object-ibm-cloud";
const build = join(root, "build");
const stage = join(build, slug);
const prefixedAutoloader = join(root, "vendor-prefixed", "autoload.php");
if (!(await Bun.file(prefixedAutoloader).exists())) {
  throw new Error("vendor-prefixed/autoload.php is missing; run composer prefix-dependencies first.");
}
await rm(build, { recursive: true, force: true });
await mkdir(stage, { recursive: true });
for (const entry of await readdir(root, { withFileTypes: true })) {
  if ([".git", ".github", "bin", "build", "tests", "vendor"].includes(entry.name)) continue;
  await cp(join(root, entry.name), join(stage, entry.name), { recursive: true });
}
const smoke = `
define('ABSPATH', __DIR__ . '/');
function register_activation_hook() {}
function add_action() {}
function get_current_blog_id() { return 7; }
function get_site_option($name, $default = false) { return $GLOBALS['site_options'][$name] ?? $default; }
function update_site_option($name, $value) { $GLOBALS['site_options'][$name] = $value; return true; }
require 'wp-object-ibm-cloud.php';
WpObjectIbmCloud\\DeletionLedger::record('ibm-cloud', 'smoke-key');
$result = WpObjectIbmCloud\\DeletionLedger::retry('ibm-cloud', static fn(string $key): bool => 'smoke-key' === $key);
exit(class_exists(WpObjectIbmCloud\\DeletionLedger::class) && method_exists(WpObjectIbmCloud\\Plugin::class, 'restore_missing_source') && 1 === $result['retried'] && 0 === $result['remaining'] ? 0 : 1);
`;
const smokeProc = Bun.spawn(["php", "-r", smoke], { cwd: stage, stdout: "inherit", stderr: "inherit" });
if (await smokeProc.exited) process.exit(1);
const proc = Bun.spawn(["zip", "-qr", `${slug}.zip`, slug], { cwd: build, stdout: "inherit", stderr: "inherit" });
if (await proc.exited) process.exit(1);
console.log(join(build, `${slug}.zip`));
