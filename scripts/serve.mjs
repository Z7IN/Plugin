#!/usr/bin/env node
import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const cli = path.join(root, 'node_modules', '@wp-playground', 'cli', 'wp-playground.js');
const port = process.env.PLAYGROUND_PORT || '9400';
const autoLogin = process.env.PLAYGROUND_AUTO_LOGIN !== 'false';
const pluginSource = path.resolve(root, process.env.VCD_PLUGIN_DIR || 'vendor-credential-desk');
const child = spawn(process.execPath, [
  cli,
  'server',
  '--php', process.env.PLAYGROUND_PHP || '8.2',
  '--wp', process.env.PLAYGROUND_WP || 'latest',
  '--port', port,
  autoLogin ? '--login' : '--no-login',
  '--blueprint', path.join(root, 'tools', 'blueprint.json'),
  '--blueprint-may-read-adjacent-files',
  '--mount-dir', pluginSource, '/wordpress/wp-content/plugins/vendor-credential-desk',
  '--mount-dir', path.join(root, 'tools'), '/tools',
  '--mount-dir', path.join(root, 'tests', 'e2e-plugin'), '/wordpress/wp-content/plugins/vcd-e2e-plugin',
  '--define-bool', 'VCD_TESTING', 'true',
], { cwd: root, stdio: 'inherit', env: process.env });

child.on('exit', (code) => process.exit(code ?? 1));
for (const signal of ['SIGINT', 'SIGTERM']) {
  process.on(signal, () => {
    if (child.exitCode === null) child.kill(signal);
  });
}
