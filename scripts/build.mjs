#!/usr/bin/env node
import { createHash } from 'node:crypto';
import { mkdir, readFile, readdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import AdmZip from 'adm-zip';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = path.join(root, 'vendor-credential-desk');
const dist = path.join(root, 'dist');
const main = await readFile(path.join(source, 'vendor-credential-desk.php'), 'utf8');
const version = main.match(/VCD_VERSION[^0-9]+(\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?)/)?.[1];

if (!version || !/^\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?$/.test(version)) {
  throw new Error(`Invalid or missing VCD_VERSION: ${version}`);
}

async function sourceFiles(dir, prefix = '') {
  const files = [];
  for (const entry of await readdir(dir, { withFileTypes: true })) {
    const relative = path.posix.join(prefix, entry.name);
    if (entry.isDirectory()) {
      if (/^(node_modules|vendor|tests|tools|dist)$/.test(entry.name) || entry.name.startsWith('.')) {
        throw new Error(`Unexpected development directory in plugin source: ${relative}`);
      }
      files.push(...await sourceFiles(path.join(dir, entry.name), relative));
    } else {
      if (entry.name.startsWith('.')) throw new Error(`Unexpected hidden file in plugin source: ${relative}`);
      if (/^(composer\.(json|lock)|package(-lock)?\.json|README\.md)$/.test(entry.name)) {
        throw new Error(`Unexpected development metadata in plugin source: ${relative}`);
      }
      files.push(relative);
    }
  }
  return files.sort();
}

await mkdir(dist, { recursive: true });
const zip = new AdmZip();
for (const relative of await sourceFiles(source)) {
  const contents = await readFile(path.join(source, ...relative.split('/')));
  zip.addFile(`vendor-credential-desk/${relative}`, contents);
}
const zipPath = path.join(dist, `vendor-credential-desk-${version}.zip`);
await writeFile(zipPath, zip.toBuffer());
const hash = createHash('sha256').update(await readFile(zipPath)).digest('hex');
const checksumPath = `${zipPath}.sha256`;
await writeFile(checksumPath, `${hash}  vendor-credential-desk-${version}.zip`, 'ascii');
console.log(`Built: ${zipPath}`);
console.log(`SHA256: ${hash}`);
