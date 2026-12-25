import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { runInNewContext } from 'node:vm';

const [url, packagePath, engines = 'chromium,firefox,webkit', output] = process.argv.slice(2);
if (!url || !packagePath) throw new Error('Pass the isolated fixture URL and installed playwright package directory.');
const playwright = await import(pathToFileURL(resolve(packagePath, 'index.mjs')));
// The CLI-compatible scenario is also executable by this standalone multi-browser runner.
const sharedScenario = runInNewContext(readFileSync(new URL('./browser.mjs', import.meta.url), 'utf8'));
const submissions = [];
let failures = 0;
let passes = 0;
for (const engine of engines.split(',')) {
    const browser = await playwright[engine].launch();
    const test = async (name, callback, options = {}) => {
        const page = await browser.newPage(options);
        page.setDefaultTimeout(5000);
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        try {
            await page.goto(url);
            await page.evaluate(() => window.Craft.ButtonBoxReady);
            await page.waitForFunction(() => document.querySelector('buttonbox-dropdown')?.onSelection);
            await callback(page);
            assert.deepEqual(errors, [], 'Browser errors');
            console.log(`PASS ${engine}: ${name}`);
            passes++;
        } catch (error) {
            console.error(`FAIL ${engine}: ${name}\n${error.stack}`);
            failures++;
        } finally {
            await page.close();
        }
    };
    const select = async (page, id, label) => {
        await page.locator(`#${id}`).scrollIntoViewIfNeeded();
        await settle(page);
        const trigger = page.locator(`#${id}`).getByRole('button');
        const panelId = await trigger.getAttribute('aria-controls');
        await trigger.click();
        const option = page.getByRole('option', { name: label, exact: true }).and(page.locator(`[id^="${panelId}-option-"]`));
        await option.click();
        await option.waitFor({ state: 'hidden' });
    };
    const radio = (page, id, label) => page.locator(`#${id}`).getByRole('radio', { name: label, exact: true }).press('Space');
    const settle = (page) => page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))));
    const initial = { choice: 'alpha', multi: ['alpha'], dropdown: 'alpha', width: '50', position: 'center', rating: 2 };
    const submit = async (page, expected, name) => {
        const responsePromise = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().endsWith('/submitted.html'));
        await page.getByRole('button', { name: 'Submit', exact: true }).click();
        const response = await responsePromise;
        const query = response.request().postData();
        const data = await page.evaluate(() => [...new FormData(document.querySelector('#fixture'))]);
        assert.deepEqual(await response.json(), data, 'Received HTTP form body differs from native form data');
        assert.deepEqual([...new URLSearchParams(query)], data, 'Submitted values differ from native form data');
        submissions.push({ name: `${engine}: ${name}`, query, expected });
    };

    // The fixture has no Craft stylesheet, so give the choice colours their Craft tokens.
    const craftColours = (page) => page.addStyleTag({ content: ':root{--white:#fff;--gray-050:#f3f7fc;--gray-300:#cbd5e1;--blue-500:#3b82f6;--yellow-500:#eab308}' });

    await test('shared submission/reset/remount scenario', async (page) => {
        const result = await sharedScenario(page);
        console.log(`  ${result.passed} shared assertions; browser ${result.browser}`);
    });
    await test('field settings serialize the same values as a native form submission', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
        const values = (name) => page.evaluate((formName) => {
            const form = document.querySelector(`#settings-${formName}`);
            // PHP keeps the last repeated scalar, as with lightswitch fallbacks.
            const lastWins = (entries) => Object.fromEntries(entries.filter(([, value]) => typeof value === 'string'));
            return { native: lastWins([...new FormData(form)]), serialized: lastWins($(form).serializeArray().map(({ name: key, value }) => [key, value])) };
        }, name);
        const change = (name, value) => page.evaluate(([controlName, nextValue]) => {
            const control = document.querySelector(`pk-select[name="${controlName}"], pk-input[name="${controlName}"], pk-color-input[name="${controlName}"], pk-lightswitch[name="${controlName}"]`);
            if (control.localName === 'pk-lightswitch') control.checked = nextValue;
            else control.value = nextValue;
            control.dispatchEvent(new Event('change', { bubbles: true }));
        }, [name, value]);
        const changes = {
            visual: { 'types[visual][appearance][size]': ['lg', 'lg'], 'types[visual][appearance][textColor]': ['#112233', '#112233'], 'types[visual][imageFit]': ['contain', 'contain'], 'types[visual][appearance][showLabels]': [false, '0'] },
            width: { 'types[width][labelDisplay]': ['all', 'all'], 'types[width][appearance][radius]': ['4', '4'], 'types[width][showTooltips]': [true, '1'] },
            position: { 'types[position][appearance][size]': ['lg', 'lg'], 'types[position][appearance][selectionColor]': ['#445566', '#445566'], 'types[position][showTooltips]': [true, '1'] },
            rating: { 'types[rating][symbol]': ['heart', 'heart'], 'types[rating][activeColor]': ['#778899', '#778899'], 'types[rating][showLabels]': [false, '0'] },
            actions: { 'types[actions][size]': ['lg', 'lg'], 'types[actions][alignment]': ['end', 'end'], 'types[actions][spacing]': ['relaxed', 'relaxed'] },
        };
        for (const [form, controls] of Object.entries(changes)) {
            let { native, serialized } = await values(form);
            assert.deepEqual(serialized, native, `${form} initial settings differ`);
            for (const [name, [value, posted]] of Object.entries(controls)) {
                await change(name, value);
                ({ native, serialized } = await values(form));
                assert.equal(serialized[name], posted, `${name} was not serialized`);
                assert.deepEqual(serialized, native, `${form} settings differ after changing ${name}`);
            }
        }
        // Mirrored Kit values and generated option rows are setup, not unsaved edits. Navigate
        // rather than reload: Firefox restores edited form values on reload.
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
        for (const form of Object.keys(changes)) {
            assert.ok(await page.evaluate((name) => { const $form = $(`#settings-${name}`); return $form.data('initialSerializedValue') === $form.serialize(); }, form), `Setting up ${form} settings marked the form as edited`);
        }
        await change('types[visual][appearance][size]', 'sm');
        assert.ok(await page.evaluate(() => { const $form = $('#settings-visual'); return $form.data('initialSerializedValue') !== $form.serialize(); }), 'A real settings edit was not detected');
    });
    await test('option dialogs load lazy chunks from the asset folder', async (page) => {
        const chunks = [];
        page.on('request', (request) => { if (request.url().includes('/chunks/')) chunks.push(new URL(request.url()).pathname); });
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
        const markdown = page.waitForResponse((response) => response.url().includes('/chunks/markdown-'));
        await page.locator('#settings-visual [aria-label^="Actions for"]').first().click();
        await page.getByText('Edit option…', { exact: true }).first().click();
        await markdown;
        await page.waitForLoadState('networkidle');
        assert.deepEqual(chunks.filter((path) => !path.startsWith('/dist/chunks/')), [], 'Chunks were requested outside the asset folder');
    });
    await test('read-only field settings show their rows and preview, but nothing can change or submit', async (page) => {
        await page.goto(new URL('readonly-settings.html', url).href);
        await page.waitForFunction(() => document.querySelectorAll('[data-preview-ok]').length === 6);
        const state = () => page.evaluate(() => Object.fromEntries([...document.querySelectorAll('form')].map((form) => [form.id, {
            configRows: JSON.parse(form.querySelector('[data-config]').dataset.config).rows?.length,
            rows: [...form.querySelectorAll('pk-editable-table[data-bb-table], pk-editable-table[data-actions-table]')].map((table) => table.shadowRoot.querySelectorAll('tbody tr').length),
            cells: [...form.querySelectorAll('pk-editable-table')].map((table) => [...table.shadowRoot.querySelectorAll('pk-input')].map((input) => input.value)),
            rowValues: form.querySelectorAll('[data-bb-option-values] input, [data-actions-values] input').length,
            serialized: $(form).serializeArray().length,
            formData: [...new FormData(form).keys()].length,
            enabledKit: [...form.querySelectorAll('pk-input, pk-select, pk-color-input, pk-checkbox, pk-lightswitch, pk-image-browser, pk-editable-table')].filter((control) => !control.disabled).length,
            tableActions: [...form.querySelectorAll('pk-editable-table')].reduce((count, table) => count + table.shadowRoot.querySelectorAll('pk-button.add-row, td.actions').length, 0),
        }])));
        const initial = await state();
        for (const form of ['readonly-visual', 'readonly-multi', 'readonly-width', 'readonly-position', 'readonly-actions']) {
            assert.ok(initial[form].configRows > 0, `${form} has no configured rows`);
            assert.equal(initial[form].rows[0], initial[form].configRows, `${form} did not show its rows`);
            assert.ok(initial[form].rowValues > 0, `${form} did not build its row values`);
        }
        assert.deepEqual(initial['readonly-visual'].cells[0], ['Alpha', 'alpha', 'Beta', 'beta & "quoted"', 'Disabled', 'disabled'], 'Visual Choice option labels and values are not shown');
        for (const [form, result] of Object.entries(initial)) {
            assert.equal(result.serialized, 0, `${form} would submit values`);
            assert.equal(result.formData, 0, `${form} would submit native or Kit values`);
            assert.equal(result.enabledKit, 0, `${form} left Kit controls enabled`);
            assert.equal(result.tableActions, 0, `${form} offered table actions`);
        }
        for (const button of await page.getByRole('button', { name: 'Browse presets…' }).all()) await button.click({ force: true });
        await page.locator('#readonly-visual pk-editable-table[data-bb-table] pk-input input').first().click({ force: true });
        await page.keyboard.type('Changed');
        await settle(page);
        assert.equal(await page.locator('pk-dialog[open]').count(), 0, 'A read-only settings dialog opened');
        assert.deepEqual(await state(), initial, 'Read-only settings changed');
        assert.deepEqual(await page.evaluate(() => [...new Set(actionRequests)].sort()), ['buttonbox/action-links/preview', 'buttonbox/option-sets/preview', 'buttonbox/position/preview', 'buttonbox/rating/preview', 'buttonbox/width/preview'], 'Read-only settings sent other requests');
    });
    await test('settings previews keep a trial selection until defaults change', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => $('#settings-visual .buttonbox-visual-settings').data('buttonboxSettings'));
        // The fixture makes no Craft requests, so serve a fixed preview with Beta as the default.
        const serve = (defaultValue) => page.evaluate((value) => {
            const choice = (key) => `<label class="buttonbox-visual__option"><input class="buttonbox-visual__input" type="radio" name="preview" value="${key}" aria-label="${key}"${key === value ? ' checked' : ''}></label>`;
            Craft.sendActionRequest = async () => ({ data: { html: `<div class="buttonbox-visual">${choice('alpha')}${choice('beta')}</div>`, errors: [] } });
            const settings = $('#settings-visual .buttonbox-visual-settings').data('buttonboxSettings');
            settings.schedulePreview();
            return new Promise((done) => setTimeout(done, 400));
        }, defaultValue);
        const checked = () => page.locator('#settings-visual [data-bb-preview] input:checked').evaluateAll((nodes) => nodes.map((node) => node.value));
        await serve('beta');
        assert.deepEqual(await checked(), ['beta']);
        await page.locator('#settings-visual [data-bb-preview]').getByRole('radio', { name: 'alpha', exact: true }).check();
        await serve('beta');
        assert.deepEqual(await checked(), ['alpha'], 'Re-rendering discarded the trial selection');
        assert.equal(await page.locator('#settings-visual [data-bb-preview] .is-selected input').inputValue(), 'alpha', 'Restored selection was not styled');
        await serve('');
        assert.deepEqual(await checked(), [], 'A changed default did not replace the trial selection');
    });
    await test('visual option editor never keeps a disabled default', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => $('#settings-visual .buttonbox-visual-settings').data('buttonboxSettings'));
        const form = page.locator('#settings-visual');
        // [default, disabled] for the fixture's disabled option.
        const flags = () => page.evaluate(() => $('#settings-visual .buttonbox-visual-settings').data('buttonboxSettings').readRows().map((row) => [row.default, row.disabled])[2]);
        // Plugin Kit's styled control covers the native checkbox.
        await form.getByRole('checkbox', { name: 'Default, Disabled', exact: true }).check({ force: true });
        assert.deepEqual(await flags(), [true, false], 'Choosing a disabled option as the default kept it disabled');
        await form.getByRole('button', { name: 'Actions for Disabled', exact: true }).click();
        // WebKit exposes every row's closed menu items, so match only the open menu's.
        await page.getByRole('menuitem', { name: 'Edit option…' }).filter({ visible: true }).click();
        await page.getByText('Disable this option').click();
        await page.getByRole('button', { name: 'Done', exact: true }).click();
        assert.deepEqual(await flags(), [false, true], 'Disabling the default option kept it as the default');
    });
    await test('choosing an asset leaves its button able to take focus', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => $('#settings-visual .buttonbox-visual-settings').data('buttonboxSettings'));
        const result = await page.evaluate(async () => {
            const type = document.querySelector('#settings-visual pk-select[data-bb-key="visualType"]');
            type.value = 'image';
            type.dispatchEvent(new Event('change', { bubbles: true }));
            const trigger = type.parentElement.querySelector('[data-bb-asset-image]');
            const modals = [];
            let respond;
            Craft.createElementSelectorModal = (elementType, settings) => { modals.push(settings); return { destroy() {} }; };
            const send = Craft.sendActionRequest;
            Craft.sendActionRequest = (method, action) => action.endsWith('asset-image') ? new Promise((done) => { respond = done; }) : send();
            trigger.click();
            const selecting = modals[0].onSelect([{ id: 1 }]);
            // Craft focuses the trigger 200ms later, whether or not the image has loaded.
            trigger.focus();
            const focused = document.activeElement === trigger;
            trigger.click();
            const opened = modals.length;
            respond({ data: { url: '/pixel.svg' } });
            await selecting;
            trigger.click();
            return { focused, opened, kept: document.activeElement === trigger, reopened: modals.length, imageUrl: $('#settings-visual .buttonbox-visual-settings').data('buttonboxSettings').readRows()[0].imageUrl };
        });
        assert.deepEqual(result, { focused: true, opened: 1, kept: true, reopened: 2, imageUrl: '/pixel.svg' });
    });
    await test('pressing Choose asset keeps focus out of the first row', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => $('#settings-visual .buttonbox-visual-settings').data('buttonboxSettings'));
        await page.evaluate(() => {
            const type = document.querySelectorAll('#settings-visual pk-select[data-bb-key="visualType"]')[1];
            type.value = 'image';
            type.dispatchEvent(new Event('change', { bubbles: true }));
            Craft.createElementSelectorModal = () => ({ destroy() {} });
        });
        const button = page.locator('#settings-visual [data-bb-asset-image]').nth(1);
        await button.scrollIntoViewIfNeeded();
        await button.hover();
        await page.mouse.down();
        assert.ok(await button.evaluate((element) => document.activeElement === element), 'Pressing the button focused another control');
        await page.mouse.up();
    });
    await test('a Position wider than its field scrolls to every column', async (page) => {
        await page.goto(new URL('wide.html', url).href);
        const field = (id) => page.locator(`#${id} .buttonbox-position-field`);
        const fits = (id) => field(id).evaluate((element) => {
            const right = Math.max(...[...element.querySelectorAll('.buttonbox-position__option')].map((option) => option.getBoundingClientRect().right));
            return right <= element.getBoundingClientRect().right;
        });
        await page.setViewportSize({ width: 390, height: 800 });
        await settle(page);
        for (const [id, last] of [['wideGrid', 12], ['wideRow', 24]]) {
            assert.equal(await fits(id), false, `${id} fits the narrow field, so it can't test scrolling`);
            const box = await field(id).boundingBox();
            await page.mouse.move(box.x + 60, box.y + 16);
            await page.mouse.wheel(1000, 0);
            // Click once, after the scroll has settled. Repeated clicks would scroll a clipped grid by themselves.
            await page.waitForTimeout(1000);
            const option = field(id).locator('.buttonbox-position__option').nth(last - 1);
            const { x, y, width, height } = await option.boundingBox();
            await page.mouse.click(x + width / 2, y + height / 2);
            assert.equal(await option.locator('input').isChecked(), true, `${id} cut off its last column`);
        }
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), 390, 'A wide Position widened the page');
        await page.setViewportSize({ width: 1280, height: 800 });
        await settle(page);
        for (const id of ['wideGrid', 'wideRow']) {
            assert.equal(await field(id).evaluate((element) => element.scrollWidth <= element.clientWidth), true, `${id} scrolls when it fits`);
        }
    });
    await test('fields show what they hold after the Back button', async (page) => {
        const leaveAndReturn = async () => {
            await page.goto(new URL('rtl.html', url).href);
            await page.goBack();
        };
        await page.locator('#choice .buttonbox-visual__option').nth(1).click();
        await page.locator('#multi .buttonbox-visual__option').nth(1).click();
        await page.locator('#width').getByRole('radio', { name: '25%', exact: true }).check({ force: true });
        await page.locator('#position .buttonbox-position__option').first().click();
        await page.locator('#rating .buttonbox-rating__option').nth(3).click();
        await leaveAndReturn();
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        for (const id of ['choice', 'multi', 'width', 'position', 'rating']) {
            const { held, drawn } = await page.locator(`#${id}`).evaluate((element) => {
                const names = (selector) => [...element.querySelectorAll(selector)].map((input) => input.value);
                return { held: names('input:checked'), drawn: names('.is-selected input') };
            });
            // A rating also draws every symbol below the one it holds.
            assert.deepEqual(id === 'rating' ? drawn.slice(-1) : drawn, held, `${id} draws a different choice from the one it holds`);
        }
        await page.goto(new URL('legacy-back.html', url).href);
        await page.evaluate(() => {
            document.querySelectorAll('#legacyButtons input')[1].click();
            document.querySelector('#legacyColours select').selectedIndex = 1;
        });
        await leaveAndReturn();
        const legacy = await page.evaluate(() => ({ buttons: [document.querySelector('#legacyButtons input:checked').value, document.querySelector('#legacyButtons .active input').value], colours: [document.querySelector('#legacyColours select').selectedOptions[0].textContent.trim(), document.querySelector('#legacyColours .menubtn').textContent.trim()] }));
        assert.equal(legacy.buttons[1], legacy.buttons[0], 'Legacy Buttons draw a different choice from the one they hold');
        assert.equal(legacy.colours[1], legacy.colours[0], 'Legacy Colours draws a different choice from the one it holds');
    });
    await test('an open tooltip lets clicks through to the option it covers', async (page) => {
        await page.goto(new URL('covered.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        for (const id of ['coveredPosition', 'coveredChoice']) {
            // The last option, and the one directly above it.
            const [above, below] = await page.locator(`#${id}`).evaluate((element) => {
                const labels = [...element.querySelectorAll('label:has(input)')];
                const box = labels.at(-1).getBoundingClientRect();
                const index = labels.findLastIndex((label) => Math.abs(label.getBoundingClientRect().x - box.x) < 2 && label.getBoundingClientRect().y < box.y);
                return [index, labels.length - 1];
            });
            assert.notEqual(above, -1, `${id} has a single row`);
            const option = (index) => page.locator(`#${id} label:has(input)`).nth(index);
            await option(below).hover();
            await page.waitForFunction(() => [...document.querySelectorAll('pk-tooltip[for]')].some((tooltip) => tooltip.open));
            await settle(page);
            // Check every point of the option above, since the tooltip only covers part of a tall one.
            const covered = await option(above).evaluate((label) => {
                const box = label.getBoundingClientRect();
                // Plugin Kit's own 4px strip beside the option isn't ours to change.
                return Array.from({ length: Math.floor(box.height) - 6 }, (_, y) => document.elementFromPoint(box.x + box.width / 2, box.y + 1 + y)).filter((element) => !label.contains(element)).length;
            });
            assert.equal(covered, 0, `${id}'s tooltip covers the option above`);
            await page.mouse.move(0, 0);
            await page.waitForFunction(() => ![...document.querySelectorAll('pk-tooltip[for]')].some((tooltip) => tooltip.open));
        }
    });
    await test('option table edits keep submitted rows current with one settings pass per edit', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
        for (const [formName, selector, dataKey] of [['visual', '.buttonbox-visual-settings', 'buttonboxSettings'], ['position', '.buttonbox-position-settings', 'buttonboxPositionSettings']]) {
            const form = page.locator(`#settings-${formName}`);
            const table = form.locator('[data-bb-table]');
            // Count settings passes (Kit mirrors, appearance and the preview timer) per table edit.
            await page.evaluate(([name, container, key]) => {
                const settings = $(`#settings-${name} ${container}`).data(key);
                const schedule = settings.schedulePreview;
                settings.passes = 0;
                settings.schedulePreview = function(...args) {
                    this.passes++;
                    return schedule.apply(this, args);
                };
            }, [formName, selector, dataKey]);
            const passes = () => page.evaluate(([name, container, key]) => $(`#settings-${name} ${container}`).data(key).passes, [formName, selector, dataKey]);
            // The submitted option inputs must match the table's rows, in order, after every edit.
            const check = async (message) => {
                const state = await page.evaluate(([name, container, key]) => {
                    const element = document.querySelector(`#settings-${name}`);
                    const rows = $(`#settings-${name} ${container}`).data(key).optionTable.readRows();
                    const prefix = `types[${name}][options][`;
                    const expected = rows.flatMap((row, index) => Object.entries(row).map(([field, value]) => [`${prefix}${index}][${field}]`, typeof value === 'boolean' ? (value ? '1' : '') : String(value ?? '')]));
                    const options = (entries) => entries.filter(([field]) => field.startsWith(prefix));
                    return {
                        expected,
                        native: options([...new FormData(element)]),
                        serialized: options($(element).serializeArray().map(({ name: field, value }) => [field, value])),
                        labels: rows.map((row) => row.label),
                        dirty: $(element).data('initialSerializedValue') !== $(element).serialize(),
                    };
                }, [formName, selector, dataKey]);
                assert.deepEqual(state.native, state.expected, `${message}: submitted ${formName} options differ from the table`);
                assert.deepEqual(state.serialized, state.expected, `${message}: serialized ${formName} options differ from the table`);
                assert.ok(state.dirty, `${message}: the ${formName} edit was not detected as unsaved`);
                return state.labels;
            };
            const firstLabel = await page.evaluate(([name, container, key]) => $(`#settings-${name} ${container}`).data(key).optionTable.readRows()[0].label, [formName, selector, dataKey]);
            await table.locator(`pk-input[aria-label="Label, ${firstLabel}"]`).click();
            await page.keyboard.press('End');
            await page.keyboard.type('X');
            assert.equal(await passes(), 1, `Typing one ${formName} label character ran more than one settings pass`);
            assert.equal((await check('typing a label'))[0], `${firstLabel}X`);
            await page.keyboard.press('Tab');
            await page.keyboard.type('Y');
            await check('typing a value');
            await table.getByRole('button', { name: formName === 'visual' ? 'Add an option' : 'Add a position', exact: true }).click();
            await table.locator('pk-input[aria-label^="Label, "]').last().click();
            await page.keyboard.type('Added');
            let labels = await check('adding a row');
            assert.equal(labels.at(-1), 'Added');
            await table.getByRole('button', { name: 'Actions for Added', exact: true }).click();
            await page.getByRole('menuitem', { name: 'Move up' }).filter({ visible: true }).click();
            labels = await check('moving a row');
            assert.equal(labels.at(-2), 'Added');
            await table.getByRole('button', { name: `Delete ${labels[1]}`, exact: true }).click();
            const remaining = await check('deleting a row');
            assert.deepEqual(remaining, [labels[0], ...labels.slice(2)]);
            await table.getByRole('checkbox', { name: 'Default, Added', exact: true }).press('Space');
            const defaults = await page.evaluate(([name, container, key]) => $(`#settings-${name} ${container}`).data(key).optionTable.readRows().map((row) => row.default), [formName, selector, dataKey]);
            assert.deepEqual(defaults, remaining.map((label) => label === 'Added'), `Choosing a ${formName} default did not reach the table`);
            await check('choosing a default');
        }
    });
    await test('optional single choices clear, and hover previews follow the pointer', async (page) => {
        const value = (name) => page.evaluate((key) => [...new FormData(document.querySelector('#fixture'))].filter(([field]) => field === key).map(([, entry]) => entry), name);
        const clear = (id) => page.locator(`#${id}`).getByRole('button', { name: 'Clear selection', exact: true });
        await clear('choice').click();
        assert.deepEqual(await value('fields[nested][choice]'), [''], 'Cleared choice did not submit its empty fallback');
        assert.equal(await page.locator('#choice .is-selected').count(), 0);
        assert.ok(await clear('choice').isHidden(), 'Clear stayed visible without a selection');
        assert.ok(await page.locator('#choice').getByRole('radio', { name: 'Alpha', exact: true }).evaluate((node) => node === document.activeElement), 'Focus was lost after clearing');
        assert.equal(await page.locator('#static-choice [data-bb-clear]').count(), 0, 'Read-only choices offer Clear');
        // An unavailable stored identity submits through its fallback until cleared, and reset restores it.
        assert.ok(await clear('orphanPosition').isVisible(), 'Unavailable Position cannot be cleared');
        await clear('orphanPosition').click();
        assert.deepEqual(await value('fields[nested][orphanPosition]'), ['']);
        assert.ok(await page.locator('[data-position-invalid]').isHidden(), 'Cleared Position kept its unavailable warning');
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        assert.deepEqual(await value('fields[nested][orphanPosition]'), ['base64:cmVtb3ZlZA=='], 'Reset lost the unavailable Position value');
        assert.ok(await page.locator('[data-position-invalid]').isVisible() && await clear('orphanPosition').isVisible() && await clear('choice').isVisible());
        assert.deepEqual(await value('fields[nested][choice]'), ['', 'base64:YWxwaGE=']);
        // Clicking, or pressing Space on, the selected option clears it; Delete does too.
        await page.locator('#choice .buttonbox-visual__option', { hasText: 'Alpha' }).click();
        await settle(page);
        assert.deepEqual(await value('fields[nested][choice]'), [''], 'Clicking the selected choice did not clear it');
        await page.locator('#choice .buttonbox-visual__option', { hasText: 'Beta' }).click();
        await settle(page);
        assert.deepEqual(await value('fields[nested][choice]'), ['', 'base64:YmV0YSAmICJxdW90ZWQi'], 'Clicking another choice did not select it');
        await page.locator('#choice').getByRole('radio', { name: 'Beta', exact: true }).press('Space');
        await settle(page);
        assert.deepEqual(await value('fields[nested][choice]'), [''], 'Space on the selected choice did not clear it');
        assert.ok(await page.locator('#choice').getByRole('radio', { name: 'Beta', exact: true }).evaluate((node) => node === document.activeElement), 'Clearing by keyboard moved focus');
        await page.locator('#position .buttonbox-position__option').nth(4).click();
        await settle(page);
        assert.deepEqual(await value('fields[nested][position]'), [''], 'Clicking the selected position did not clear it');
        await page.locator('#width').getByRole('radio', { name: '50%', exact: true }).press('Delete');
        assert.deepEqual(await value('fields[nested][width]'), [''], 'Delete on the selected width did not clear it');
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        // Width's readout follows the hovered stop, then returns to the stored selection.
        const readout = page.locator('#width .buttonbox-width-field__value');
        await page.locator('#width .buttonbox-width-field__option').nth(2).hover();
        assert.equal(await readout.textContent(), '75%', 'Width readout ignored the hovered stop');
        await page.mouse.move(0, 0);
        assert.equal(await readout.textContent(), '50%', 'Width readout did not restore the selection');
        // Clicking the current rating again clears it when clearing is allowed.
        await page.locator('#rating .buttonbox-rating__option').nth(1).click();
        await settle(page);
        assert.deepEqual(await value('fields[nested][rating]'), [''], 'Clicking the current rating did not clear it');
        assert.equal(await page.locator('#rating .buttonbox-rating__option.is-selected').count(), 0, 'Cleared Rating kept selected stars');
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        await page.mouse.move(0, 0);
        // Hovering a lower star previews that lower rating.
        const colours = () => page.locator('#rating .buttonbox-rating__star').evaluateAll((nodes) => nodes.map((node) => getComputedStyle(node).color));
        const [active, , , , inactive] = await colours();
        await page.locator('#rating .buttonbox-rating__option').first().hover();
        // Star colours transition, so wait for the hovered state to settle.
        await page.waitForTimeout(250);
        assert.deepEqual(await colours(), [active, inactive, inactive, inactive, inactive], 'Rating hover did not preview a lower value');
        // Symbols touch, so the seam between two symbols still previews a rating.
        const [first, second] = await page.locator('#rating .buttonbox-rating__option').evaluateAll((nodes) => nodes.slice(0, 2).map((node) => node.getBoundingClientRect().toJSON()));
        assert.ok(second.left - first.right <= 0.5, 'Rating symbols have a gap between them');
        const seam = await page.evaluate(([x, y]) => Boolean(document.elementFromPoint(x, y)?.closest('.buttonbox-rating__option')), [(first.right + second.left) / 2, first.top + first.height / 2]);
        assert.ok(seam, 'The seam between symbols is outside every rating option');
    });
    await test('hover and focus preview a width, and hover wins', async (page) => {
        await craftColours(page);
        const filled = () => page.locator('#width .buttonbox-width-field__sample').evaluateAll((nodes) => nodes.map((node) => getComputedStyle(node).backgroundColor)).then((colours) => colours.filter((colour) => colour === colours[0]).length);
        const options = page.locator('#width .buttonbox-width-field__option');
        assert.equal(await filled(), 2, 'Width bar did not show its selection');
        await options.nth(2).hover();
        await page.waitForTimeout(250);
        assert.equal(await filled(), 3, 'Width bar did not preview the hovered width');
        await options.nth(0).hover();
        await page.waitForTimeout(250);
        assert.equal(await filled(), 1, 'Width bar did not preview a lower width');
        // Arrow keys show the focus ring on the next width while the pointer stays on the first.
        await options.nth(1).locator('input').focus();
        await page.keyboard.press('ArrowRight');
        await page.waitForTimeout(250);
        assert.equal(await filled(), 1, 'A focused width replaced the hovered one');
        await page.mouse.move(0, 0);
        await page.waitForTimeout(250);
        assert.equal(await filled(), 3, 'Width bar did not show the focused width');
    });
    // Playwright can't emulate a touch device in Firefox.
    if (engine !== 'firefox') await test('a tapped choice, rating or width shows what is stored', async (page) => {
        assert.ok(await page.evaluate(() => matchMedia('(hover: none)').matches), 'The page is not emulating touch');
        await craftColours(page);
        await page.waitForTimeout(250);
        const state = (id, part) => page.locator(`#${id} ${part}`).evaluateAll((nodes) => nodes.map((node) => getComputedStyle(node)[node.matches('.buttonbox-rating__star') ? 'color' : 'backgroundColor']));
        // Poll, because a tap's effect can take a while on a busy machine.
        const settled = async (id, part, done) => {
            for (let i = 0; i < 40 && !done(await state(id, part)); i++) await page.waitForTimeout(50);
            return state(id, part);
        };
        for (const [id, option, part] of [['rating', '.buttonbox-rating__option', '.buttonbox-rating__star'], ['width', '.buttonbox-width-field__option', '.buttonbox-width-field__sample']]) {
            const before = await state(id, part);
            assert.notEqual(before[0], before.at(-1), `${id} did not show its selection`);
            await page.locator(`#${id} ${option}`).nth(1).tap();
            assert.deepEqual(new Set(await settled(id, part, (now) => new Set(now).size === 1)), new Set([before.at(-1)]), `${id} still looks selected after a tap cleared it`);
            await page.locator(`#${id} ${option}`).nth(1).tap();
            assert.deepEqual(await settled(id, part, (now) => String(now) === String(before)), before, `${id} did not show the tapped value`);
        }
        // Tiles, Cards, List and Swatches outline the selected option.
        await page.locator('#choice .buttonbox-visual').evaluate((element) => {
            element.classList.replace('buttonbox-visual--segmented', 'buttonbox-visual--outlined');
            element.style.setProperty('--buttonbox-choice-accent', 'rgb(1, 2, 3)');
        });
        const outlined = () => page.locator('#choice .buttonbox-visual__control').evaluateAll((nodes) => nodes.map((node) => getComputedStyle(node).borderTopColor === 'rgb(1, 2, 3)'));
        const outline = async (index, expected, message) => {
            for (let i = 0; i < 40 && (await outlined())[index] !== expected; i++) await page.waitForTimeout(50);
            assert.equal((await outlined())[index], expected, message);
        };
        await outline(0, true, 'The selected choice has no outline');
        await page.locator('#choice .buttonbox-visual__option').first().tap();
        await outline(0, false, 'A choice still looks selected after a tap cleared it');
        const strokes = await page.locator('#choice .buttonbox-visual__option').evaluateAll((nodes) => nodes.map((node) => getComputedStyle(node).getPropertyValue('--buttonbox-sample-stroke')));
        assert.equal(strokes[0], strokes.at(-1), 'The artwork still looks selected after a tap cleared it');
        // Craft's slideouts focus the first field by script, and wrap each input in a group that can't take focus.
        await page.reload();
        await craftColours(page);
        await page.waitForTimeout(250);
        await page.locator('#width').evaluate((fieldset) => {
            const group = document.createElement('div');
            group.id = 'width';
            group.setAttribute('role', 'group');
            group.append(...fieldset.childNodes);
            fieldset.replaceWith(group);
            const title = document.createElement('input');
            group.before(title);
            title.focus();
        });
        await page.locator('#width .buttonbox-width-field__option').nth(1).tap();
        assert.equal(new Set(await settled('width', '.buttonbox-width-field__sample', (now) => new Set(now).size === 1)).size, 1, 'A width cleared after a scripted focus still looks selected');
    }, { hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } });
    await test('Position grids keep physical left and right in a right-to-left control panel', async (page) => {
        await page.goto(new URL('rtl.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        const cell = (id, name) => page.locator(`#${id}`).getByRole('radio', { name, exact: true });
        const left = async (id, name) => (await cell(id, name).locator('xpath=..').boundingBox()).x;
        assert.ok(await left('rtlGrid', 'Top left') < await left('rtlGrid', 'Top right'), 'Top left is not on the left');
        assert.ok(await left('rtlGrid', 'Bottom left') < await left('rtlGrid', 'Bottom center'), 'Bottom left is not on the left');
        assert.ok(await left('rtlHorizontal', 'Left') < await left('rtlHorizontal', 'Right'), 'Left alignment is not on the left');
        // Arrow keys follow the visible geometry.
        await cell('rtlGrid', 'Center').press('ArrowRight');
        assert.equal(await page.locator('#rtlGrid input:checked').getAttribute('value'), 'base64:Y2VudGVyLXJpZ2h0', 'ArrowRight did not select Center right');
        assert.ok(await left('rtlGrid', 'Center right') > await left('rtlGrid', 'Center'), 'ArrowRight moved the selection left');
        await cell('rtlHorizontal', 'Center').press('ArrowLeft');
        assert.equal(await page.locator('#rtlHorizontal input:checked').getAttribute('value'), 'base64:bGVmdA==', 'ArrowLeft did not select Left');
    });
    await test('legacy choices do not scroll a right-to-left page sideways', async (page) => {
        await page.goto(new URL('legacy-rtl.html', url).href);
        for (const id of ['legacyStars', 'legacyButtons', 'legacyWidth']) {
            await page.locator(`#${id} input[type=radio]`).last().focus();
            const { scroll, width, viewport } = await page.evaluate(() => ({ scroll: window.scrollX, width: document.scrollingElement.scrollWidth, viewport: document.documentElement.clientWidth }));
            assert.equal(scroll, 0, `Focusing ${id} scrolled the page sideways`);
            assert.ok(width <= viewport, `${id} widened the page to ${width}px`);
        }
    });
    await test('optional Positions clear unavailable values without a clear button', async (page) => {
        await page.goto(new URL('unavailable.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        const value = (name) => page.evaluate((key) => [...new FormData(document.querySelector('#unavailable'))].filter(([field]) => field === key).map(([, entry]) => entry), `fields[nested][${name}]`);
        const reset = async () => {
            await page.getByRole('button', { name: 'Reset', exact: true }).click();
            await settle(page);
        };
        const stored = 'base64:dG9wLXJpZ2h0';
        const cell = page.locator('#disabledPosition .buttonbox-position__option.is-disabled');
        assert.deepEqual(await value('disabledPosition'), [stored]);
        // The cell is aria-disabled, so skip Playwright's enabled check; the click is still a real pointer click.
        await cell.click({ force: true });
        await settle(page);
        assert.deepEqual(await value('disabledPosition'), [''], 'Choosing the disabled stored position again did not clear it');
        assert.ok(await page.locator('#disabledPosition [data-position-invalid]').isHidden(), 'Cleared Position kept its unavailable warning');
        assert.equal(await page.locator('#disabledPosition .is-selected').count(), 0, 'Cleared Position kept its selected cell');
        await cell.click({ force: true });
        assert.deepEqual(await value('disabledPosition'), [''], 'Clicking a cleared disabled position selected it again');
        for (const key of ['Delete', 'Backspace', ' ']) {
            await reset();
            assert.deepEqual(await value('disabledPosition'), [stored], 'Reset lost the disabled stored position');
            await cell.press(key);
            assert.deepEqual(await value('disabledPosition'), [''], `${key} on the disabled stored position did not clear it`);
        }
        // A removed position has no cell, so Delete on any position clears it without selecting that position.
        assert.deepEqual(await value('removedPosition'), ['base64:cmVtb3ZlZA==']);
        await page.locator('#removedPosition').getByRole('radio', { name: 'Center', exact: true }).press('Delete');
        assert.deepEqual(await value('removedPosition'), [''], 'Delete did not clear the removed position');
        assert.ok(await page.locator('#removedPosition [data-position-invalid]').isHidden(), 'Cleared Position kept its unavailable warning');
        // Once cleared, Delete on an unselected position changes nothing.
        await page.locator('#removedPosition').getByRole('radio', { name: 'Center', exact: true }).press('Delete');
        assert.deepEqual(await value('removedPosition'), ['']);
        await reset();
        assert.deepEqual(await value('removedPosition'), ['base64:cmVtb3ZlZA=='], 'Reset lost the removed position');
        // After another position replaces it, Delete on a different position leaves that choice alone.
        await page.locator('#removedPosition').getByRole('radio', { name: 'Top left', exact: true }).press('Space');
        await page.locator('#removedPosition').getByRole('radio', { name: 'Center', exact: true }).press('Delete');
        assert.deepEqual((await value('removedPosition')).at(-1), 'base64:dG9wLWxlZnQ=', 'Delete on an unselected position cleared the replacement');
        // Width shares the fallback, so Delete on any width clears an unavailable width.
        assert.deepEqual(await value('removedWidth'), ['base64:cmVtb3ZlZA==']);
        await page.locator('#removedWidth').getByRole('radio', { name: '50%', exact: true }).press('Delete');
        assert.deepEqual(await value('removedWidth'), [''], 'Delete did not clear the removed width');
        assert.ok(await page.locator('#removedWidth [data-width-invalid]').isHidden(), 'Cleared Width kept its unavailable warning');
        // A Rating above its maximum lights no symbols and warns until a rating replaces it or it is cleared.
        const warning = page.locator('#overRating [data-rating-invalid]');
        const lit = () => page.locator('#overRating .buttonbox-rating__option.is-selected').count();
        assert.deepEqual(await value('overRating'), ['8']);
        assert.ok(await warning.isVisible(), 'Out-of-range Rating showed no warning');
        assert.equal(await lit(), 0, 'Out-of-range Rating lit its symbols');
        await page.locator('#overRating').getByRole('radio', { name: '3 of 5', exact: true }).press('Space');
        assert.equal((await value('overRating')).at(-1), '3', 'Choosing a rating did not replace the out-of-range value');
        assert.ok(await warning.isHidden(), 'Replaced Rating kept its warning');
        assert.equal(await lit(), 3);
        await reset();
        assert.deepEqual(await value('overRating'), ['8'], 'Reset lost the out-of-range Rating');
        assert.ok(await warning.isVisible() && await lit() === 0, 'Reset did not restore the out-of-range Rating');
        await page.locator('#overRating').getByRole('button', { name: 'Clear selection', exact: true }).click();
        assert.deepEqual(await value('overRating'), [''], 'Clear did not clear the out-of-range Rating');
        assert.ok(await warning.isHidden(), 'Cleared Rating kept its warning');
        await reset();
        await page.locator('#overRating').getByRole('radio', { name: '2 of 5', exact: true }).press('Delete');
        assert.deepEqual(await value('overRating'), [''], 'Delete did not clear the out-of-range Rating');
    });
    await test('a stored disabled choice cannot be selected again once replaced or cleared', async (page) => {
        await page.goto(new URL('unavailable.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        const value = (name) => page.evaluate((key) => [...new FormData(document.querySelector('#unavailable'))].filter(([field]) => field.startsWith(key)).map(([, entry]) => entry).filter(Boolean), `fields[nested][${name}]`);
        const reset = async () => {
            await page.getByRole('button', { name: 'Reset', exact: true }).click();
            await settle(page);
        };
        const stored = 'base64:ZGlzYWJsZWQ=';
        for (const [id, role] of [['retiredChoice', 'radio'], ['retiredMulti', 'checkbox']]) {
            const retired = page.locator(`#${id}`).getByRole(role, { name: 'Disabled', exact: true });
            const alpha = page.locator(`#${id}`).getByRole(role, { name: 'Alpha', exact: true });
            assert.deepEqual(await value(id), [stored], `${id} stopped submitting its stored value`);
            assert.ok(await retired.isEnabled(), `${id} cannot be corrected`);
            if (role === 'checkbox') await retired.press('Space');
            await alpha.press('Space');
            await settle(page);
            assert.deepEqual(await value(id), ['base64:YWxwaGE='], `${id} did not take its replacement`);
            assert.ok(await retired.isDisabled(), `${id} can select its disabled option again`);
            await reset();
            assert.deepEqual(await value(id), [stored], `Reset lost the stored value of ${id}`);
            assert.ok(await retired.isEnabled(), `Reset left ${id} disabled`);
            // Clearing it without a replacement keeps focus inside the field.
            await retired.press('Space');
            await settle(page);
            assert.deepEqual(await value(id), [], `${id} did not clear`);
            assert.ok(await retired.isDisabled(), `Cleared ${id} can select its disabled option again`);
            assert.ok(await page.evaluate((field) => document.querySelector(`#${field}`).contains(document.activeElement), id), `Clearing ${id} lost keyboard focus`);
            await reset();
        }
        await page.locator('#onlyRetired').getByRole('radio', { name: 'Disabled', exact: true }).press('Space');
        await settle(page);
        assert.deepEqual(await value('onlyRetired'), [], 'onlyRetired did not clear');
        assert.ok(await page.evaluate(() => document.querySelector('#onlyRetired').contains(document.activeElement)), 'Clearing the only choice lost keyboard focus');
    });
    await test('Position tooltips follow keyboard focus', async (page) => {
        await page.goto(new URL('tooltips.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        await page.waitForFunction(() => customElements.get('pk-tooltip'));
        const open = () => page.locator('pk-tooltip').evaluateAll((nodes) => nodes.filter((node) => node.open).map((node) => node.content));
        const expectOpen = (labels, message) => page.waitForFunction((expected) => JSON.stringify([...document.querySelectorAll('pk-tooltip')].filter((node) => node.open).map((node) => node.content)) === expected, JSON.stringify(labels)).catch(async () => assert.deepEqual(await open(), labels, message));
        await page.locator('.buttonbox-position__input').first().focus();
        await expectOpen(['Top left'], 'Focusing a position did not show its label');
        // The disabled top centre position is skipped.
        await page.keyboard.press('ArrowRight');
        await expectOpen(['Top right'], 'The tooltip did not follow the arrow keys');
        await page.keyboard.press('Escape');
        await expectOpen([], 'Escape did not close the tooltip');
        await page.keyboard.press('ArrowDown');
        await expectOpen(['Center right'], 'The tooltip did not come back on the next position');
        await page.locator('.buttonbox-position__input:checked').blur();
        await expectOpen([], 'Leaving the field left its tooltip open');
    });
    await test('focus rings resolve without a customised Craft token', async (page) => {
        // Craft defines --focus-ring-color only when customised; the ring must still resolve to a colour.
        await page.locator('#position').getByRole('radio', { name: 'Center', exact: true }).focus();
        await page.keyboard.press('ArrowRight');
        const ring = await page.locator('#position input:checked + .buttonbox-position__dot').evaluate((node) => getComputedStyle(node).boxShadow);
        assert.match(ring, /rgb\(2, 132, 199\)/, 'Position focus ring fell back to the text colour');
    });
    await test('Action Links images follow the button size like icons', async (page) => {
        await page.route('**/dist/buttonbox.js', (route) => route.abort());
        await page.goto(new URL('actions.html', url).href);
        const loading = await page.locator('#actions-default img').evaluateAll((nodes) => nodes.map((node) => node.getBoundingClientRect().width));
        assert.deepEqual(loading, [18, 18], 'Images took their natural size before the button component loaded');
        await page.unroute('**/dist/buttonbox.js');
        await page.goto(new URL('actions.html', url).href);
        await page.waitForFunction(() => customElements.get('pk-button'));
        const sizes = {};
        for (const size of ['xxs', 'default', 'xl']) {
            const widths = await page.locator(`#actions-${size}`).locator('svg, img').evaluateAll((nodes) => nodes.map((node) => [node.getBoundingClientRect().width, node.getBoundingClientRect().height]).flat());
            assert.equal(widths.length, 6, `Missing artwork at ${size}`);
            assert.equal(new Set(widths).size, 1, `Images and icons differ at ${size}: ${widths}`);
            sizes[size] = widths[0];
        }
        assert.ok(sizes.xxs < sizes.default && sizes.default < sizes.xl, `Artwork ignored the button size: ${JSON.stringify(sizes)}`);
    });
    await test('choice and multi-choice visual selection follows native values and reset', async (page) => {
        await radio(page, 'choice', 'Beta');
        await page.locator('#multi').getByRole('checkbox', { name: 'Beta', exact: true }).press('Space');
        assert.deepEqual(await page.locator('#choice .is-selected input').evaluateAll((nodes) => nodes.map((node) => node.value)), ['base64:YmV0YSAmICJxdW90ZWQi']);
        assert.equal(await page.locator('#multi .is-selected').count(), 2);
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        assert.deepEqual(await page.locator('#choice .is-selected input').evaluateAll((nodes) => nodes.map((node) => node.value)), ['base64:YWxwaGE=']);
        assert.equal(await page.locator('#multi .is-selected').count(), 1);
    });
    await test('collapsed Matrix block previews read option labels', async (page) => {
        // Matches Craft's MatrixInput.previewHtml(), which reads `.label` text and the `for` label of each checked input.
        const preview = (id) => page.locator(`#${id}`).evaluate((field) => [...field.querySelectorAll('select, input:not([type=hidden]), textarea, .label')].map((node) => {
            if (node.matches('.label')) return node.textContent;
            if (!node.checked) return '';
            const labels = [...document.querySelectorAll(`label[for="${node.id}"]`)];
            return labels.length ? labels.map((label) => label.textContent).join('') : node.value;
        }).map((text) => text.trim()).filter(Boolean).join(', '));
        for (const [id, text] of Object.entries({ choice: 'Alpha', multi: 'Alpha', dropdown: 'Alpha', width: '50%', position: 'Center', 'static-choice': 'Alpha', static: 'Alpha' })) {
            assert.equal(await preview(id), text, `Wrong preview for ${id}`);
        }
        await radio(page, 'choice', 'Beta');
        await page.locator('#multi').getByRole('checkbox', { name: 'Beta', exact: true }).press('Space');
        await select(page, 'dropdown', 'Beta');
        assert.equal(await preview('choice'), 'Beta');
        assert.equal(await preview('multi'), 'Alpha, Beta');
        assert.equal(await preview('dropdown'), 'Beta', 'The Dropdown preview kept its old label');
        assert.equal(await page.locator('#fixture label[hidden]').evaluateAll((nodes) => nodes.filter((node) => node.getClientRects().length).length), 0, 'Preview labels are visible');
    });
    await test('native submissions for persistence: selected, cleared and reset', async (page) => {
        await radio(page, 'choice', 'Beta');
        await page.locator('#multi').getByRole('checkbox', { name: 'Beta', exact: true }).press('Space');
        await select(page, 'dropdown', 'Beta');
        await radio(page, 'width', '75%');
        await radio(page, 'position', 'Bottom right');
        await radio(page, 'rating', '4 of 5');
        await submit(page, { choice: 'beta & "quoted"', multi: ['alpha', 'beta & "quoted"'], dropdown: 'beta & "quoted"', width: '75', position: 'bottom-right', rating: 4 }, 'selected');
        await select(page, 'dropdown', 'None');
        await page.locator('#rating').getByRole('button', { name: 'Clear selection', exact: true }).click();
        for (const label of ['Alpha', 'Beta']) await page.locator('#multi').getByRole('checkbox', { name: label, exact: true }).press('Space');
        for (const id of ['choice', 'width', 'position']) await page.locator(`#${id}`).getByRole('button', { name: 'Clear selection', exact: true }).click();
        await submit(page, { choice: null, multi: null, dropdown: null, width: null, position: null, rating: null }, 'cleared');
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        await submit(page, initial, 'reset');
    });
    await test('moving a dropdown to another form removes the old reset listener', async (page) => {
        await select(page, 'dropdown', 'Beta');
        await page.locator('#dropdown').evaluate((field) => {
            const form = document.createElement('form');
            form.id = 'second';
            const reset = document.createElement('button');
            reset.type = 'reset';
            reset.textContent = 'Reset second';
            document.body.append(form);
            form.append(field, reset);
        });
        await settle(page);
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        assert.equal(await page.locator('#dropdown [data-dropdown-value]').inputValue(), 'base64:YmV0YSAmICJxdW90ZWQi');
        await page.getByRole('button', { name: 'Reset second', exact: true }).click();
        await settle(page);
        assert.equal(await page.locator('#dropdown [data-dropdown-value]').inputValue(), 'base64:YWxwaGE=');
        assert.equal(await page.locator('#dropdown pk-select').evaluate((select) => select.value), 'base64:YWxwaGE=');
    });
    await test('Tiles and Cards never gain columns on a narrow screen', async (page) => {
        await page.goto(new URL('columns.html', url).href);
        const columns = () => page.locator('#columns fieldset').evaluateAll((nodes) => Object.fromEntries(nodes.map((node) => [node.id, getComputedStyle(node.querySelector('.buttonbox-visual')).gridTemplateColumns.split(' ').length])));
        assert.deepEqual(await columns(), { tile1: 1, tile2: 2, tile4: 4, card1: 1, card2: 2, card4: 4 });
        await page.setViewportSize({ width: 390, height: 800 });
        assert.deepEqual(await columns(), { tile1: 1, tile2: 2, tile4: 2, card1: 1, card2: 2, card4: 2 });
    });
    await test('read-only controls retain their display through reset and remount', async (page) => {
        const display = () => page.locator('[id^="static-"]').evaluateAll((fields) => fields.map((field) => ({
            id: field.id,
            selected: [...field.querySelectorAll('.is-selected input')].map((input) => input.value),
            label: field.querySelector('.buttonbox-width-field__value')?.textContent,
            disabled: [...field.querySelectorAll('input')].every((input) => input.disabled),
        })));
        const initialDisplay = await display();
        assert.equal(initialDisplay.length, 5);
        assert.ok(initialDisplay.every((field) => field.disabled));
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        assert.deepEqual(await display(), initialDisplay);
        await page.getByRole('button', { name: 'Remount', exact: true }).click();
        await page.getByRole('button', { name: 'Reset', exact: true }).click();
        await settle(page);
        assert.deepEqual(await display(), initialDisplay);
        assert.equal(await page.evaluate(() => [...new FormData(document.querySelector('#fixture')).keys()].some((key) => key.includes('static'))), false);
    });
    await test('legacy menus are named after the choice they show', async (page) => {
        await page.goto(new URL('legacy-menu.html', url).href);
        for (const [id, first, label] of [['legacyColours', 'Red & "1"', 'Blue'], ['legacyTextSize', 'Small & "1"', 'Large']]) {
            assert.equal(await page.locator(`#${id} .menubtn`).getAttribute('aria-label'), first, `${id} is not named after its stored choice`);
            const button = await page.evaluate((key) => {
                const field = new window.Craft.ButtonBoxFancyOptions(key);
                field.$menu = field.$elem.find('.menu');
                field.onMenuOptionSelect(field.$menu.find('a')[1]);
                return { text: field.$btn.text().trim(), name: field.$btn.attr('aria-label') };
            }, id);
            assert.deepEqual(button, { text: label, name: label }, `${id} kept its old name`);
        }
    });
    await test('legacy choices show keyboard focus', async (page) => {
        await page.goto(new URL('legacy-focus.html', url).href);
        await page.keyboard.press('Shift');
        const rings = (selector) => page.evaluate((query) => {
            document.querySelector(query).focus();
            return [...document.querySelectorAll('label, .buttonbox-stars__cancel')].filter((element) => getComputedStyle(element).boxShadow.includes('rgb(0, 100, 200)')).map((element) => element.querySelector('input')?.value ?? 'clear');
        }, selector);
        for (const id of ['focusButtons', 'focusWidth', 'focusStars']) {
            const inputs = page.locator(`#${id} label input`);
            const value = await inputs.nth(1).getAttribute('value');
            assert.deepEqual(await rings(`#${id} label:nth-of-type(2) input`), [value], `${id} does not show which choice has focus`);
        }
        assert.deepEqual(await rings('#focusStars > input'), ['clear'], 'Legacy Stars does not show focus on its empty choice');
    });
    await test('choices made before the script loads are drawn once it has', async (page) => {
        await page.route('**/dist/input*.js*', async (route) => {
            await page.waitForFunction(() => window.early);
            await route.continue();
        });
        await page.goto(url, { waitUntil: 'commit' });
        await page.waitForSelector('#rating .buttonbox-rating__option', { state: 'attached' });
        await page.evaluate(() => {
            const pick = (id, index) => { document.querySelectorAll(`#${id} input:is([type=radio], [type=checkbox])`)[index].checked = true; };
            pick('choice', 1); pick('multi', 1); pick('width', 0); pick('position', 0); pick('rating', 3);
            window.early = true;
        });
        await page.waitForFunction(() => window.Craft.ButtonBoxReady);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        for (const id of ['choice', 'multi', 'width', 'position', 'rating']) {
            const { held, drawn } = await page.locator(`#${id}`).evaluate((element) => {
                const values = (selector) => [...element.querySelectorAll(selector)].map((input) => input.value);
                return { held: values('input:checked'), drawn: values('.is-selected input') };
            });
            // A rating also draws every symbol below the one it holds.
            assert.deepEqual(id === 'rating' ? drawn.slice(-1) : drawn, held, `${id} draws a different choice from the one it holds`);
        }
        await page.goto(new URL('legacy-early.html', url).href);
        const active = await page.evaluate(() => {
            document.querySelectorAll('#legacyEarly input')[1].checked = true;
            new window.Craft.ButtonBoxButtons('legacyEarly');
            return [...document.querySelectorAll('#legacyEarly .active')].map((option) => option.textContent.trim());
        });
        assert.deepEqual(active, ['Two'], 'Legacy Buttons draws a different choice from the one it holds');
    });
    await test('an image gallery only blames the search when it has images', async (page) => {
        for (const [form, type] of [['visual', '[data-bb-key="visualType"]'], ['actions', '[data-action-key="visualType"]']]) {
            // No images, some images, and a request that fails.
            for (const items of [[], [{ value: 'cat.svg', label: 'Cat', url: '/pixel.svg' }], null]) {
                await page.goto(new URL('settings.html', url).href);
                await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
                await page.evaluate(({ form, type, items }) => {
                    Craft.sendActionRequest = async () => { if (!items) throw new Error('Offline'); return { data: { groups: [{ name: 'Images', items }] } }; };
                    const select = document.querySelector(`#settings-${form} pk-select${type}`);
                    select.value = 'image';
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                }, { form, type, items });
                const gallery = page.locator(`#settings-${form} pk-image-browser[mode="image"]`).first();
                await page.waitForFunction((element) => element.groups && !element.loading, await gallery.elementHandle());
                await gallery.locator('button').first().click();
                if (items?.length) await gallery.locator('.panel-input').fill('dog');
                const notice = gallery.locator('.notice');
                await notice.waitFor();
                const text = (await notice.textContent()).trim();
                assert.match(text, items?.length ? /match your search/ : /^No images available/, `${form}: wrong message`);
                assert.ok(await notice.evaluate((element) => element.scrollWidth <= element.clientWidth && getComputedStyle(element).whiteSpace === 'normal'), `${form}: the message is cut off`);
            }
        }
    });
    await test('an image chosen from Assets shows its picture and label', async (page) => {
        for (const [form, type, asset] of [['visual', '[data-bb-key="visualType"]', '[data-bb-asset-image]'], ['actions', '[data-action-key="visualType"]', '[data-action-asset-image]']]) {
            await page.goto(new URL('settings.html', url).href);
            await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
            const gallery = page.locator(`#settings-${form} pk-image-browser[mode="image"]`).first();
            const before = await page.evaluate(async ({ form, type, asset }) => {
                Craft.createElementSelectorModal = (elementType, settings) => { window.assetModal = settings; return { destroy() {} }; };
                Craft.sendActionRequest = async (method, action) => ({ data: action.endsWith('asset-image') ? { url: '/pixel.svg' } : { groups: [{ name: 'Images', items: [{ value: 'cat.svg', label: 'Cat', url: '/pixel.svg' }] }] } });
                const select = document.querySelector(`#settings-${form} pk-select${type}`);
                select.value = 'image';
                select.dispatchEvent(new Event('change', { bubbles: true }));
                document.querySelector(`#settings-${form} ${asset}`).click();
                await window.assetModal.onSelect([{ id: 1 }]);
                return document.querySelector(`#settings-${form} pk-editable-table`).rows[0].label;
            }, { form, type, asset });
            await page.waitForFunction((element) => element.groups?.length && !element.loading, await gallery.elementHandle());
            const shown = await gallery.locator('.trigger').evaluate((element) => ({ text: element.textContent.trim(), images: [...element.querySelectorAll('img')].map((image) => image.getAttribute('src')) }));
            assert.ok(before, `${form}: the row has no label`);
            assert.ok(shown.text.includes(before) && !shown.text.includes('/pixel.svg'), `${form}: shows "${shown.text}" instead of the label`);
            assert.deepEqual(shown.images, ['/pixel.svg'], `${form}: no picture`);
        }
    });
    await test('the options table leaves room for labels in narrow settings', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
        await page.evaluate(() => {
            const select = document.querySelector('#settings-visual pk-select[data-bb-key="visualType"]');
            select.value = 'image';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        const measure = async (width) => {
            await page.setViewportSize({ width, height: 900 });
            await settle(page);
            return page.evaluate(() => {
                const table = document.querySelector('#settings-visual pk-editable-table');
                const scroll = table.shadowRoot.querySelector('.et-scroll');
                const visual = table.shadowRoot.querySelector('tbody pk-select[data-bb-key="visualType"]') ?? document.querySelector('#settings-visual pk-select[data-bb-key="visualType"]');
                const controls = [...visual.closest('.buttonbox-option-visual').children].filter((control) => control.checkVisibility());
                return {
                    label: Math.round(table.shadowRoot.querySelector('tbody pk-input').getBoundingClientRect().width),
                    lines: new Set(controls.map((control) => Math.round(control.getBoundingClientRect().top / 20))).size,
                    overflow: scroll.scrollWidth - scroll.clientWidth,
                };
            });
        };
        const narrow = await measure(700);
        assert.ok(narrow.label >= 100 && narrow.overflow <= 0, `The label has ${narrow.label}px and the table scrolls by ${narrow.overflow}px`);
        const wide = await measure(1300);
        assert.equal(wide.lines, 1, 'The controls wrapped with room to spare');
        assert.ok(wide.label >= 100, `The label has ${wide.label}px`);
    });
    await test('an image chosen from Assets follows its renamed option', async (page) => {
        await page.goto(new URL('settings.html', url).href);
        await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
        const image = page.locator('#settings-visual pk-image-browser[mode="image"]').first();
        const label = page.locator('#settings-visual pk-editable-table tbody pk-input input').first();
        const before = await page.evaluate(async () => {
            Craft.createElementSelectorModal = (elementType, settings) => { window.assetModal = settings; return { destroy() {} }; };
            Craft.sendActionRequest = async (method, action) => ({ data: action.endsWith('asset-image') ? { url: 'data:image/gif;base64,R0lGODlhAQABAAAAACw=' } : { groups: [] } });
            const select = document.querySelector('#settings-visual pk-select[data-bb-key="visualType"]');
            select.value = 'image';
            select.dispatchEvent(new Event('change', { bubbles: true }));
            document.querySelector('#settings-visual [data-bb-asset-image]').click();
            await window.assetModal.onSelect([{ id: 1 }]);
            return document.querySelector('#settings-visual pk-editable-table').rows[0].label;
        });
        const shown = async () => { await settle(page); return (await image.locator('.trigger').textContent()).trim(); };
        assert.equal(await shown(), before);
        for (const [typed, expected] of [['Renamed', 'Renamed'], ['', 'Image']]) {
            await label.fill(typed);
            assert.equal(await shown(), expected, `the image menu is wrong after typing "${typed}"`);
        }
    });
    await test('rapid detach/reconnect and repeated classic loading do not multiply events', async (page) => {
        await page.locator('#dropdown buttonbox-dropdown').evaluate(async (element) => {
            const parent = element.parentElement;
            for (let index = 0; index < 8; index++) { element.remove(); parent.append(element); }
            for (let index = 0; index < 3; index++) {
                const script = document.createElement('script');
                script.src = '/dist/buttonbox.js';
                await new Promise((done, reject) => { script.onload = done; script.onerror = reject; document.head.append(script); });
            }
            window.events = [];
        });
        await settle(page);
        await select(page, 'dropdown', 'Beta');
        assert.deepEqual(await page.evaluate(() => window.events.map(([type]) => type)), ['input', 'change']);
        await page.locator('#dropdown').getByRole('button').click();
        assert.equal(await page.getByRole('option', { name: /^Disabled/ }).getAttribute('aria-disabled'), 'true');
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => document.querySelector('#dropdown pk-select').matches(':focus-within'));
    });
    await test('Action Links follow the Underline links preference', async (page) => {
        await page.goto(new URL('action-styles.html', url).href);
        await page.waitForFunction(() => document.querySelector('pk-button')?.shadowRoot?.querySelector('a[part~=base]'));
        const underlined = () => page.locator('pk-button').evaluateAll((nodes) => nodes.map((node) => getComputedStyle(node.shadowRoot.querySelector('a[part~=base]')).textDecorationLine));
        assert.deepEqual(new Set(await underlined()), new Set(['none']), 'Links are underlined without the preference');
        await page.evaluate(() => document.body.classList.add('underline-links'));
        const styles = await underlined();
        assert.ok(styles.length > 1 && styles.every((line) => line === 'underline'), `The preference did not underline every style: ${styles}`);
        const offsets = await page.locator('pk-button').evaluateAll((nodes) => nodes.map((node) => getComputedStyle(node.shadowRoot.querySelector('a[part~=base]')).textUnderlineOffset));
        assert.deepEqual(new Set(offsets), new Set(['auto']), 'An underline can be cut off on small buttons');
    });
    await test('custom colours stay readable where a field keeps its own background', async (page) => {
        await page.goto(new URL('colours.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        // The lowest contrast of any text under a selector, against every background painted behind it.
        const contrast = (selector) => page.evaluate((target) => {
            const context = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
            const paint = (colours) => {
                context.fillStyle = '#fff';
                context.fillRect(0, 0, 1, 1);
                for (const colour of colours) { context.fillStyle = colour; context.fillRect(0, 0, 1, 1); }
                return [...context.getImageData(0, 0, 1, 1).data].slice(0, 3);
            };
            const luminance = (rgb) => rgb.map((value) => value / 255).map((value) => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4)
                .reduce((sum, value, index) => sum + value * [.2126, .7152, .0722][index], 0);
            const ratios = [...document.querySelectorAll(target)].flatMap((root) => [root, ...root.querySelectorAll('*')])
                .filter((element) => element.checkVisibility() && [...element.childNodes].some((node) => node.nodeType === 3 && node.data.trim()))
                .map((element) => {
                    const behind = [];
                    for (let node = element; node; node = node.assignedSlot ?? node.parentElement ?? node.getRootNode().host) behind.unshift(getComputedStyle(node).backgroundColor);
                    const [light, dark] = [luminance(paint([...behind, getComputedStyle(element).color])), luminance(paint(behind))].sort((a, b) => b - a);
                    return (light + .05) / (dark + .05);
                });
            return ratios.length ? Math.min(...ratios) : 0;
        }, selector);
        const readable = async (name, selector) => assert.ok(await contrast(selector) >= 4.5, `${name} can't be read (${(await contrast(selector)).toFixed(2)}:1)`);
        const unreadable = [];
        const check = (...args) => readable(...args).catch((error) => unreadable.push(error.message));
        for (const presentation of ['Buttons', 'Segmented', 'Chip', 'List', 'Tile', 'Card', 'Swatch', 'Generated', 'Selection']) {
            await check(`The unavailable choice in ${presentation}`, `#colourRemoved${presentation} .is-invalid .buttonbox-visual__control`);
        }
        await check('The chosen width', '#colourWidth .is-selected .buttonbox-width-field__label');
        for (const id of ['colourWidthBeside', 'colourWidthSample']) await check(`The label beside ${id}`, `#${id} .buttonbox-width-field__value`);
        await check('The labels below a width bar', '#colourWidthBelow .buttonbox-width-field__label');
        await check('The label beside a visual width', '#colourVisualWidth .buttonbox-width-choice__value');
        // Without a Background, a Text colour is chosen for the page these labels sit on.
        assert.equal(await page.locator('#colourWidthPage .buttonbox-width-field__value').evaluate((label) => getComputedStyle(label).color), 'rgb(185, 28, 28)');
        for (const id of ['colourMenu', 'colourMenuSelection']) {
            await page.locator(`#${id}`).getByRole('button').click();
            await page.getByRole('option', { name: 'Body' }).filter({ visible: true }).waitFor();
            await settle(page);
            await check(`An option in the ${id} menu`, '.buttonbox-dropdown__option');
            const [tick, label] = await page.locator(`#${id} .buttonbox-dropdown__option[selected]`).evaluate((option) => ['check', 'option'].map((part) => getComputedStyle(option.shadowRoot.querySelector(`[part="${part}"]`)).color));
            if (tick !== label) unreadable.push(`The tick in the ${id} menu doesn't match its label (${tick} and ${label})`);
            await page.keyboard.press('Escape');
            await page.waitForFunction((target) => ![...document.querySelectorAll(target)].some((option) => option.checkVisibility()), '.buttonbox-dropdown__option');
        }
        assert.deepEqual(unreadable, []);
    });
    await test('typography samples stay on one line inside filled choices', async (page) => {
        // Craft sets a fixed line height on the page, whatever the size of the sample.
        await page.addStyleTag({ content: 'body { line-height: 20px; }' });
        for (const size of [28, 64]) {
            const sample = await page.locator('#choice .buttonbox-visual__surface--text').evaluate((element, pixels) => {
                element.style.setProperty('--buttonbox-visual-font-size', `${pixels}px`);
                const range = document.createRange();
                range.selectNodeContents(element);
                const box = element.getBoundingClientRect();
                const control = element.closest('.buttonbox-visual__control').getBoundingClientRect();
                return { lines: new Set([...range.getClientRects()].map((rect) => rect.top)).size, holdsText: box.height >= pixels, inside: box.top >= control.top && box.bottom <= control.bottom };
            }, size);
            assert.deepEqual(sample, { lines: 1, holdsText: true, inside: true }, `${size}px sample`);
        }
    });
    await test('chosen filled options keep a readable label and a visible width sample', async (page) => {
        await page.goto(new URL('chosen.html', url).href);
        const fields = await page.locator('#chosen fieldset').evaluateAll((elements) => elements.map((field) => {
            const colour = (selector, property) => getComputedStyle(field.querySelector(selector))[property];
            const samples = [...field.querySelectorAll('.buttonbox-visual__geometry--width')];
            return {
                id: field.id,
                label: colour('.is-selected .buttonbox-visual__label', 'color'),
                background: colour('.is-selected .buttonbox-visual__control', 'backgroundColor'),
                hiddenSamples: samples.filter((sample) => getComputedStyle(sample).backgroundColor === getComputedStyle(sample.firstElementChild).backgroundColor).length,
                samples: samples.length,
            };
        }));
        assert.equal(fields.length, 12);
        // A Selection colour tints the option, so it keeps the field's own text colour.
        assert.deepEqual(fields, fields.map(({ id, background }) => id.endsWith('Selection')
            ? { id, label: 'rgb(30, 58, 138)', background, hiddenSamples: 0, samples: 2 }
            : { id, label: 'rgb(255, 255, 255)', background: 'rgb(96, 109, 123)', hiddenSamples: 0, samples: 2 }));
    });
    await test('dropdown icons follow the text colour in the control and its menu', async (page) => {
        await page.goto(new URL('icons.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        await page.waitForFunction(() => [...document.querySelectorAll('#icons pk-select')].every((select) => select.shadowRoot?.querySelector('.trigger-start svg')));
        const icons = await page.locator('#icons pk-select').evaluateAll((selects) => selects.map((select) => [select.shadowRoot.querySelector('.trigger-start svg'), ...select.querySelectorAll('.buttonbox-dropdown__option svg')].map((svg) => {
            const { fill } = getComputedStyle(svg.querySelector('path, rect'));
            return { fill, matches: fill === getComputedStyle(svg).color };
        })));
        assert.deepEqual(icons.map((group) => group.map((icon) => icon.matches)), [[true, true, true], [true, true, true]], JSON.stringify(icons));
        assert.equal(icons[1][0].fill, 'rgb(29, 78, 216)');
    });
    await test('checkmarks stay clear of the label on options without a visual', async (page) => {
        await page.goto(new URL('checks.html', url).href);
        const covered = await page.locator('#checks fieldset').evaluateAll((fields) => fields.filter((field) => {
            const option = field.querySelector('.is-selected');
            const check = option.querySelector('.buttonbox-visual__check').getBoundingClientRect();
            const range = document.createRange();
            range.selectNodeContents(option.querySelector('.buttonbox-visual__copy'));
            return [...range.getClientRects()].some((line) => line.right > check.left && line.left < check.right && line.bottom > check.top && line.top < check.bottom);
        }).map((field) => field.id));
        assert.deepEqual(covered, []);
        // Preset previews hide the checkmark, so the label can use the room.
        const padding = await page.locator('#swatchCheck').evaluate((field) => {
            field.classList.add('buttonbox-preset-card__preview');
            return getComputedStyle(field.querySelector('.buttonbox-visual__check + .buttonbox-visual__copy')).paddingInlineStart;
        });
        assert.equal(padding, '0px');
    });
    await test('foreground and background samples show both colours', async (page) => {
        await page.goto(new URL('rings.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        await page.waitForFunction(() => [...document.querySelectorAll('#rings pk-select')].every((select) => select.shadowRoot?.querySelector('.trigger-start [style*="inset"]')));
        const samples = await page.locator('#rings fieldset').evaluateAll((fields) => fields.map((field) => {
            // A Dropdown draws a copy of the chosen option's sample in its closed control.
            const sample = field.querySelector('pk-select')?.shadowRoot.querySelector('.trigger-start [style*="inset"]') ?? field.querySelector('[style*="inset"]');
            const ring = Number.parseFloat(getComputedStyle(sample).boxShadow.match(/([\d.]+)px inset/)[1]);
            return { id: field.id, ring, foreground: Math.min(sample.clientWidth, sample.clientHeight) - ring * 2 };
        }));
        assert.equal(samples.length, 36);
        assert.deepEqual(samples.filter(({ foreground }) => foreground < 5), []);
        // Samples with room for it keep the wider ring.
        assert.deepEqual(samples.filter(({ id, ring }) => /^(list|tile|card|swatch|generated)/.test(id) && ring !== 7), []);
    });
    await test('links line up with the buttons beside them', async (page) => {
        await page.goto(new URL('links.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        await settle(page);
        const rows = await page.locator('#links fieldset').evaluateAll((fields) => fields.map((field) => {
            const middles = [...field.querySelectorAll('.buttonbox-action-links__actions > *')].map((action) => {
                const range = document.createRange();
                range.selectNodeContents(action);
                const text = range.getBoundingClientRect();
                return (text.top + text.bottom) / 2;
            });
            return { id: field.id, count: middles.length, apart: Math.max(...middles) - Math.min(...middles) };
        }));
        assert.deepEqual(rows.map(({ count }) => count), [3, 3, 3]);
        assert.deepEqual(rows.filter(({ apart }) => apart > 1.5), []);
    });
    await test('outline icons stay outlines, and solid icons follow the text colour', async (page) => {
        await page.goto(new URL('outline.html', url).href);
        const wrong = await page.locator('#outline fieldset').evaluateAll((fields) => fields.filter((field) => {
            const [outline, solid] = [...field.querySelectorAll('.buttonbox-visual__icon svg')].map((svg) => getComputedStyle(svg));
            return outline.fill !== 'none' || outline.stroke !== outline.color || solid.fill !== solid.color;
        }).map((field) => field.id));
        assert.equal(await page.locator('#outline fieldset').count(), 8);
        assert.deepEqual(wrong, []);
    });
    await test('arrow keys reach every enabled position when disabled ones cut them off', async (page) => {
        await page.goto(new URL('corners.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        const checked = () => page.locator('#corners input:checked').evaluate((input) => atob(input.value.replace('base64:', '')));
        await page.locator('#corners input:checked').focus();
        const visited = [await checked()];
        for (const key of ['ArrowRight', 'ArrowRight', 'ArrowRight', 'ArrowRight', 'ArrowRight', 'ArrowLeft', 'ArrowLeft', 'ArrowUp', 'ArrowLeft', 'ArrowDown']) {
            await page.keyboard.press(key);
            visited.push(await checked());
        }
        assert.deepEqual(visited, ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right', 'bottom-right', 'bottom-left', 'center', 'center', 'top-right', 'bottom-right']);
    });
    await test('a saved custom angle can be retyped', async (page) => {
        await page.goto(new URL('angle.html', url).href);
        await page.waitForFunction(() => $('#angle .buttonbox-visual-settings').data('buttonboxSettings'));
        const angle = () => page.evaluate(() => String($('#angle .buttonbox-visual-settings').data('buttonboxSettings').readRows()[0].surfaceAngle));
        const direction = page.locator('[data-bb-direction]');
        const box = page.locator('[data-bb-custom-angle] input');
        assert.equal(await angle(), '30');
        await page.getByRole('button', { name: 'Actions for Split', exact: true }).click();
        await page.getByText('Edit option…', { exact: true }).click();
        // The dialog takes focus just after it opens.
        await page.locator('pk-dialog.buttonbox-option-dialog dialog:focus').waitFor();
        await box.press('End');
        for (const key of ['Backspace', 'Backspace', '9', '0', '0']) {
            await page.keyboard.press(key);
            assert.ok(await box.isVisible(), `${key} closed the angle box at "${await angle()}"`);
        }
        assert.equal(await angle(), '900');
        await page.keyboard.press('Backspace');
        assert.deepEqual([await angle(), await direction.evaluate((select) => select.value)], ['90', 'custom']);
        // Choosing a named direction still closes the box.
        await direction.getByRole('button').click();
        await page.getByRole('option', { name: 'Down right', exact: true }).click();
        assert.equal(await angle(), '135');
        assert.ok(await box.isHidden(), 'A named direction kept the angle box open');
    });
    await test('widths stay still as the label follows the pointer in a narrow column', async (page) => {
        await page.goto(new URL('narrow.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        for (const id of ['narrowBar', 'narrowWorded', 'narrowSamples']) {
            const options = page.locator(`#${id} .buttonbox-width-field__option`);
            const boxes = () => options.evaluateAll((nodes) => nodes.map((node) => { const { x, y, width } = node.getBoundingClientRect(); return [x, y, width]; }));
            await page.mouse.move(0, 0);
            const rest = await boxes();
            assert.ok(rest.every(([,, width]) => width > 35), `${id} is too small to use: ${JSON.stringify(rest)}`);
            for (let index = 0; index < rest.length; index++) {
                const [x, y, width] = rest[index];
                await page.mouse.move(x + width - 2, y + 10);
                assert.equal(await page.locator(`#${id} .buttonbox-width-field__value`).textContent(), await options.nth(index).locator('input').getAttribute('aria-label'));
                assert.deepEqual(await boxes(), rest, `${id} moved under the pointer`);
                await page.mouse.down();
                await page.mouse.up();
                assert.ok(await options.nth(index).locator('input').isChecked(), `A click on ${id} missed option ${index + 1}`);
                assert.deepEqual(await boxes(), rest, `${id} moved after a click`);
            }
        }
    });
    await test('a required Position can be replaced by keyboard after its stored position is disabled', async (page) => {
        await page.goto(new URL('stored.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        const value = (id) => page.evaluate((form) => atob(new FormData(document.getElementById(form)).getAll(form).at(-1).replace('base64:', '')), id);
        const active = () => page.evaluate(() => { const { value: position, disabled } = document.activeElement; return position && !disabled ? atob(position.replace('base64:', '')) : ''; });
        assert.deepEqual([await value('storedRequired'), await value('storedOptional')], ['center', 'center']);
        assert.equal(await page.locator('#storedRequired .is-selected.is-disabled').count(), 1, 'The stored position is no longer marked');
        // Safari's own shortcut for reaching every control.
        const tab = engine === 'webkit' ? 'Alt+Tab' : 'Tab';
        await page.locator('#storedRequired button').focus();
        for (let presses = 0; presses < 3 && !await active(); presses++) await page.keyboard.press(tab);
        assert.equal(await active(), 'top-left', 'Tab did not reach an enabled position');
        await page.keyboard.press('ArrowRight');
        assert.equal(await value('storedRequired'), 'top-center');
        assert.ok(await page.locator('#storedRequired [data-position-invalid]').isHidden());
        // An optional field can still be cleared from the disabled position.
        await page.locator('#storedOptional label.is-disabled').press('Delete');
        assert.equal(await value('storedOptional'), '');
    });
    await test('Tiles and Cards use fewer columns where labels would not fit', async (page) => {
        await page.goto(new URL('tiles.html', url).href);
        const at = (width) => page.locator('#tiles > div').evaluateAll((fields, size) => Object.fromEntries(fields.map((field) => {
            field.style.width = `${size}px`;
            const grid = field.querySelector('.buttonbox-visual');
            // The longest piece of each label that stays on one line.
            const pieces = [...grid.querySelectorAll('.buttonbox-visual__label')].map((label) => {
                const { firstChild: text } = label;
                const lines = {};
                for (let index = 0; index < text.length; index++) {
                    const range = document.createRange();
                    range.setStart(text, index);
                    range.setEnd(text, index + 1);
                    const top = Math.round(range.getBoundingClientRect().top);
                    lines[top] = (lines[top] ?? 0) + 1;
                }
                return Math.max(...Object.values(lines));
            });
            return [field.id, { columns: getComputedStyle(grid).gridTemplateColumns.split(' ').length, shortest: Math.min(...pieces) }];
        })), width);
        // Where there's room, the configured columns are used, whatever the fraction of a pixel.
        for (const width of [760, 760.3, 773.7, 801.1]) {
            for (const [id, { columns }] of Object.entries(await at(width))) assert.equal(columns, id === 'unlabelled' ? 4 : Number(id.slice(-1)), `${id} at ${width}px`);
        }
        for (const width of [660, 525, 433, 393, 348, 270, 200]) {
            for (const [id, { columns, shortest }] of Object.entries(await at(width))) {
                if (id === 'unlabelled') assert.equal(columns, 4, 'Options without labels lost a column');
                else assert.ok(shortest > 3 && columns <= Number(id.slice(-1)), `${id} at ${width}px has ${columns} columns, and a label with ${shortest} letters a line`);
            }
        }
        assert.equal((await at(393)).imageTile3.columns, 2);
        assert.equal(await page.locator('#inlineTiles .buttonbox-visual').evaluate((grid) => getComputedStyle(grid).gridTemplateColumns.split(' ').length), 3, 'Inline editing lost columns');
        // A small window keeps its limit of two columns.
        await page.setViewportSize({ width: 390, height: 800 });
        for (const [id, { columns, shortest }] of Object.entries(await at(360))) {
            assert.equal(columns, id.endsWith('1') ? 1 : 2, `${id} has ${columns} columns in a small window`);
            assert.ok(id === 'unlabelled' || shortest > 5, `${id} has a label with ${shortest} letters a line in a small window`);
        }
    });
    await test('options stay still when the clear button appears beside them', async (page) => {
        await page.goto(new URL('beside.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        const fields = page.locator('#beside > div');
        const moved = await fields.evaluateAll((nodes) => nodes.flatMap((field) => {
            const inputs = [...field.querySelectorAll('input[type="radio"]')];
            const clear = field.querySelector('[data-bb-clear]');
            const shown = () => getComputedStyle(clear).visibility === 'visible' && clear.getClientRects().length > 0;
            const boxes = () => JSON.stringify([...inputs.map((input) => input.closest('label')), field].map((node) => { const { x, y, width, height } = node.getBoundingClientRect(); return [x, y - field.getBoundingClientRect().y, width, height].map(Math.round); }));
            for (let width = 160; width <= 600; width += 5) {
                field.style.width = `${width}px`;
                const empty = boxes();
                if (shown()) return [`${field.id}: the button shows without a selection`];
                inputs[1].click();
                const chosen = boxes();
                if (!shown()) return [`${field.id}: the button doesn't show with a selection`];
                clear.click();
                if (chosen !== empty || boxes() !== empty) return [`${field.id} at ${width}px`];
            }
            return [];
        }));
        assert.deepEqual(moved, []);
        // Until it shows, the button can't be reached.
        await page.locator('#buttonsShort input').first().focus();
        await page.keyboard.press(engine === 'webkit' ? 'Alt+Tab' : 'Tab');
        assert.ok(await page.evaluate(() => !document.activeElement.matches('[data-bb-clear]')), 'Tab reached the hidden button');
        assert.equal(await page.locator('#buttonsShort').getByRole('button', { name: 'Clear selection' }).count(), 0);
    });
    await test('keyboard shortcuts leave choices alone and stay with the browser', async (page) => {
        const read = (id) => page.evaluate((field) => document.querySelector(`#${field} input:checked`)?.value ?? '', id);
        // Whether the page left the key to the browser. Sent as events, because browsers act on the real shortcuts.
        const press = (selector, key, modifier = {}) => page.locator(selector).evaluate((node, init) => node.dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, cancelable: true, ...init })), { key, ...modifier });
        const modifiers = [{ altKey: true }, { ctrlKey: true }, { metaKey: true }];
        for (const id of ['choice', 'width', 'position', 'rating']) {
            const before = await read(id);
            assert.ok(before, `${id} starts empty`);
            const keys = [' ', 'Delete', 'Backspace', ...(id === 'position' ? ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'] : [])];
            for (const key of keys) for (const modifier of modifiers) {
                const pressed = `${JSON.stringify(modifier)} with "${key}" on ${id}`;
                assert.ok(await press(`#${id} input:checked`, key, modifier), `${pressed} was cancelled`);
                assert.equal(await read(id), before, `${pressed} changed the choice`);
            }
        }
        // Shift isn't a shortcut on its own, and plain keys still work.
        const before = await read('position');
        assert.equal(await press('#position input:checked', 'ArrowLeft', { shiftKey: true }), false);
        assert.notEqual(await read('position'), before);
        assert.equal(await press('#position input:checked', 'Delete'), false);
        assert.equal(await read('position'), '');
        // The label of an unavailable stored position follows the same rule.
        await page.goto(new URL('unavailable.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        for (const modifier of modifiers) assert.ok(await press('#disabledPosition label.is-disabled', 'Delete', modifier));
        assert.notEqual(await read('disabledPosition'), '');
        assert.equal(await press('#disabledPosition label.is-disabled', 'Delete'), false);
        assert.equal(await read('disabledPosition'), '');
    });
    await test('long links stay inside their field', async (page) => {
        await page.goto(new URL('longLinks.html', url).href);
        await page.evaluate(() => window.Craft.ButtonBoxReady);
        // A 25% column, with a button after it that has none of the plugin's styles.
        await page.locator('#longLinks fieldset').evaluateAll((fields) => fields.forEach((field) => {
            field.style.cssText = 'min-inline-size: 0; inline-size: 268px; margin: 0 300px; padding: 0; border: 0;';
            const plain = field.querySelector('pk-button:last-of-type').cloneNode(true);
            field.after(plain);
        }));
        await settle(page);
        const fields = await page.locator('#longLinks fieldset').evaluateAll((all) => all.map((field) => {
            const room = field.getBoundingClientRect();
            const bases = [...field.querySelectorAll('pk-button'), field.nextElementSibling].map((button) => button.shadowRoot.querySelector('[part~=base]'));
            const boxes = bases.map((base) => base.getBoundingClientRect());
            const [short, plain] = boxes.slice(-2);
            return {
                id: field.id,
                count: bases.length,
                outside: boxes.slice(0, -1).filter((box) => box.left < room.left - 1 || box.right > room.right + 1).length,
                cut: bases.filter((base) => base.scrollWidth > base.clientWidth + 1 || base.scrollHeight > base.clientHeight + 1).length,
                shortLinkChanged: Math.abs(short.height - plain.height) > .1 || Math.abs(short.width - plain.width) > .1,
            };
        }));
        assert.equal(fields.length, 18);
        assert.deepEqual(fields.filter(({ count, outside, cut, shortLinkChanged }) => count !== 4 || outside || cut || shortLinkChanged), []);
    });
    await test('option and action dialogs are titled with the whole label', async (page) => {
        for (const [form, item, title] of [['visual', 'Edit option…', 'Edit option: $$'], ['actions', 'Edit action…', 'Edit action: $$']]) {
            await page.goto(new URL('settings.html', url).href);
            await page.waitForFunction(() => document.querySelectorAll('[data-bb-kit-values]').length === 5);
            // The fixture's Craft.t() ignores parameters.
            await page.evaluate(() => { Craft.t = (category, message, params = {}) => message.replace(/\{(\w+)\}/g, (match, name) => params[name] ?? match); });
            const settings = page.locator(`#settings-${form}`);
            await settings.locator('tbody tr[data-row-id] pk-input input').first().fill('$$');
            await settings.getByRole('button', { name: 'Actions for $$', exact: true }).click();
            await page.getByRole('menuitem', { name: item }).filter({ visible: true }).click();
            const dialog = page.locator('pk-dialog.buttonbox-option-dialog[open]');
            await dialog.waitFor({ state: 'attached' });
            assert.equal(await dialog.evaluate((node) => node.label), title);
        }
    });
    await test('preset previews show every option', async (page) => {
        await page.goto(new URL('presetCards.html', url).href);
        await settle(page);
        const cards = await page.locator('.buttonbox-preset-card').evaluateAll((all) => all.map((card) => {
            const room = card.querySelector('.buttonbox-preset-card__preview').getBoundingClientRect();
            const labels = [...card.querySelectorAll('.buttonbox-visual__label')];
            const range = document.createRange();
            return {
                id: card.id,
                options: labels.length,
                outside: labels.filter((label) => {
                    const box = label.closest('.buttonbox-visual__option').getBoundingClientRect();
                    // The outline may touch the edge.
                    return box.left < room.left - 3 || box.right > room.right + 3 || box.top < room.top - 3 || box.bottom > room.bottom + 3;
                }).length,
                // Short words fit on two lines, even in a narrow Tile.
                shattered: labels.filter((label) => {
                    range.selectNodeContents(label);
                    return new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size > 2;
                }).length,
            };
        }));
        assert.deepEqual(cards.map(({ options }) => options), [7, 8, 8, 8, 3, 6]);
        assert.deepEqual(cards.filter(({ outside, shattered }) => outside || shattered), []);
    });
    await test('legacy Stars and Width inputs show their selection without re-firing the window load event', async (page) => {
        await page.goto(new URL('legacy.html', url).href);
        // Each input used to trigger the window's load event, re-running every load handler once per input.
        assert.equal(await page.evaluate(() => window.legacyLoadRunsAtInit), 0, 'Creating legacy inputs fired the window load event');
        assert.ok(await page.evaluate(() => window.legacyLoadRuns) <= 1, 'A window load handler ran once per legacy input');
        for (const [handle, checked] of [['stars1', 2], ['stars2', 3], ['width1', 1], ['width2', 2]]) {
            const state = await page.locator(`#fields-${handle} label`).evaluateAll((labels) => ({
                checked: labels.findIndex((label) => label.querySelector('input:checked')),
                active: labels.map((label) => label.classList.contains('active')),
            }));
            assert.equal(state.checked, checked, `${handle} rendered the wrong selection`);
            assert.deepEqual(state.active, state.active.map((_, index) => index <= checked), `${handle} does not show its selection`);
        }
    });
    await browser.close();
}
if (output) writeFileSync(output, JSON.stringify(submissions, null, 2) + '\n');
console.log(`${passes} cases passed; ${failures} failed.`);
process.exitCode = failures ? 1 : 0;
