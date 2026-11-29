import {
    test,
    expect,
    configureCsp,
    openHomepage,
    openPage,
    recordCspViolations,
    getCspViolations,
    isViolationOf,
    getEnforcedScriptSrc,
    getFixtureScript,
    getExternalFixtureScriptNonce,
    expectScriptExecuted,
    expectScriptNotExecuted,
    fixtureScripts,
    unsafeFixtureScripts,
    externalFixtureScript,
    sha256,
    WhitelistMode,
} from './csp-whitelist';
import {Page} from '@playwright/test';

async function expectUnsafeScriptsBlocked(page: Page) {
    for (const datasetKey of Object.values(unsafeFixtureScripts)) {
        const script = await getFixtureScript(page, datasetKey);
        expect(script.nonce, `Nonce of ${datasetKey}`).toBe('');
        await expectScriptNotExecuted(page, datasetKey);
    }

    expect(await getExternalFixtureScriptNonce(page, externalFixtureScript), 'Nonce of external script').toBe('');
    await expectScriptNotExecuted(page, externalFixtureScript);
}

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineCspWhitelistInlineJsTests(theme: string) {
    test('adds a nonce only to whitelisted blocks in custom mode', async function ({page}) {
        await configureCsp(page, theme, 'custom');
        const response = await openHomepage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        for (const datasetKey of [fixtureScripts.whitelisted, fixtureScripts.diWhitelisted]) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).not.toBe('');
            expect(scriptSrc).toContain(`'nonce-${script.nonce}'`);
            await expectScriptExecuted(page, datasetKey);
        }

        for (const datasetKey of [fixtureScripts.notWhitelisted, fixtureScripts.headChild]) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).toBe('');
            await expectScriptNotExecuted(page, datasetKey);
        }
    });

    test('does not add a nonce to children of a whitelisted block in custom mode', async function ({page}) {
        await configureCsp(page, theme, 'custom');
        await openHomepage(page);

        const child = await getFixtureScript(page, fixtureScripts.whitelistedChild);
        expect(child.nonce, 'Nonce of child script').toBe('');
        await expectScriptNotExecuted(page, fixtureScripts.whitelistedChild);
    });

    for (const mode of ['custom', 'all'] as WhitelistMode[]) {
        test(`does not add a nonce to dynamic or external scripts in mode ${mode}`, async function ({page}) {
            await configureCsp(page, theme, mode);
            await openHomepage(page);
            await expectUnsafeScriptsBlocked(page);
        });
    }

    test('adds a nonce to static scripts of all blocks in mode all', async function ({page}) {
        await configureCsp(page, theme, 'all');
        const response = await openHomepage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        for (const datasetKey of Object.values(fixtureScripts)) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).not.toBe('');
            expect(scriptSrc).toContain(`'nonce-${script.nonce}'`);
            await expectScriptExecuted(page, datasetKey);
        }
    });

    test('adds a hash only for whitelisted blocks in custom mode with hashes', async function ({page}) {
        await configureCsp(page, theme, 'custom', 'hash');
        const response = await openHomepage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        const whitelisted = await getFixtureScript(page, fixtureScripts.whitelisted);
        expect(whitelisted.nonce, 'Nonce of whitelisted script').toBe('');
        expect(scriptSrc, 'Hash of whitelisted script').toContain(`'sha256-${sha256(whitelisted.content)}'`);
        await expectScriptExecuted(page, fixtureScripts.whitelisted);

        for (const datasetKey of [fixtureScripts.notWhitelisted, fixtureScripts.whitelistedChild, unsafeFixtureScripts.dynamic]) {
            const script = await getFixtureScript(page, datasetKey);
            expect(scriptSrc, `Hash of ${datasetKey}`).not.toContain(`'sha256-${sha256(script.content)}'`);
            await expectScriptNotExecuted(page, datasetKey);
        }
    });

    test('adds a hash to static scripts of all blocks in mode all with hashes', async function ({page}) {
        await configureCsp(page, theme, 'all', 'hash');
        const response = await openHomepage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        for (const datasetKey of Object.values(fixtureScripts)) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).toBe('');
            expect(scriptSrc, `Hash of ${datasetKey}`).toContain(`'sha256-${sha256(script.content)}'`);
            await expectScriptExecuted(page, datasetKey);
        }

        const dynamic = await getFixtureScript(page, unsafeFixtureScripts.dynamic);
        expect(scriptSrc, 'Hash of dynamic script').not.toContain(`'sha256-${sha256(dynamic.content)}'`);
        await expectUnsafeScriptsBlocked(page);
    });

    test('adds a fresh nonce with every request', async function ({page}) {
        await configureCsp(page, theme, 'custom');

        const nonces: string[] = [];
        for (let i = 0; i < 2; i++) {
            const response = await openHomepage(page);
            const script = await getFixtureScript(page, fixtureScripts.whitelisted);
            expect(script.nonce, 'Nonce of whitelisted script').not.toBe('');
            expect(await getEnforcedScriptSrc(response)).toContain(`'nonce-${script.nonce}'`);
            nonces.push(script.nonce);
        }

        expect(nonces[0], 'Nonce of second request').not.toBe(nonces[1]);
    });

    test('uses hashes instead of shared nonces on pages served by the full page cache', async function ({page}) {
        await configureCsp(page, theme, 'custom');
        const url = '/?csp_whitelist_inline_js_cached=' + Date.now();
        await openPage(page, url);
        const response = await openPage(page, url);

        const cacheDebug = (await response.headerValue('x-magento-cache-debug')) ?? '';
        test.skip(cacheDebug.toUpperCase() !== 'HIT', 'Page is not served by the full page cache (or not in developer mode)');

        const scriptSrc = await getEnforcedScriptSrc(response);
        const whitelisted = await getFixtureScript(page, fixtureScripts.whitelisted);
        expect(whitelisted.nonce, 'Nonce of cached whitelisted script').toBe('');
        expect(scriptSrc, 'Hash of cached whitelisted script').toContain(`'sha256-${sha256(whitelisted.content)}'`);
        await expectScriptExecuted(page, fixtureScripts.whitelisted);

        const notWhitelisted = await getFixtureScript(page, fixtureScripts.notWhitelisted);
        expect(scriptSrc, 'Hash of cached non-whitelisted script').not.toContain(`'sha256-${sha256(notWhitelisted.content)}'`);
        await expectScriptNotExecuted(page, fixtureScripts.notWhitelisted);
    });

    test('only reports CSP violations for scripts that are not whitelisted', async function ({page}) {
        await configureCsp(page, theme, 'custom');
        await recordCspViolations(page);
        await openHomepage(page);

        const blocked = [
            fixtureScripts.notWhitelisted,
            fixtureScripts.headChild,
            fixtureScripts.whitelistedChild,
            unsafeFixtureScripts.dynamic,
        ];
        for (const datasetKey of blocked) {
            await expect.poll(
                async () => (await getCspViolations(page)).some(violation => isViolationOf(violation, datasetKey)),
                `CSP violation for ${datasetKey}`
            ).toBe(true);
        }

        const violations = await getCspViolations(page);
        for (const datasetKey of [fixtureScripts.whitelisted, fixtureScripts.diWhitelisted]) {
            expect(violations.filter(violation => isViolationOf(violation, datasetKey)), `CSP violations for ${datasetKey}`).toEqual([]);
        }
    });
}
