/**
 * Craft runs Escape for its top UI layer from `body`, before Plugin Kit's dialogs and menus see it on `document`. When
 * field settings are open in a slideout, that layer belongs to the slideout, so Escape closed it along with the dialog
 * or menu, or asked to discard unsaved changes. Give an open dialog or table row menu its own layer whose Escape does
 * nothing, and leave closing to Plugin Kit, as on a full page. Ctrl/Cmd+S also does nothing while one is open: passing
 * it down would save and close the slideout behind it, and leaving it unhandled opens the browser's Save Page dialog.
 * The layer is removed once the dialog or menu has closed, however it was closed.
 *
 * This works around Plugin Kit's `pk-dialog` and `pk-dropdown-menu` not registering a Craft UI layer. Check it again,
 * or remove it, when a Plugin Kit update changes how they handle Escape.
 */
const BUTTONBOX_TABLES = [
    'pk-editable-table[data-bb-table]',
    'pk-editable-table[data-bb-appearance-table]',
    'pk-editable-table[data-actions-table]',
    'pk-editable-table[data-actions-appearance]',
].join(', ');

const addCraftLayer = (element, { releaseOnHide = false } = {}) => {
    const manager = typeof Garnish === 'undefined' ? null : Garnish.uiLayerManager;

    if (!manager || element.buttonboxUiLayer) return null;

    manager.addLayer(element);
    manager.registerShortcut(Garnish.ESC_KEY, () => {});
    manager.registerShortcut({ keyCode: Garnish.S_KEY, ctrl: true }, () => {});
    element.buttonboxUiLayer = true;

    const ownEvent = (event) => event.composedPath()[0] === element;

    const onAfterHide = (event) => {
        if (ownEvent(event)) removeLayer();
    };

    // A menu closed by a click elsewhere is still animating when that click lands. If the click closes the slideout,
    // Craft removes the top layer, so the menu's layer has to be gone by then, as Craft's own menus do. A cancelled hide
    // leaves the menu open, so check once the event has been handled.
    const onHide = (event) => {
        if (ownEvent(event)) queueMicrotask(() => !element.open && removeLayer());
    };

    const removeLayer = () => {
        if (!element.buttonboxUiLayer) return;
        element.buttonboxUiLayer = false;
        element.removeEventListener('pk-hide', onHide);
        element.removeEventListener('pk-after-hide', onAfterHide);
        manager.removeLayer(element);
    };

    if (releaseOnHide) element.addEventListener('pk-hide', onHide);
    element.addEventListener('pk-after-hide', onAfterHide);

    return removeLayer;
};

export const showDialog = async (dialog) => {
    if (!dialog.isConnected || dialog.open) return;

    const removeLayer = addCraftLayer(dialog);

    await dialog.show();

    // A cancelled or interrupted show leaves the dialog closed without a later `pk-after-hide`.
    if (removeLayer && !dialog.open && !dialog.dialogElement?.open) removeLayer();
};

// Row menus belong to Plugin Kit's editable tables, which open them inside their own shadow roots.
export const watchTableMenus = (root = document) => {
    if (root.buttonboxTableMenus) return;
    root.buttonboxTableMenus = true;

    root.addEventListener('pk-show', (event) => {
        const path = event.composedPath();
        const menu = path[0];

        if (menu?.localName !== 'pk-dropdown-menu') return;
        if (!path.some((node) => typeof node.matches === 'function' && node.matches(BUTTONBOX_TABLES))) return;

        addCraftLayer(menu, { releaseOnHide: true });
    });
};
