// Read-only field settings (allowAdminChanges off) are wrapped in a disabled fieldset, like the plugin's
// read-only preset and option set editors. The fieldset disables native and Kit form controls, including
// the hidden inputs the settings add, but not links, dialogs or controls the settings script enables.
export function isReadOnly($container) {
    return Boolean($container[0]?.closest('fieldset:disabled'));
}

// Show a Plugin Kit table's rows without add, insert, delete, reorder or row menu actions.
export function lockTable(table) {
    table.disabled = true;
    table.allowAdd = false;
    table.allowInsert = false;
    table.allowDelete = false;
    table.allowReorder = false;
    table.getRowMenuItems = null;
}
