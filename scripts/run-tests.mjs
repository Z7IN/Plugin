#!/usr/bin/env node
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
function option(name, fallback) {
  const index = args.indexOf(name);
  return index >= 0 ? args[index + 1] : fallback;
}
const php = option('--php', '8.2');
const wp = option('--wp', 'latest');
const selected = option('--suites', 'smoke,status,csv,files-tokens,reminders,reliability,regression-r1,regression-r2,export-privacy')
  .split(',')
  .map((value) => value.trim())
  .filter(Boolean);

for (const suite of selected) {
  if (!/^[a-z0-9-]+$/i.test(suite)) {
    console.error(`Invalid suite name: ${suite}`);
    process.exit(2);
  }
  console.log(`\n=== ${suite} (PHP ${php}, WordPress ${wp}) ===`);
  const result = spawnSync(process.execPath, [
    path.join(root, 'scripts', 'run-playground.mjs'),
    `tests/${suite}.php`,
    '--php', php,
    '--wp', wp,
  ], { cwd: root, stdio: 'inherit' });
  if (result.status !== 0) {
    console.error(`\nSuite failed: ${suite}`);
    process.exit(result.status ?? 1);
  }
}
console.log(`\nAll selected suites passed: ${selected.join(', ')}`);
