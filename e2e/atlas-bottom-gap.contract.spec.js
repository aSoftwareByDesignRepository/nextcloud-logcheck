// ATLAS_SHELL_BOTTOM_GAP_CONTRACT: shell bottom padding must survive
// overflowing content (shell_wrapper_shrink_bottom_gap).
const { test } = require('@playwright/test');
const { atlasShellBottomGapBody, atlasFormLogin } = require('../../_shared/e2e/atlas-bottom-gap-contract.js');

test('ATLAS_SHELL_BOTTOM_GAP_CONTRACT', atlasShellBottomGapBody({
	test,
	appId: 'logcheck',
	basePath: '/index.php/apps/logcheck',
	main: '#lck-main-content',
	login: (page) => atlasFormLogin(page),
}));
