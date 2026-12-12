// Minifies assets/*.js and assets/*.css into *.min.* siblings.
import { build } from 'esbuild';

const js = ['passkeys-core', 'passkeys-login', 'passkeys-manage', 'passkeys-invites', 'passkeys-signup', 'passkeys-account', 'passkeys-comment-list'];
const css = ['passkeys-login', 'passkeys-manage', 'passkeys-admin', 'passkeys-setup', 'passkeys-signup', 'passkeys-login-page', 'passkeys-reset-page', 'passkeys-setup-page', 'passkeys-wp-login', 'passkeys-account', 'passkeys-garage', 'passkeys-comments', 'passkeys-comment-list'];

await Promise.all([
	// The QR code drawer bundles its library, so it is built on its own and
	// always loaded minified.
	build({
		entryPoints: ['assets/passkeys-qr.js'],
		outfile: 'assets/passkeys-qr.min.js',
		bundle: true,
		format: 'iife',
		minify: true,
		target: ['es2017'],
		legalComments: 'inline',
		logLevel: 'warning',
	}),
	...js.map((name) =>
		build({
			entryPoints: [`assets/${name}.js`],
			outfile: `assets/${name}.min.js`,
			minify: true,
			target: ['es2017'],
			legalComments: 'none',
			logLevel: 'warning',
		})
	),
	...css.map((name) =>
		build({
			entryPoints: [`assets/${name}.css`],
			outfile: `assets/${name}.min.css`,
			minify: true,
			logLevel: 'warning',
		})
	),
]);

console.log(`Built ${js.length + 1} scripts and ${css.length} stylesheets.`);
