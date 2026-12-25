import assert from 'node:assert/strict';
import { showDialog, watchTableMenus } from '../src/web/assets/cp/src/dialog-layer.js';

// A Garnish layer stack like Craft's: a base layer that can't be removed, `removeLayer(container)` removes that
// container's layer if it has one, and `removeLayer()` pops whatever is on top.
const slideout = { name: 'slideout' };
const stack = [{ container: null, shortcuts: [] }, { container: slideout, shortcuts: [] }];
const layers = () => stack.slice(2).map((layer) => layer.container);
const top = () => stack.at(-1);
globalThis.Garnish = {
    ESC_KEY: 27,
    S_KEY: 83,
    uiLayerManager: {
        addLayer: (container, options) => stack.push({ container, options, shortcuts: [] }),
        removeLayer: (container) => {
            if (!container) return stack.pop();
            const index = stack.findIndex((layer) => layer.container === container);
            if (index > 0) stack.splice(index, 1);
        },
        registerShortcut: (key, callback) => top().shortcuts.push({ key, callback }),
    },
};
const tick = () => new Promise((resolve) => setTimeout(resolve));
const event = (type, target) => {
    const created = new Event(type);
    created.composedPath = () => [target];
    return created;
};

class FakeDialog extends EventTarget {
    isConnected = true;
    open = false;
    dialogElement = { open: false };
    cancelShow = false;

    async show() {
        if (this.cancelShow) return;
        this.open = this.dialogElement.open = true;
    }

    async hide() {
        this.open = this.dialogElement.open = false;
        this.dispatchEvent(event('pk-hide', this));
        this.dispatchEvent(event('pk-after-hide', this));
    }
}

// An open dialog gets its own Craft layer above the slideout, with an Escape shortcut that leaves closing to the dialog.
const dialog = new FakeDialog();
await showDialog(dialog);
assert.deepEqual(layers(), [dialog]);
assert.equal(top().options, undefined);
assert.equal(top().shortcuts.length, 2);
assert.equal(top().shortcuts[0].key, Garnish.ESC_KEY);
assert.equal(top().shortcuts[0].callback(), undefined);

// Ctrl/Cmd+S is held on the dialog's layer too, so it neither saves the screen behind nor reaches the browser.
assert.deepEqual(top().shortcuts[1].key, { keyCode: Garnish.S_KEY, ctrl: true });
assert.equal(top().shortcuts[1].callback(), undefined);

// Showing an open dialog again doesn't stack another layer.
await showDialog(dialog);
assert.equal(layers().length, 1);

// A nested overlay's `pk-after-hide` bubbling through the dialog leaves the dialog's layer alone.
dialog.dispatchEvent(event('pk-after-hide', { name: 'select inside the dialog' }));
assert.deepEqual(layers(), [dialog]);

// Closing the dialog, however it closes, removes its layer and only its layer, and it can be opened again.
await dialog.hide();
await tick();
assert.deepEqual(layers(), []);
assert.equal(top().container, slideout);
await showDialog(dialog);
assert.deepEqual(layers(), [dialog]);
await dialog.hide();
assert.deepEqual(layers(), []);

// A show that doesn't open the dialog leaves no layer behind.
const cancelled = new FakeDialog();
cancelled.cancelShow = true;
await showDialog(cancelled);
assert.deepEqual(layers(), []);

// A row menu opened from a Button Box table gets the same layer. Plugin Kit opens it inside the table's shadow root,
// so the event's path names the menu and its table, and its `pk-show` can't be cancelled.
const root = new EventTarget();
watchTableMenus(root);
const table = { matches: (selector) => selector.includes('pk-editable-table[data-bb-table]') };
const otherTable = { matches: () => false };
const showFrom = (overlay, path) => {
    const shown = new Event('pk-show', { bubbles: true, composed: true });
    shown.composedPath = () => path;
    overlay.open = true;
    root.dispatchEvent(shown);
};
const menu = new EventTarget();
menu.localName = 'pk-dropdown-menu';
showFrom(menu, [menu, table, root]);
assert.deepEqual(layers(), [menu]);
showFrom(menu, [menu, table, root]);
assert.equal(layers().length, 1);

// The menu's layer goes as soon as it starts hiding, not after its animation.
menu.open = false;
menu.dispatchEvent(event('pk-hide', menu));
await tick();
assert.deepEqual(layers(), []);
menu.dispatchEvent(event('pk-after-hide', menu));
assert.deepEqual(layers(), []);

// So a click that closes the menu and the slideout together pops the slideout's layer, not the menu's.
showFrom(menu, [menu, table, root]);
menu.open = false;
menu.dispatchEvent(event('pk-hide', menu));
await tick();
const popped = Garnish.uiLayerManager.removeLayer();
assert.equal(popped.container, slideout);
menu.dispatchEvent(event('pk-after-hide', menu));
assert.equal(stack.length, 1);
stack.push({ container: slideout, shortcuts: [] });

// A cancelled hide keeps the menu open, so it keeps its layer until it does close.
showFrom(menu, [menu, table, root]);
menu.dispatchEvent(event('pk-hide', menu));
await tick();
assert.deepEqual(layers(), [menu]);
menu.open = false;
menu.dispatchEvent(event('pk-after-hide', menu));
assert.deepEqual(layers(), []);

// Menus outside Button Box tables, and other overlays, are left to their owners.
showFrom(menu, [menu, otherTable, root]);
const select = new EventTarget();
select.localName = 'pk-select';
showFrom(select, [select, table, root]);
assert.deepEqual(layers(), []);

// Disconnected dialogs are left alone, and pages without Garnish still show the dialog.
const detached = new FakeDialog();
detached.isConnected = false;
await showDialog(detached);
assert.equal(detached.open, false);
delete globalThis.Garnish;
const plain = new FakeDialog();
await showDialog(plain);
assert.equal(plain.open, true);

console.log('Dialog layer checks passed.');
