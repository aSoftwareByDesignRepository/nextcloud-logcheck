#!/usr/bin/env node
// @ts-check
/**
 * Nonshared rendered geometry proof for the shared responsive-card CSS.
 *
 * This harness never contacts Nextcloud or any network service. It renders a
 * representative design-system table/card fixture in headless Chromium with
 * the exact shipped CSS bytes from this repository and asserts the geometry
 * contract at phone, tablet, and desktop widths.
 */
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';

const here = dirname(fileURLToPath(import.meta.url));
const appRoot = resolve(here, '..', '..');
const outDir = resolve(process.argv[2] || '/tmp/logcheck-responsive-card-geometry');
mkdirSync(outDir, { recursive: true });

const cssFiles = [
	'css/common/tokens.css',
	'css/common/shell-chrome.css',
	'css/common/badges.css',
	'css/common/page-patterns.css',
];
const cssInputs = cssFiles.map((file) => {
	const absolute = join(appRoot, file);
	const bytes = readFileSync(absolute);
	return {
		file,
		sha256: createHash('sha256').update(bytes).digest('hex'),
		css: bytes.toString('utf8'),
	};
});

const environmentCss = `
	/* Harness-only browser/NC chrome environment. Product selectors are never altered here. */
	:root {
		--color-main-background: #ffffff;
		--color-main-text: #1b1b1b;
		--color-text-maxcontrast: #555555;
		--color-border: #d8d8d8;
		--color-border-maxcontrast: #767676;
		--color-background-hover: #f2f2f2;
		--color-primary-element: #006aa3;
		--color-primary-element-text: #ffffff;
		--header-height: 50px;
		--border-radius: 6px;
		--border-radius-element: 12px;
		--border-radius-large: 16px;
		--border-radius-pill: 999px;
	}
	*, *::before, *::after { box-sizing: border-box; }
	html, body { margin: 0; padding: 0; min-height: 100%; }
	body {
		font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
		font-size: 16px;
		background: var(--color-main-background);
		color: var(--color-main-text);
	}
	button, input, select, textarea { font: inherit; }
	a { color: var(--color-primary-element); }
`;

const fixtureHtml = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>LogCheck responsive card geometry fixture</title>
<style>${environmentCss}</style>
${cssInputs.map((input) => `<style data-source-file="${input.file}">\n${input.css}\n</style>`).join('\n')}
</head>
<body>
<div id="content" class="app-logcheck">
	<div id="app-content" class="lck-app">
		<div id="app-content-wrapper" class="lck-shell">
			<main class="lck-main lck-page-stack">
				<section class="lck-card">
					<header class="lck-card__header">
						<div class="lck-card__header-text">
							<h1 class="lck-card__title">Representative responsive rows</h1>
							<p class="lck-card__lead">Badge, atomic reference, wrapped prose, timestamp, and row actions.</p>
						</div>
					</header>
					<div class="lck-card__body">
						<div class="table-container">
							<table class="table lck-table--responsive">
								<thead>
									<tr>
										<th>Status</th>
										<th>Reference</th>
										<th>Message</th>
										<th>Updated</th>
										<th class="lck-table-actions-col">Actions</th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td data-label="Status"><span class="lck-badge lck-badge--neutral"><span class="lck-badge__dot"></span><span class="lck-badge__label">Critically degraded synchronization status requiring attention</span></span></td>
										<td data-label="Reference"><a href="#" data-testid="atomic-reference">LCK-2026-VERYLONGUNBROKENREFERENCE-0123456789ABCDEF</a></td>
										<td data-label="Message"><span>The remote log collector reported repeated write failures while rotating the diagnostic archive.</span></td>
										<td data-label="Updated"><time datetime="2026-12-25T02:34:56Z">2026-12-25 02:34:56 UTC</time></td>
										<td data-label="Actions" class="actions-cell"><div class="lck-table-actions"><button type="button" class="btn">Review full diagnostic details</button><button type="button" class="btn">Deactivate</button></div></td>
									</tr>
									<tr>
										<td data-label="Status"><span class="lck-badge lck-badge--neutral"><span class="lck-badge__dot"></span><span class="lck-badge__label">Watching normally</span></span></td>
										<td data-label="Reference"><a href="#">LCK-SHORT-42</a></td>
										<td data-label="Message"><span>Short row.</span></td>
										<td data-label="Updated"><time datetime="2026-12-25T02:35:56Z">2026-12-25 02:35:56 UTC</time></td>
										<td data-label="Actions" class="actions-cell"><div class="lck-table-actions"><button type="button" class="btn">Open</button></div></td>
									</tr>
								</tbody>
							</table>
						</div>
					</div>
				</section>
			</main>
		</div>
	</div>
</div>
</body>
</html>`;

writeFileSync(join(outDir, 'fixture.html'), fixtureHtml);

function chromiumExecutableFallback() {
	const base = join(homedir(), '.cache', 'ms-playwright');
	if (!existsSync(base)) {
		return undefined;
	}
	const candidates = readdirSync(base)
		.filter((name) => name.startsWith('chromium_headless_shell-'))
		.sort()
		.reverse()
		.map((name) => join(base, name, 'chrome-headless-shell-linux64', 'chrome-headless-shell'))
		.filter((path) => existsSync(path));
	return candidates[0];
}

async function launchChromium() {
	if (process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH) {
		return chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH });
	}
	try {
		return await chromium.launch({ headless: true });
	} catch (error) {
		const fallback = chromiumExecutableFallback();
		if (!fallback) {
			throw error;
		}
		return chromium.launch({ headless: true, executablePath: fallback });
	}
}

function assert(condition, message, failures) {
	if (!condition) {
		failures.push(message);
	}
}

async function measure(page, width) {
	return page.evaluate(() => {
		const viewport = window.innerWidth;
		const rectOf = (el) => {
			const r = el.getBoundingClientRect();
			return { left: r.left, right: r.right, top: r.top, bottom: r.bottom, width: r.width, height: r.height };
		};
		const styleOf = (el) => {
			const cs = getComputedStyle(el);
			return {
				display: cs.display,
				flexWrap: cs.flexWrap,
				minWidth: cs.minWidth,
				maxWidth: cs.maxWidth,
				whiteSpace: cs.whiteSpace,
				overflowWrap: cs.overflowWrap,
				wordBreak: cs.wordBreak,
			};
		};
		const table = document.querySelector('.lck-table--responsive');
		const container = document.querySelector('.table-container');
		const firstCell = document.querySelector('tbody td');
		const badge = document.querySelector('.lck-badge');
		const badgeLabel = document.querySelector('.lck-badge__label');
		const actionButtons = [...document.querySelectorAll('.actions-cell .btn')];
		const visibleControls = [...document.querySelectorAll('tbody td, .lck-badge, .actions-cell .btn, tbody a')];
		return {
			viewport,
			documentScrollWidth: document.documentElement.scrollWidth,
			bodyScrollWidth: document.body.scrollWidth,
			container: {
				rect: rectOf(container),
				clientWidth: container.clientWidth,
				scrollWidth: container.scrollWidth,
			},
			table: {
				rect: rectOf(table),
				style: styleOf(table),
			},
			firstCell: {
				rect: rectOf(firstCell),
				style: styleOf(firstCell),
				clientWidth: firstCell.clientWidth,
				scrollWidth: firstCell.scrollWidth,
			},
			allCells: [...document.querySelectorAll('tbody td')].map((el, index) => ({
				index,
				className: String(el.getAttribute('class') || ''),
				rect: rectOf(el),
				style: styleOf(el),
				clientWidth: el.clientWidth,
				scrollWidth: el.scrollWidth,
				before: (() => {
					const ps = getComputedStyle(el, '::before');
					return { flex: ps.flex, flexBasis: ps.flexBasis, minWidth: ps.minWidth };
				})(),
			})),
			badge: {
				rect: rectOf(badge),
				style: styleOf(badge),
			},
			badgeLabel: {
				rect: rectOf(badgeLabel),
				style: styleOf(badgeLabel),
			},
			actionButtons: actionButtons.map((el) => ({ rect: rectOf(el), style: styleOf(el), text: el.textContent.trim() })),
			visibleControls: visibleControls.map((el) => ({
				tag: el.tagName.toLowerCase(),
				className: String(el.getAttribute('class') || ''),
				rect: rectOf(el),
			})),
		};
	});
}

const widths = [320, 375, 768, 1024, 1280];
const results = [];
let browser;
try {
	browser = await launchChromium();
	for (const width of widths) {
		const page = await browser.newPage({ viewport: { width, height: 900 } });
		await page.setContent(fixtureHtml, { waitUntil: 'load' });
		const metrics = await measure(page, width);
		const failures = [];

		assert(metrics.documentScrollWidth <= width + 1, `document horizontal overflow: scrollWidth=${metrics.documentScrollWidth}`, failures);
		assert(metrics.bodyScrollWidth <= width + 1, `body horizontal overflow: scrollWidth=${metrics.bodyScrollWidth}`, failures);
		assert(metrics.table.rect.left >= -1 && metrics.table.rect.right <= width + 1, `table escapes viewport: ${JSON.stringify(metrics.table.rect)}`, failures);
		for (const control of metrics.visibleControls) {
			assert(control.rect.left >= -1 && control.rect.right <= width + 1,
				`${control.tag}.${control.className} escapes viewport: ${JSON.stringify(control.rect)}`, failures);
		}

		if (width <= 768) {
			assert(metrics.table.style.display === 'block', `responsive table is not block on mobile: ${metrics.table.style.display}`, failures);
			assert(metrics.firstCell.style.display === 'flex', `content cell is not flex on mobile: ${metrics.firstCell.style.display}`, failures);
			assert(metrics.firstCell.style.flexWrap === 'wrap', `content cell cannot wrap: ${metrics.firstCell.style.flexWrap}`, failures);
			assert(metrics.firstCell.style.minWidth === '0px', `content cell lacks min-width:0: ${metrics.firstCell.style.minWidth}`, failures);
			assert(metrics.firstCell.style.whiteSpace === 'normal', `content cell lacks white-space:normal: ${metrics.firstCell.style.whiteSpace}`, failures);
			assert(metrics.firstCell.style.overflowWrap === 'break-word', `content cell lacks overflow-wrap:break-word: ${metrics.firstCell.style.overflowWrap}`, failures);
			assert(metrics.badge.style.whiteSpace === 'normal', `badge cannot wrap: ${metrics.badge.style.whiteSpace}`, failures);
			assert(metrics.badge.style.overflowWrap === 'break-word', `badge lacks overflow-wrap:break-word: ${metrics.badge.style.overflowWrap}`, failures);
			for (const cell of metrics.allCells) {
				assert(cell.scrollWidth <= cell.clientWidth + 1,
					`card cell ${cell.index} internally overflows horizontally: scroll=${cell.scrollWidth} client=${cell.clientWidth} class=${cell.className}`, failures);
			}
			const firstActionCell = metrics.allCells.find((cell) => cell.className.includes('actions-cell'));
			assert(firstActionCell !== undefined, 'representative actions cell missing', failures);
			if (firstActionCell) {
				assert(firstActionCell.style.whiteSpace === 'normal',
					`actions cell keeps nowrap in card mode: ${firstActionCell.style.whiteSpace}`, failures);
				assert(firstActionCell.before.flexBasis !== '8rem',
					`actions label pseudo keeps row flex-basis in column layout: ${firstActionCell.before.flexBasis}`, failures);
				const firstActionTop = metrics.actionButtons[0]?.rect.top ?? 0;
				assert(firstActionTop - firstActionCell.rect.top < 80,
					`actions are separated from their label by a column-flex blank: delta=${firstActionTop - firstActionCell.rect.top}`, failures);
			}
			for (const button of metrics.actionButtons) {
				assert(button.rect.height >= 44, `action button below touch height: ${button.text} ${button.rect.height}`, failures);
			}
		} else {
			assert(metrics.table.style.display === 'table', `responsive table does not return to table layout: ${metrics.table.style.display}`, failures);
			assert(metrics.container.scrollWidth <= metrics.container.clientWidth + 1,
				`desktop/tablet table requires horizontal scrolling: scroll=${metrics.container.scrollWidth} client=${metrics.container.clientWidth}`, failures);
			for (const button of metrics.actionButtons) {
				assert(button.rect.width > 0 && button.rect.height > 0, `action button not painted: ${button.text}`, failures);
			}
		}

		const png = `responsive-card-${width}.png`;
		await page.screenshot({ path: join(outDir, png), fullPage: true });
		results.push({ width, ok: failures.length === 0, failures, metrics, png });
		await page.close();
	}
} finally {
	if (browser) {
		await browser.close();
	}
}

const report = {
	artifact_type: 'logcheck_responsive_card_geometry_nonshared',
	ok: results.every((result) => result.ok),
	isolation: {
		network: 'none — fixture rendered with page.setContent and inline shipped CSS bytes',
		shared_nextcloud_contacted: false,
		shared_nextcloud_mutated: false,
	},
	css_inputs: cssInputs.map(({ file, sha256 }) => ({ file, sha256 })),
	widths: results,
};
writeFileSync(join(outDir, 'responsive-card-geometry.json'), `${JSON.stringify(report, null, 2)}\n`);
console.log(JSON.stringify({ ok: report.ok, outDir, widths: results.map(({ width, ok, failures }) => ({ width, ok, failures })) }, null, 2));
process.exit(report.ok ? 0 : 1);
