// @ts-check
/**
 * Seed / clear WatchRunner runtime error for Atlas craft (async Log alerts Try again).
 * Uses docker compose exec into the Nextcloud container — web-only, no AVD.
 */
const { execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const ncRoot = path.resolve(__dirname, '../../../../');
const composeFile = path.join(ncRoot, 'docker-compose.yml');

/**
 * @param {'error' | 'ok'} mode
 */
function patchWatchRuntime(mode) {
	const marker = mode === 'error' ? 'OK_SEEDED_ERROR' : 'OK_CLEARED';
	const phpBody =
		mode === 'error'
			? `require '/var/www/html/lib/base.php';
$svc = \\OC::$server->get(\\OCA\\LogCheck\\Service\\SettingsService::class);
$svc->patchRuntime([
  'last_run_ok' => false,
  'last_error' => 'Something went wrong. Try again.',
  'last_run_at' => time(),
]);
echo "${marker}\\n";
`
			: `require '/var/www/html/lib/base.php';
$svc = \\OC::$server->get(\\OCA\\LogCheck\\Service\\SettingsService::class);
$svc->patchRuntime([
  'last_run_ok' => true,
  'last_error' => null,
  'last_run_at' => time(),
]);
echo "${marker}\\n";
`;

	// Write into the bind-mounted apps tree so the container can read it as www-data.
	const hostScript = path.join(ncRoot, 'apps/logcheck/.atlas-runtime-seed.tmp.php');
	const containerScript = '/var/www/html/custom_apps/logcheck/.atlas-runtime-seed.tmp.php';
	fs.writeFileSync(hostScript, '<?php\n' + phpBody, { mode: 0o644 });
	try {
		const out = execFileSync(
			'docker',
			[
				'compose',
				'-f',
				composeFile,
				'exec',
				'-T',
				'-u',
				'www-data',
				'nextcloud',
				'php',
				containerScript,
			],
			{ cwd: ncRoot, encoding: 'utf8', timeout: 60_000 },
		);
		if (!out.includes(marker)) {
			throw new Error('atlas runtime seed failed: ' + out);
		}
		return out.trim();
	} finally {
		try {
			fs.unlinkSync(hostScript);
		} catch (_) {
			/* ignore */
		}
	}
}


/**
 * Run one temporary PHP seed script inside the Nextcloud container.
 * @param {string} phpBody
 * @param {string[]} args
 */
function runSeedPhp(phpBody, args = []) {
	const hostScript = path.join(ncRoot, 'apps/logcheck/.atlas-channel-seed.tmp.php');
	const containerScript = '/var/www/html/custom_apps/logcheck/.atlas-channel-seed.tmp.php';
	fs.writeFileSync(hostScript, '<?php\n' + phpBody, { mode: 0o644 });
	try {
		return execFileSync(
			'docker',
			[
				'compose', '-f', composeFile, 'exec', '-T', '-u', 'www-data', 'nextcloud',
				'php', containerScript, ...args,
			],
			{ cwd: ncRoot, encoding: 'utf8', timeout: 60_000 },
		);
	} finally {
		try {
			fs.unlinkSync(hostScript);
		} catch (_) {
			/* ignore */
		}
	}
}

/** Snapshot the durable slack channel row so craft seeding can be restored exactly. */
function snapshotSlackChannelState() {
	const out = runSeedPhp(`require '/var/www/html/lib/base.php';
$store = \\OC::$server->get(\\OCA\\LogCheck\\Service\\ChannelStateStore::class);
echo json_encode($store->get('slack'));
`);
	const text = out.trim();
	return text && text !== 'null' ? JSON.parse(text) : null;
}

/** Drive slack into the same runtime-disabled state repeated outbound failures produce. */
function disableSlackChannelForCraft() {
	const out = runSeedPhp(`require '/var/www/html/lib/base.php';
$store = \\OC::$server->get(\\OCA\\LogCheck\\Service\\ChannelStateStore::class);
for ($i = 0; $i < 5; $i++) {
  $store->recordFailure('slack', 'webhook craft seed failure');
}
echo json_encode($store->get('slack'));
`);
	const state = JSON.parse(out.trim());
	if (!state || state.disabled_at === null) {
		throw new Error('slack craft seed did not reach disabled state: ' + out);
	}
	return state;
}

/**
 * Restore a snapshot taken by snapshotSlackChannelState.
 * @param {object|null} state
 */
function restoreSlackChannelState(state) {
	const payload = Buffer.from(JSON.stringify(state), 'utf8').toString('base64');
	const out = runSeedPhp(`require '/var/www/html/lib/base.php';
$db = \\OC::$server->get(\\OCP\\IDBConnection::class);
$state = json_decode(base64_decode($argv[1] ?? ''), true);
$qb = $db->getQueryBuilder();
$qb->delete('lck_chan_state')
  ->where($qb->expr()->eq('channel', $qb->createNamedParameter('slack')))
  ->executeStatement();
if (is_array($state)) {
  $qb = $db->getQueryBuilder();
  $qb->insert('lck_chan_state')->values([
    'channel' => $qb->createNamedParameter('slack'),
    'fail_count' => $qb->createNamedParameter((int)($state['fail_count'] ?? 0)),
    'last_error' => $qb->createNamedParameter($state['last_error'] ?? null),
    'disabled_at' => $qb->createNamedParameter($state['disabled_at'] ?? null),
    'verified_at' => $qb->createNamedParameter($state['verified_at'] ?? null),
  ])->executeStatement();
}
echo "OK_RESTORED\\n";
`, [payload]);
	if (!out.includes('OK_RESTORED')) {
		throw new Error('slack channel state restore failed: ' + out);
	}
}

module.exports = {
	patchWatchRuntime,
	snapshotSlackChannelState,
	disableSlackChannelForCraft,
	restoreSlackChannelState,
};
