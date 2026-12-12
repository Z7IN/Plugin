#!/usr/bin/env node
import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const cli = path.join(root, 'node_modules', '@wp-playground', 'cli', 'wp-playground.js');

const args = process.argv.slice(2);
const script = args.shift();
if (!script) {
  console.error('Usage: node scripts/run-playground.mjs <container-script> [--php 8.2] [--wp latest]');
  process.exit(2);
}

const phpIndex = args.indexOf('--php');
const php = phpIndex >= 0 ? args[phpIndex + 1] : '8.2';
if (phpIndex >= 0) args.splice(phpIndex, 2);
const wpIndex = args.indexOf('--wp');
const wp = wpIndex >= 0 ? args[wpIndex + 1] : 'latest';
if (wpIndex >= 0) args.splice(wpIndex, 2);

const isTools = script.startsWith('tools/');
const hostDir = isTools ? path.join(root, 'tools') : path.join(root, 'tests');
const mountPoint = isTools ? '/tools' : '/tests';
const relativeScript = script.replace(/^(tools|tests)\//, '');
const containerScript = `${mountPoint}/${relativeScript}`;

const childArgs = [
  cli,
  'php',
  '--php', php,
  '--wp', wp,
  '--mount-dir', path.join(root, 'vendor-credential-desk'), '/wordpress/wp-content/plugins/vendor-credential-desk',
  '--mount-dir', hostDir, mountPoint,
  ...args,
  '--',
  containerScript,
];

const child = spawn(process.execPath, childArgs, {
  cwd: root,
  stdio: 'inherit',
  env: process.env,
});
child.on('exit', (code, signal) => {
  if (signal) {
    console.error(`Playground terminated by ${signal}`);
    process.exit(1);
  }
  process.exit(code ?? 1);
});
