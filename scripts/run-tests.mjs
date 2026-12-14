#!/usr/bin/env node
import { spawn } from 'node:child_process';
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
const selected = option('--suites', 'smoke,status,authorization,csv,files-tokens,reminders,reliability,regression-r1,regression-r2,export-privacy')
  .split(',')
  .map((value) => value.trim())
  .filter(Boolean);
if (selected.length === 0) {
  console.error('No test suites selected. Provide at least one valid suite in --suites.');
  process.exit(2);
}

const completionMarkers = {
  smoke: /SMOKE OK/,
  status: /STATUS CHECKS=[1-9]\d* FAILURES=0/,
  authorization: /AUTHORIZATION CHECKS=[1-9]\d* FAILURES=0/,
  csv: /CSV CHECKS=[1-9]\d* FAILURES=0/,
  'files-tokens': /FILES\/TOKENS CHECKS=[1-9]\d* FAILURES=0/,
  reminders: /REMINDER CHECKS=[1-9]\d* FAILURES=0/,
  reliability: /RELIABILITY CHECKS=[1-9]\d* FAILURES=0/,
  'regression-r1': /R1 REGRESSION CHECKS=[1-9]\d* FAILURES=0/,
  'regression-r2': /R2\/R3 REGRESSION CHECKS=[1-9]\d* FAILURES=0/,
  'export-privacy': /EXPORT\/PRIVACY CHECKS=[1-9]\d* FAILURES=0/,
};

for (const suite of selected) {
  if (!/^[a-z0-9-]+$/i.test(suite) || !completionMarkers[suite]) {
    console.error(`Invalid or unknown suite name: ${suite}`);
    process.exit(2);
  }
  console.log(`\n=== ${suite} (PHP ${php}, WordPress ${wp}) ===`);
  const result = await new Promise((resolve, reject) => {
    const child = spawn(process.execPath, [
      path.join(root, 'scripts', 'run-playground.mjs'),
      `tests/${suite}.php`,
      '--php', php,
      '--wp', wp,
    ], { cwd: root, env: process.env });
    let output = '';
    child.stdout.on('data', (chunk) => {
      const text = chunk.toString();
      output += text;
      process.stdout.write(text);
    });
    child.stderr.on('data', (chunk) => {
      const text = chunk.toString();
      output += text;
      process.stderr.write(text);
    });
    child.on('error', reject);
    child.on('exit', (code, signal) => resolve({ code, signal, output }));
  });
  if (result.code !== 0 || result.signal) {
    console.error(`\nSuite failed: ${suite} (exit ${result.code ?? result.signal})`);
    process.exit(result.code ?? 1);
  }
  const marker = completionMarkers[suite];
  if (!marker.test(result.output)) {
    console.error(`\nSuite failed: ${suite} did not reach its successful completion marker.`);
    process.exit(1);
  }
}
console.log(`\nAll selected suites passed: ${selected.join(', ')}`);
