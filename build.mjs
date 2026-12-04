import { build } from 'esbuild';
import { readdirSync, rmSync } from 'node:fs';

for (const type of ['css', 'js']) {
	const dir = `assets/${type}`;

	// Remove old min files, including versioned names from before 3.4.0.
	readdirSync(dir)
		.filter((file) => file.endsWith(`.min.${type}`))
		.forEach((file) => rmSync(`${dir}/${file}`));

	await build({
		entryPoints: [`${dir}/src/*.${type}`],
		outdir: dir,
		entryNames: '[name].min',
		minify: true,
		logLevel: 'info',
	});
}
