#!/usr/bin/env node
import { createHash } from 'node:crypto';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import AdmZip from 'adm-zip';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const main = await readFile(path.join(root, 'vendor-credential-desk', 'vendor-credential-desk.php'), 'utf8');
const version = main.match(/VCD_VERSION[^0-9]+(\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?)/)?.[1];
if (!version) throw new Error('VCD_VERSION not found.');
const headerVersion = main.match(/^\s*\*\s*Version:\s*(\S+)\s*$/m)?.[1];
const packageJson = JSON.parse(await readFile(path.join(root, 'package.json'), 'utf8'));
if (headerVersion !== version) {
  throw new Error(`Plugin header Version ${headerVersion || 'missing'} does not match VCD_VERSION ${version}.`);
}
if (packageJson.version !== version) {
  throw new Error(`package.json version ${packageJson.version} does not match VCD_VERSION ${version}.`);
}
const zipPath = path.join(root, 'dist', `vendor-credential-desk-${version}.zip`);
const zip = new AdmZip(zipPath);
const entries = zip.getEntries().filter((entry) => !entry.isDirectory);
const sourceRoot = path.join(root, 'vendor-credential-desk');

async function files(dir, prefix = '') {
  const result = [];
  for (const entry of await readdir(dir, { withFileTypes: true })) {
    const relative = path.posix.join(prefix, entry.name);
    if (entry.isDirectory()) result.push(...await files(path.join(dir, entry.name), relative));
    else result.push(relative);
  }
  return result;
}

const sourceFiles = (await files(sourceRoot)).sort();
const zipNames = entries.map((entry) => entry.entryName).sort();
const expectedNames = sourceFiles.map((name) => `vendor-credential-desk/${name}`);
if (JSON.stringify(zipNames) !== JSON.stringify(expectedNames)) {
  throw new Error(`ZIP file list differs from source.\nZIP: ${zipNames}\nExpected: ${expectedNames}`);
}
for (const entry of entries) {
  const relative = entry.entryName.slice('vendor-credential-desk/'.length);
  const source = await readFile(path.join(sourceRoot, ...relative.split('/')));
  const archived = entry.getData();
  if (!source.equals(archived)) throw new Error(`ZIP byte mismatch: ${relative}`);
  if (entry.entryName.includes('\\')) throw new Error(`Non-portable ZIP path: ${entry.entryName}`);
  if (/(^|\/)(tests|tools|node_modules|vendor|dist)(\/|$)/.test(relative)) throw new Error(`Development path shipped: ${relative}`);
}
const hash = createHash('sha256').update(await readFile(zipPath)).digest('hex');
const checksumPath = `${zipPath}.sha256`;
const checksumText = await readFile(checksumPath, 'utf8');
const checksumParts = checksumText.trim().split(/\s+/);
const expectedFilename = `vendor-credential-desk-${version}.zip`;
if (checksumParts.length !== 2 || checksumParts[0] !== hash || checksumParts[1] !== expectedFilename) {
  throw new Error(`Checksum file does not exactly match ${hash} and ${expectedFilename}: ${checksumPath}`);
}
console.log(`Release integrity passed: ${entries.length} files, version ${version}`);
console.log(`SHA256: ${hash}`);
