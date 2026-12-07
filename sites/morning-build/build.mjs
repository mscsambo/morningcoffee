import { mkdir, readFile, readdir, copyFile } from 'node:fs/promises';
import { build } from 'esbuild';

const assets = Object.fromEntries(await Promise.all((await readdir('assets')).map(async name => [
  name, (await readFile(`assets/${name}`)).toString('base64'),
])));
const storefront = await readFile('worker/storefront.html', 'utf8');
await mkdir('dist/.openai', { recursive: true });
await copyFile('.openai/hosting.json', 'dist/.openai/hosting.json');
await build({
  entryPoints: ['worker/index.js'],
  outfile: 'dist/server/index.js',
  bundle: true,
  format: 'esm',
  platform: 'browser',
  target: 'es2022',
  define: { EMBEDDED_ASSETS: JSON.stringify(assets), STOREFRONT_HTML: JSON.stringify(storefront) },
});
