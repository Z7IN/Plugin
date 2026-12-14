#!/usr/bin/env node
import { spawn, spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const port = process.env.E2E_PORT || '9410';
const baseURL = `http://127.0.0.1:${port}`;
const child = spawn(process.execPath, [path.join(root, 'scripts', 'serve.mjs')], {
  cwd: root,
  env: {
    ...process.env,
    PLAYGROUND_PORT: port,
    PLAYGROUND_AUTO_LOGIN: 'false',
  },
  stdio: 'inherit',
});
let childExit = null;
child.on('exit', (code, signal) => {
  childExit = { code, signal };
});

let stopping = false;
function stop(signal) {
  if (stopping) return;
  stopping = true;
  child.kill(signal);
}
process.on('SIGINT', () => stop('SIGINT'));
process.on('SIGTERM', () => stop('SIGTERM'));

async function cleanup() {
  stop('SIGTERM');
  await new Promise((resolve) => {
    if (childExit) resolve();
    else child.once('exit', resolve);
    setTimeout(resolve, 10000).unref();
  });
  if (process.platform === 'win32' && child.pid && !childExit) {
    spawnSync('taskkill', ['/pid', String(child.pid), '/T', '/F'], { stdio: 'ignore' });
  }
}

const readinessAttempts = Number(process.env.E2E_READY_ATTEMPTS || '72');
if (!Number.isInteger(readinessAttempts) || readinessAttempts < 1) {
  console.error('E2E_READY_ATTEMPTS must be a positive integer.');
  process.exit(2);
}
for (let attempt = 1; attempt <= readinessAttempts; attempt++) {
  if (childExit) {
    console.error(`E2E server exited before readiness (code ${childExit.code}, signal ${childExit.signal || 'none'}); no browser checks ran.`);
    await cleanup();
    process.exit(childExit.code || 1);
  }
  try {
    const response = await fetch(`${baseURL}/?vcd_e2e=fixture`, { signal: AbortSignal.timeout(30000) });
    const contentType = response.headers.get('content-type') || '';
    if (response.ok && contentType.includes('application/json')) {
      const fixture = await response.json();
      if (Number.isInteger(fixture.vendorId) && fixture.portal) {
        console.log(`E2E server ready at ${baseURL}`);
        break;
      }
    }
  } catch {
    // Playground can refuse connections while WordPress workers warm up.
  }
  if (attempt === readinessAttempts) {
    console.error(`E2E server did not become ready within ${readinessAttempts} attempts.`);
    await cleanup();
    process.exit(1);
  }
  await new Promise((resolve) => setTimeout(resolve, 5000));
}

const result = await new Promise((resolve) => {
  const tests = spawn(process.execPath, [path.join(root, 'scripts', 'e2e.mjs')], {
    cwd: root,
    env: { ...process.env, E2E_BASE_URL: baseURL },
    stdio: 'inherit',
  });
  tests.on('error', (error) => {
    console.error(error);
    resolve(1);
  });
  tests.on('exit', (code, signal) => resolve(code ?? (signal ? 1 : 0)));
});

await cleanup();
process.exit(result);
