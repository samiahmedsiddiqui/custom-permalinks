// Renders the plugin's WordPress.org and GitHub images with headless Chrome.
//
//   node design/build.mjs
//
// Needs Google Chrome (or set CHROME to its binary) and the brand fonts in
// ../brand-assets/fonts, next to this repository.
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath, pathToFileURL } from 'node:url';

const designDir = path.dirname(fileURLToPath(import.meta.url));
const root = path.dirname(designDir);
const fonts = path.resolve(root, '../brand-assets/fonts');
const chrome =
	process.env.CHROME ||
	'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';

const NAME = 'Custom Permalinks';
const TAGLINE = 'Set the exact URL for any content on your site';
// Matches the repository's About description, word for word.
const DESCRIPTION =
	'Set a custom URL for any post type, tag or category, and redirect the old one.';
const REPO_URL = 'github.com/samiahmedsiddiqui/custom-permalinks';

// The link symbol, drawn on a 256 × 256 grid centred on 0,0.
const symbol = `
	<g transform="rotate(-45) scale(0.86)" fill="none" stroke-linecap="round">
		<line x1="-46" y1="0" x2="46" y2="0" stroke="#00B6D8" stroke-width="20"/>
		<rect x="-104" y="-32" width="92" height="64" rx="32" stroke="#FFFFFF" stroke-width="20"/>
		<rect x="12" y="-32" width="92" height="64" rx="32" stroke="#FFFFFF" stroke-width="20"/>
	</g>`;

const symbolSvg = (className) =>
	`<svg class="${className}" viewBox="-128 -128 256 256">${symbol}</svg>`;

const iconSvg = `<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256" viewBox="0 0 256 256">
	<defs>
		<linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
			<stop offset="0" stop-color="#0F1D38"/>
			<stop offset="1" stop-color="#214796"/>
		</linearGradient>
	</defs>
	<rect width="256" height="256" fill="url(#bg)"/>
	<g transform="translate(128 128)">${symbol}
	</g>
</svg>
`;

const page = (width, height, css, body, scale = 1) => `<!DOCTYPE html>
<html><head><style>
@font-face { font-family: Alata; src: url("${pathToFileURL(
	path.join(fonts, 'alata/Alata-Regular.ttf')
)}"); }
@font-face { font-family: "Roboto Slab"; font-weight: 100 900; src: url("${pathToFileURL(
	path.join(fonts, 'roboto-slab/RobotoSlab[wght].ttf')
)}"); }
html, body { margin: 0; width: ${width * scale}px; height: ${
	height * scale
}px; overflow: hidden; }
.canvas { position: relative; width: ${width}px; height: ${height}px; overflow: hidden; zoom: ${scale}; color: #FFFFFF; }
.ring { position: absolute; border-radius: 50%; border: 2px solid rgba(0, 182, 216, 0.18); }
${css}
</style></head><body><div class="canvas">${body}</div></body></html>`;

// WordPress.org banner: tagline on one side, symbol on the other; `rtl` mirrors it.
const banner = (rtl) => {
	const start = rtl ? 'right' : 'left';
	const end = rtl ? 'left' : 'right';
	return {
		css: `
.canvas { background: linear-gradient(to ${end}, #0F1D38 0%, #0F1D38 30%, #214796 100%); font-family: Alata; }
.text { position: absolute; ${start}: 96px; top: 0; bottom: 0; width: 820px; display: flex; flex-direction: column; justify-content: center; text-align: ${start}; }
.name { font-size: 36px; line-height: 1.2; margin-bottom: 18px; }
.tagline { font-size: 72px; line-height: 1.12; }
.symbol { position: absolute; ${end}: 150px; top: 70px; width: 360px; height: 360px; }`,
		body: `
<div class="ring" style="width: 760px; height: 760px; ${end}: -120px; top: -130px; border-width: 28px;"></div>
<div class="ring" style="width: 420px; height: 420px; ${end}: 120px; top: 40px; border-width: 14px;"></div>
<div class="text"><div class="name">${NAME}</div><div class="tagline">${TAGLINE}</div></div>
${symbolSvg('symbol')}`,
	};
};

// GitHub README banner: the name and symbol only; the description is text below it.
const readmeBanner = {
	css: `
.canvas { background: linear-gradient(to right, #0F1D38 0%, #0F1D38 30%, #214796 100%); font-family: Alata; }
.name { position: absolute; left: 80px; top: 0; bottom: 0; display: flex; align-items: center; font-size: 68px; }
.symbol { position: absolute; right: 110px; top: 40px; width: 240px; height: 240px; }`,
	body: `
<div class="ring" style="width: 520px; height: 520px; right: -60px; top: -100px; border-width: 20px;"></div>
<div class="name">${NAME}</div>
${symbolSvg('symbol')}`,
};

// GitHub social preview card: name, description and repository address.
const socialPreview = {
	css: `
.canvas { background: linear-gradient(to right, #0F1D38 0%, #0F1D38 30%, #214796 100%); }
.name { position: absolute; left: 96px; top: 150px; font-family: Alata; font-size: 84px; line-height: 1.1; }
.description { position: absolute; left: 96px; top: 270px; width: 780px; font-family: "Roboto Slab"; font-weight: 400; font-size: 34px; line-height: 1.4; opacity: 0.85; }
.url { position: absolute; left: 96px; bottom: 90px; font-family: "Roboto Slab"; font-weight: 400; font-size: 24px; opacity: 0.7; }
.symbol { position: absolute; right: 96px; top: 180px; width: 280px; height: 280px; }`,
	body: `
<div class="ring" style="width: 720px; height: 720px; right: -110px; top: -40px; border-width: 26px;"></div>
<div class="name">${NAME}</div>
<div class="description">${DESCRIPTION}</div>
<div class="url">${REPO_URL}</div>
${symbolSvg('symbol')}`,
};

const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'cp-design-'));

function render(file, width, height, html) {
	const htmlFile = path.join(tmp, `${path.basename(file)}.html`);
	fs.writeFileSync(htmlFile, html);
	fs.mkdirSync(path.dirname(file), { recursive: true });
	execFileSync(
		chrome,
		[
			'--headless',
			'--disable-gpu',
			'--hide-scrollbars',
			'--allow-file-access-from-files',
			'--virtual-time-budget=2000',
			`--window-size=${width},${height}`,
			`--screenshot=${file}`,
			pathToFileURL(htmlFile).href,
		],
		{ stdio: 'ignore' }
	);
	process.stdout.write(`${path.relative(root, file)}\n`);
}

const wporg = path.join(root, '.wordpress-org');

fs.writeFileSync(path.join(designDir, 'icon.svg'), iconSvg);
fs.writeFileSync(path.join(wporg, 'icon.svg'), iconSvg);
for (const size of [256, 128]) {
	render(
		path.join(wporg, `icon-${size}x${size}.png`),
		size,
		size,
		page(
			256,
			256,
			'',
			iconSvg.replace('<svg ', '<svg style="display: block" '),
			size / 256
		)
	);
}

for (const rtl of [false, true]) {
	const { css, body } = banner(rtl);
	for (const [width, height, scale] of [
		[1544, 500, 1],
		[772, 250, 0.5],
	]) {
		render(
			path.join(
				wporg,
				`banner-${width}x${height}${rtl ? '-rtl' : ''}.png`
			),
			width,
			height,
			page(1544, 500, css, body, scale)
		);
	}
}

render(
	path.join(root, '.github/assets/banner.png'),
	1280,
	320,
	page(1280, 320, readmeBanner.css, readmeBanner.body)
);
render(
	path.join(designDir, 'social-preview.png'),
	1280,
	640,
	page(1280, 640, socialPreview.css, socialPreview.body)
);

fs.rmSync(tmp, { recursive: true, force: true });
