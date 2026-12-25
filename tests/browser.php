<?php

use craft\elements\Entry;
use verbb\buttonbox\fields\ActionLinks;
use verbb\buttonbox\fields\Buttons;
use verbb\buttonbox\fields\Colours;
use verbb\buttonbox\fields\Position;
use verbb\buttonbox\fields\Rating;
use verbb\buttonbox\fields\Stars;
use verbb\buttonbox\fields\TextSize;
use verbb\buttonbox\fields\VisualChoice;
use verbb\buttonbox\fields\VisualMultiChoice;
use verbb\buttonbox\fields\Width;
use verbb\buttonbox\fields\WidthChoice;

require __DIR__ . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->init();
$options = [
    ['label' => 'Alpha', 'value' => 'alpha'],
    ['label' => 'Beta', 'value' => 'beta & "quoted"', 'surface' => ['mode' => 'text', 'size' => 28]],
    ['label' => 'Disabled', 'value' => 'disabled', 'disabled' => true, 'explanation' => 'Unavailable now'],
];
$fields = [
    'dropdown' => [new VisualChoice(['presentation' => 'dropdown', 'options' => $options]), 'alpha'],
    'orphanDropdown' => [new VisualChoice(['presentation' => 'dropdown', 'options' => $options]), 'removed'],
    'choice' => [new VisualChoice(['options' => $options, 'showClearButton' => true]), 'alpha'],
    'multi' => [new VisualMultiChoice(['options' => $options]), ['alpha']],
    'width' => [new WidthChoice(['showTooltips' => false, 'showClearButton' => true]), '50'],
    'orphanWidth' => [new WidthChoice(['showTooltips' => false, 'showClearButton' => true]), 'removed'],
    'position' => [new Position(['showTooltips' => false, 'showClearButton' => true]), 'center'],
    'orphanPosition' => [new Position(['showTooltips' => false, 'showClearButton' => true]), 'removed'],
    'rating' => [new Rating(['showClearButton' => true]), 2],
];
$entry = new Entry(['id' => 123, 'siteSettingsId' => 123]);
$entry->setIsFresh(false);
$html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Button Box browser fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:20px}fieldset{margin:15px 0;max-width:600px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="fixture" method="post" action="/submitted.html" target="submission"><div id="fields">';
foreach ($fields as $handle => [$field, $raw]) {
    $field->handle = $handle;
    $field->name = $handle;
    $value = $field->normalizeValue($raw, $entry);
    $html .= '<fieldset id="' . $handle . '"><legend>' . $handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($value, $entry), 'fields[nested]') . '</fieldset>';
}
foreach (['choice', 'multi', 'width', 'position', 'rating'] as $handle) {
    [$field, $raw] = $fields[$handle];
    $staticField = clone $field;
    $staticField->handle = 'static' . ucfirst($handle);
    $html .= '<fieldset id="static-' . $handle . '"><legend>Static ' . $handle . '</legend>' . $staticField->getStaticHtml($staticField->normalizeValue($raw, $entry), $entry) . '</fieldset>';
}
$static = $fields['dropdown'][0];
$static->handle = 'staticDropdown';
$html .= '<fieldset id="static"><legend>Static</legend>' . $static->getStaticHtml($static->normalizeValue('alpha', $entry), $entry) . '</fieldset></div><button type="submit">Submit</button><button type="reset">Reset</button><button type="button" id="remount">Remount</button><label><input id="cancel-reset" type="checkbox">Cancel reset</label></form><iframe name="submission" title="Submission"></iframe><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script><script>
document.querySelector("#remount").addEventListener("click", () => { const fields = document.querySelector("#fields"); fields.remove(); document.querySelector("#fixture").prepend(fields); });
document.querySelector("#fixture").addEventListener("reset", event => { if (document.querySelector("#cancel-reset").checked) event.preventDefault(); });
window.events = [];
for (const type of ["input", "change"]) document.querySelector("#fixture").addEventListener(type, event => { if (event.target.matches("[data-dropdown-value]")) window.events.push([type, event.target.name, event.target.value]); });
</script></body></html>';
file_put_contents('/app/web/index.html', $html);

// Position grids in a right-to-left control panel.
$rtlHtml = '';
foreach (['rtlGrid' => new Position(['showTooltips' => false]), 'rtlHorizontal' => new Position(['showTooltips' => false, 'mode' => 'horizontal'])] as $handle => $field) {
    $field->handle = $handle;
    $field->name = $handle;
    $rtlHtml .= '<fieldset id="' . $handle . '"><legend>' . $handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('center', $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/rtl.html', '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>Button Box RTL fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body dir="rtl"><form id="rtl" onsubmit="return false">' . $rtlHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Tiles and Cards with each kind of column setting.
$columnsHtml = '';
foreach (['tile', 'card'] as $presentation) {
    foreach ([1, 2, 4] as $columns) {
        $field = new VisualChoice(['presentation' => $presentation, 'columns' => $columns, 'options' => $options]);
        $field->handle = $field->name = $presentation . $columns;
        $columnsHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('alpha', $entry), $entry), 'fields[nested]') . '</fieldset>';
    }
}
file_put_contents('/app/web/columns.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Button Box columns fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="columns" onsubmit="return false">' . $columnsHtml . '</form></body></html>');

// The widest Position grid and a long row, with and without a clear button.
$wideHtml = '';
$wideOptions = array_map(fn($i) => ['label' => 'Option ' . $i, 'value' => 'option' . $i], range(1, 24));
foreach (['wideGrid' => ['columns' => 12], 'wideRow' => ['mode' => 'horizontal', 'showClearButton' => true]] as $handle => $config) {
    $field = new Position($config + ['showTooltips' => false, 'options' => $wideOptions]);
    $field->handle = $field->name = $handle;
    $wideHtml .= '<fieldset id="' . $handle . '"><legend>' . $handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('option1', $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/wide.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Button Box wide Position fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:20px}fieldset{min-width:0}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="wide" onsubmit="return false">' . $wideHtml . '</form></body></html>');

// Legacy fields that draw their own selection.
$legacyHtml = '';
$legacyOptions = fn(array $extra) => [['label' => 'Red', 'value' => 'red', 'default' => false] + $extra, ['label' => 'Blue', 'value' => 'blue', 'default' => false] + $extra];
foreach (['legacyButtons' => new Buttons(['options' => $legacyOptions(['showLabel' => true, 'imageUrl' => '', 'imageAlign' => 'left'])]), 'legacyColours' => new Colours(['options' => $legacyOptions(['cssColour' => '#ff0000'])])] as $handle => $field) {
    $field->handle = $field->name = $handle;
    $legacyHtml .= '<fieldset id="' . $handle . '">' . $field->getInputHtml($field->normalizeValue('red', $entry), $entry) . '</fieldset>';
}
file_put_contents('/app/web/legacy-back.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box legacy fixture</title></head><body><form id="legacy">' . $legacyHtml . '</form><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.Craft = {};</script><script src="/dist/legacy.js"></script></body></html>');

// Rows close enough for one option's tooltip to cover the option above.
$coveredHtml = '';
$coveredOptions = array_map(fn($i) => ['label' => 'Option ' . $i, 'value' => 'option' . $i, 'color' => '#336699'], range(1, 24));
foreach (['coveredPosition' => new Position(), 'coveredChoice' => new VisualChoice(['presentation' => 'swatch', 'options' => $coveredOptions, 'appearance' => ['showLabels' => false, 'labelTooltips' => true]])] as $handle => $field) {
    $field->handle = $field->name = $handle;
    $coveredHtml .= '<fieldset id="' . $handle . '" style="width:200px;margin-top:80px"><legend>' . $handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/covered.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box covered options fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="covered" onsubmit="return false">' . $coveredHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Legacy fields with a menu.
$legacyMenuHtml = '';
foreach (['legacyColours' => new Colours(['options' => [['label' => 'Red & "1"', 'value' => 'red', 'cssColour' => '#ff0000', 'default' => ''], ['label' => 'Blue', 'value' => 'blue', 'cssColour' => '#0000ff', 'default' => '']]]), 'legacyTextSize' => new TextSize(['options' => [['label' => 'Small & "1"', 'value' => 'small', 'pxVal' => '12', 'default' => ''], ['label' => 'Large', 'value' => 'large', 'pxVal' => '24', 'default' => '']]])] as $handle => $field) {
    $field->handle = $field->name = $handle;
    $legacyMenuHtml .= $field->getInputHtml($field->normalizeValue($field->options[0]['value'], $entry), $entry);
}
file_put_contents('/app/web/legacy-menu.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box legacy fixture</title></head><body><form id="legacy" onsubmit="return false">' . $legacyMenuHtml . '</form><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.Craft = {};</script><script src="/dist/legacy.js"></script></body></html>');

// Legacy fields that hide their radio buttons.
$legacyFocusHtml = '';
$legacyFocusOptions = [['label' => 'One', 'value' => 'one', 'showLabel' => true, 'imageUrl' => '', 'imageAlign' => 'left', 'default' => ''], ['label' => 'Two', 'value' => 'two', 'showLabel' => true, 'imageUrl' => '', 'imageAlign' => 'left', 'default' => '']];
foreach (['focusButtons' => new Buttons(['options' => $legacyFocusOptions]), 'focusWidth' => new Width(['options' => $legacyFocusOptions]), 'focusStars' => new Stars(['totalStars' => 3])] as $handle => $field) {
    $field->handle = $field->name = $handle;
    $legacyFocusHtml .= $field->getInputHtml($field->normalizeValue($field instanceof Stars ? 2 : 'one', $entry), $entry);
}
file_put_contents('/app/web/legacy-focus.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box legacy fixture</title><link rel="stylesheet" href="/dist/legacy.css"><style>:root{--focus-ring:0 0 0 3px rgb(0, 100, 200)}</style></head><body><form id="legacy" onsubmit="return false">' . $legacyFocusHtml . '</form><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.Craft = {};</script></body></html>');

// A legacy Buttons field whose script starts after a choice.
$field = new Buttons(['options' => array_map(fn($label) => ['label' => $label, 'value' => strtolower($label), 'showLabel' => true, 'imageUrl' => '', 'imageAlign' => 'left', 'default' => ''], ['One', 'Two'])]);
$field->handle = $field->name = 'legacyEarly';
file_put_contents('/app/web/legacy-early.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box legacy fixture</title></head><body><form onsubmit="return false">' . $field->getInputHtml($field->normalizeValue('one', $entry), $entry) . '</form><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.Craft = {};</script><script src="/dist/legacy.js"></script></body></html>');

// Optional Positions and a Width without a clear button, storing disabled and removed values, a Rating above its maximum and visual choices storing a disabled option.
$unavailableHtml = '';
foreach ([
    'disabledPosition' => [new Position(['showTooltips' => false, 'allowedPositions' => ['top-left', 'top-center', 'center-left', 'center', 'center-right', 'bottom-left', 'bottom-center', 'bottom-right']]), 'top-right'],
    'removedPosition' => [new Position(['showTooltips' => false]), 'removed'],
    'removedWidth' => [new WidthChoice(['showTooltips' => false]), 'removed'],
    'overRating' => [new Rating(['max' => 5, 'showClearButton' => true]), 8],
    'retiredChoice' => [new VisualChoice(['options' => $options]), 'disabled'],
    'retiredMulti' => [new VisualMultiChoice(['options' => $options]), ['disabled']],
    'onlyRetired' => [new VisualChoice(['options' => [$options[2]]]), 'disabled'],
] as $handle => [$field, $raw]) {
    $field->handle = $handle;
    $field->name = $handle;
    $unavailableHtml .= '<fieldset id="' . $handle . '"><legend>' . $handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue($raw, $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/unavailable.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box unavailable fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="unavailable" onsubmit="return false">' . $unavailableHtml . '<button type="reset">Reset</button></form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');
// Action Links with an icon and an image at the smallest, default and largest button sizes.
$actionsHtml = '';
foreach (['xxs', 'default', 'xl'] as $size) {
    $field = new ActionLinks(['size' => $size, 'actions' => [
        ['label' => 'Icon', 'url' => '/icon', 'icon' => 'book'],
        ['label' => 'Image', 'url' => '/image', 'imageUrl' => '/pixel.svg'],
        ['label' => 'End image', 'url' => '/end', 'imageUrl' => '/pixel.svg', 'iconPosition' => 'end'],
    ]]);
    $field->handle = $field->name = $size;
    $actionsHtml .= '<div id="actions-' . $size . '">' . $field->getInputHtml(null, $entry) . '</div>';
}
file_put_contents('/app/web/pixel.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96"><path d="M0 0h96v96H0z"/></svg>');
file_put_contents('/app/web/actions.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box actions fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"></head><body>' . $actionsHtml . '<script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');
// A Position with its default tooltips and one disabled position.
$field = new Position(['allowedPositions' => ['top-left', 'top-right', 'center-left', 'center', 'center-right', 'bottom-left', 'bottom-center', 'bottom-right']]);
$field->handle = $field->name = 'tooltips';
file_put_contents('/app/web/tooltips.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box tooltips fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:80px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="tooltips" onsubmit="return false">' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('top-left', $entry), $entry), 'fields[nested]') . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');
// Legacy fields in a right-to-left control panel.
$legacyHtml = '';
$legacyOptions = [['label' => 'One', 'value' => 'one', 'showLabel' => true, 'imageUrl' => '', 'default' => ''], ['label' => 'Two', 'value' => 'two', 'showLabel' => true, 'imageUrl' => '', 'default' => '']];
foreach (['legacyStars' => new Stars(['totalStars' => 5]), 'legacyButtons' => new Buttons(['options' => $legacyOptions]), 'legacyWidth' => new Width(['options' => $legacyOptions])] as $handle => $field) {
    $field->handle = $handle;
    $field->name = $handle;
    $legacyHtml .= '<fieldset id="' . $handle . '"><legend>' . $handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/legacy-rtl.html', '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>Button Box legacy RTL fixture</title><link rel="stylesheet" href="/dist/legacy.css"></head><body><form id="legacy" onsubmit="return false">' . $legacyHtml . '</form></body></html>');
file_put_contents('/app/web/submitted.html', '<!doctype html><title>Submitted</title><p>Submitted</p>');

// Custom colours on the parts of a field that keep their own background.
$coloursHtml = '';
$lightOnDark = ['textColor' => '#ffffff', 'backgroundColor' => '#1f2937'];
$colourOptions = [['label' => 'Small', 'value' => 'small', 'description' => 'For captions'], ['label' => 'Body', 'value' => 'body', 'description' => 'For articles']];
$colourFields = [
    'colourMenu' => [new VisualChoice(['presentation' => 'dropdown', 'options' => $colourOptions, 'appearance' => $lightOnDark]), 'small'],
    'colourMenuSelection' => [new VisualChoice(['presentation' => 'dropdown', 'options' => $colourOptions, 'appearance' => $lightOnDark + ['selectionColor' => '#f59e0b']]), 'small'],
    'colourWidthBeside' => [new WidthChoice(['showTooltips' => false, 'appearance' => $lightOnDark]), '50'],
    'colourWidthBelow' => [new WidthChoice(['labelDisplay' => 'all', 'showTooltips' => false, 'appearance' => $lightOnDark]), '50'],
    'colourWidthSample' => [new WidthChoice(['displayStyle' => 'samples', 'showTooltips' => false, 'appearance' => $lightOnDark]), '50'],
    'colourWidthPage' => [new WidthChoice(['showTooltips' => false, 'appearance' => ['textColor' => '#b91c1c']]), '50'],
    'colourVisualWidth' => [new VisualChoice(['presentation' => 'width', 'options' => [['label' => 'Half', 'value' => 'half', 'surface' => ['mode' => 'width', 'value' => 50]]], 'appearance' => $lightOnDark]), 'half'],
    'colourWidth' => [new WidthChoice(['displayStyle' => 'samples', 'labelDisplay' => 'all', 'showTooltips' => false, 'appearance' => $lightOnDark]), '50'],
];
foreach (['buttons', 'segmented', 'chip', 'list', 'tile', 'card', 'swatch', 'generated'] as $presentation) {
    $colourFields['colourRemoved' . ucfirst($presentation)] = [new VisualChoice(['presentation' => $presentation, 'options' => $colourOptions, 'appearance' => $lightOnDark]), 'removed'];
}
$colourFields['colourRemovedSelection'] = [new VisualChoice(['presentation' => 'buttons', 'options' => $colourOptions, 'appearance' => $lightOnDark + ['selectionColor' => '#f59e0b']]), 'removed'];
foreach ($colourFields as $handle => [$field, $raw]) {
    $field->handle = $handle;
    $field->name = $handle;
    $coloursHtml .= '<fieldset id="' . $handle . '"><legend>' . $handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue($raw, $entry), $entry), 'fields[nested]') . '</fieldset>';
}
// Craft's own colours, since the fixture page has no Craft stylesheet.
file_put_contents('/app/web/colours.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box colours fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-050:#f3f7fd;--gray-100:#e4edf6;--gray-500:#606d7b;--red-050:#fef2f2;--red-500:#ef4444;--blue-050:#eff6ff;--blue-500:#3b82f6;--text-color:#3f4d5a;--light-text-color:#596673}body{font:16px sans-serif;padding:20px;background:#fff}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="colours" onsubmit="return false">' . $coloursHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Filled choices, where the chosen option has a solid background of its own.
$chosenHtml = '';
$widthOption = [['label' => 'Half', 'value' => 'half', 'surface' => ['mode' => 'width', 'value' => 50]], ['label' => 'Full', 'value' => 'full', 'surface' => ['mode' => 'width', 'value' => 100]]];
foreach (['buttons', 'segmented', 'chip'] as $presentation) {
    foreach (['Default' => [], 'Dark' => ['textColor' => '#1e3a8a', 'backgroundColor' => '#dbeafe'], 'Light' => ['textColor' => '#ffffff', 'backgroundColor' => '#1f2937'], 'Selection' => ['textColor' => '#1e3a8a', 'selectionColor' => '#1e3a8a']] as $look => $appearance) {
        $field = new VisualChoice(['handle' => $presentation . $look, 'name' => $presentation . $look, 'presentation' => $presentation, 'options' => $widthOption, 'appearance' => $appearance]);
        $chosenHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->name . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('half', $entry), $entry), 'fields[nested]') . '</fieldset>';
    }
}
file_put_contents('/app/web/chosen.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box chosen fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-500:#606d7b;--text-color:#3f4d5a}body{font:16px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="chosen" onsubmit="return false">' . $chosenHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Dropdown icons, which are copied into the closed control.
$iconsHtml = '';
$iconOptions = [['label' => 'Left', 'value' => 'left', 'icon' => 'align-left'], ['label' => 'Spacing', 'value' => 'spacing', 'icon' => 'buttonbox:spacing-none']];
foreach (['iconsDefault' => [], 'iconsColour' => ['textColor' => '#1d4ed8']] as $handle => $appearance) {
    $field = new VisualChoice(['handle' => $handle, 'name' => $handle, 'presentation' => 'dropdown', 'options' => $iconOptions, 'appearance' => $appearance]);
    $iconsHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('left', $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/icons.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box icons fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-500:#606d7b;--text-color:#3f4d5a}body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="icons" onsubmit="return false">' . $iconsHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Outlined choices, with and without a visual above the label.
$checksHtml = '';
$checkLabels = ['Check' => ['label' => 'No background'], 'Wrapped' => ['label' => str_repeat('No background colour ', 12)], 'Described' => ['label' => 'No background', 'description' => 'Shows the page behind']];
foreach (['swatch', 'list', 'tile', 'card', 'generated'] as $presentation) foreach ($checkLabels as $suffix => $checkOption) {
    $field = new VisualChoice(['handle' => $presentation . $suffix, 'name' => $presentation, 'presentation' => $presentation, 'options' => [['value' => 'none'] + $checkOption, ['label' => 'Navy', 'value' => 'navy', 'color' => '#1e3a8a']]]);
    $checksHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('none', $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/checks.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box checkmark fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-500:#606d7b;--text-color:#3f4d5a}body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="checks" onsubmit="return false">' . $checksHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Foreground and background samples at different sizes.
$ringsHtml = '';
$ringOptions = [['label' => 'Ink on paper', 'value' => 'ink', 'surface' => ['mode' => 'foregroundBackground', 'from' => '#1c1917', 'to' => '#f5f5f4']]];
foreach (['buttons', 'segmented', 'chip', 'dropdown', 'list', 'tile', 'card', 'swatch', 'generated'] as $presentation) {
    foreach (['xxs', 'xs', 'default', 'lg'] as $size) {
        $field = new VisualChoice(['handle' => $presentation . ucfirst($size), 'name' => $presentation, 'presentation' => $presentation, 'options' => $ringOptions, 'appearance' => ['size' => $size]]);
        $ringsHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('ink', $entry), $entry), 'fields[nested]') . '</fieldset>';
    }
}
file_put_contents('/app/web/rings.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box foreground and background fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-500:#606d7b;--text-color:#3f4d5a}body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="rings" onsubmit="return false">' . $ringsHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Action Links in styles with and without a button shape.
$linksHtml = '';
foreach (['xs', 'default', 'lg'] as $size) {
    $field = new ActionLinks(['handle' => 'links' . ucfirst($size), 'name' => $size, 'size' => $size, 'actions' => array_map(fn($style) => ['label' => 'Go', 'url' => '/go', 'urlType' => 'url', 'style' => $style], ['primary', 'link', 'transparent'])]);
    $linksHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/links.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box actions fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-500:#606d7b;--text-color:#3f4d5a}body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="links" onsubmit="return false">' . $linksHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Icons from the project's own folder: drawn as outlines, and solid with a colour of their own.
$outlineHtml = '';
craft\helpers\FileHelper::createDirectory('/app/web/own-icons');
file_put_contents('/app/web/own-icons/outline.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg>');
file_put_contents('/app/web/own-icons/solid.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#111111"><circle cx="12" cy="12" r="10"/></svg>');
verbb\buttonbox\ButtonBox::$plugin->getSettings()->iconsPath = '/app/web/own-icons';
foreach (['buttons', 'segmented', 'chip', 'list', 'tile', 'card', 'swatch', 'generated'] as $presentation) {
    $field = new VisualChoice(['handle' => $presentation . 'Outline', 'name' => $presentation, 'presentation' => $presentation, 'options' => [['label' => 'Outline', 'value' => 'outline', 'icon' => '@buttonboxIcons/outline.svg'], ['label' => 'Solid', 'value' => 'solid', 'icon' => '@buttonboxIcons/solid.svg']]]);
    $outlineHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue('outline', $entry), $entry), 'fields[nested]') . '</fieldset>';
}
file_put_contents('/app/web/outline.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box outline icon fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-500:#606d7b;--text-color:#3f4d5a}body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="outline" onsubmit="return false">' . $outlineHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Only the corners and center are enabled, so no row or column joins the center to a corner.
$corners = new Position(['handle' => 'corners', 'name' => 'Corners', 'showTooltips' => false, 'allowedPositions' => ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right']]);
file_put_contents('/app/web/corners.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box split Position fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:16px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="corners" onsubmit="return false">' . Craft::$app->getView()->namespaceInputs($corners->getInputHtml($corners->normalizeValue('top-left', $entry), $entry), 'fields[nested]') . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Width fields in a column too narrow for the bar and its longest label.
$narrowHtml = '';
$worded = [['label' => 'Narrow', 'value' => 'narrow', 'percentage' => 25], ['label' => 'Content column', 'value' => 'content', 'percentage' => 50], ['label' => 'Wide', 'value' => 'wide', 'percentage' => 75], ['label' => 'Full width of the page', 'value' => 'full', 'percentage' => 100]];
foreach (['narrowBar' => [], 'narrowWorded' => ['options' => $worded], 'narrowSamples' => ['displayStyle' => 'samples', 'options' => $worded]] as $handle => $config) {
    $field = new WidthChoice($config + ['handle' => $handle, 'name' => $handle, 'showTooltips' => false]);
    $narrowHtml .= '<div id="' . $handle . '">' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</div>';
}
file_put_contents('/app/web/narrow.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box narrow Width fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}form{width:270px}</style></head><body><form id="narrow" onsubmit="return false">' . $narrowHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// A position that was disabled after it was stored.
$storedHtml = '';
foreach (['storedRequired' => true, 'storedOptional' => false] as $handle => $required) {
    $field = new Position(['handle' => $handle, 'name' => $handle, 'required' => $required, 'showTooltips' => false, 'allowedPositions' => ['top-left', 'top-center', 'top-right', 'center-left', 'center-right', 'bottom-left', 'bottom-center', 'bottom-right']]);
    $storedHtml .= '<form id="' . $handle . '" onsubmit="return false"><button type="button">Before</button>' . $field->getInputHtml($field->normalizeValue('center', $entry), $entry) . '</form>';
}
file_put_contents('/app/web/stored.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box stored Position fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body>' . $storedHtml . '<script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Tiles and Cards in places of different widths, in a wide window.
$tilesHtml = '';
$tileOptions = fn(array $visual) => array_map(fn($label) => ['label' => $label, 'value' => strtolower(strtr($label, ' ', '-'))] + $visual, ['Editorial', 'Gallery', 'Feature', 'Testimonial', 'Full width', 'Two columns']);
foreach (['image' => ['imageUrl' => '/pixel.svg'], 'colour' => ['color' => '#1e3a8a'], 'text' => []] as $kind => $visual) {
    foreach (['tile', 'card'] as $presentation) {
        foreach ([1, 3, 4] as $columns) {
            $handle = $kind . ucfirst($presentation) . $columns;
            $field = new VisualChoice(['handle' => $handle, 'name' => $handle, 'presentation' => $presentation, 'columns' => $columns, 'options' => $tileOptions($visual)]);
            $tilesHtml .= '<div id="' . $handle . '">' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</div>';
        }
    }
}
$field = new VisualChoice(['handle' => 'unlabelled', 'name' => 'unlabelled', 'presentation' => 'tile', 'columns' => 4, 'options' => $tileOptions(['color' => '#1e3a8a']), 'appearance' => ['showLabels' => false]]);
$tilesHtml .= '<div id="unlabelled">' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</div>';
// Editing in an index puts the field in a table cell, which takes its width from the options.
$field = new VisualChoice(['handle' => 'inlineTiles', 'name' => 'inlineTiles', 'presentation' => 'tile', 'columns' => 3, 'options' => $tileOptions(['imageUrl' => '/pixel.svg'])]);
$inlineTiles = $field->getInlineInputHtml($field->normalizeValue(null, $entry), $entry);
file_put_contents('/app/web/tiles.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box tile widths fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="tiles" onsubmit="return false">' . $tilesHtml . '</form><table><tr><td>Title</td><td id="inlineTiles">' . $inlineTiles . '</td></tr></table><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Optional choices whose clear button sits beside the options.
$beside = ['spacing' => ['Small', 'Medium', 'Large', 'Extra large'], 'short' => ['S', 'M', 'L', 'XL', 'Full']];
$besideHtml = '';
foreach (['buttons', 'segmented', 'chip', 'swatch', 'generated', 'width'] as $presentation) {
    foreach ($beside as $kind => $labels) {
        // The older Width presentation's label changes length by itself, unless every option is short.
        if ($presentation === 'width' && $kind === 'spacing') {
            continue;
        }
        $handle = $presentation . ucfirst($kind);
        $field = new VisualChoice(['handle' => $handle, 'name' => $handle, 'presentation' => $presentation, 'showClearButton' => true, 'options' => array_map(fn($label) => ['label' => $label, 'value' => strtolower(strtr($label, ' ', '-')), 'color' => '#1e3a8a'], $labels)]);
        $besideHtml .= '<div id="' . $handle . '">' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</div>';
    }
}
foreach (['bar', 'samples'] as $style) {
    // Every label is shown, so only the button could move the widths.
    $field = new WidthChoice(['handle' => $style . 'Width', 'name' => $style . 'Width', 'displayStyle' => $style, 'labelDisplay' => 'all', 'showClearButton' => true, 'showTooltips' => false]);
    $besideHtml .= '<div id="' . $field->handle . '">' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</div>';
}
file_put_contents('/app/web/beside.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box clear button fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="beside" onsubmit="return false">' . $besideHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Action Links with labels wider than their field.
$longLinksHtml = '';
foreach (\verbb\buttonbox\models\ActionLinksConfig::SIZES as $size) {
    foreach (['start', 'center', 'end'] as $alignment) {
        $field = new ActionLinks(['handle' => 'long' . ucfirst($size) . ucfirst($alignment), 'name' => $size, 'size' => $size, 'alignment' => $alignment, 'actions' => [
            ['label' => 'Preview Ten ways to make your garden greener this summer', 'url' => '/go', 'urlType' => 'url', 'style' => 'primary'],
            ['label' => 'Donaudampfschifffahrtselektrizitätenhauptbetriebswerk', 'url' => '/go', 'urlType' => 'url', 'icon' => 'star'],
            ['label' => 'Go', 'url' => '/go', 'urlType' => 'url', 'style' => 'secondary'],
        ]]);
        $longLinksHtml .= '<fieldset id="' . $field->handle . '"><legend>' . $field->handle . '</legend>' . Craft::$app->getView()->namespaceInputs($field->getInputHtml($field->normalizeValue(null, $entry), $entry), 'fields[nested]') . '</fieldset>';
    }
}
file_put_contents('/app/web/longLinks.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box long links fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><style>:root{--white:#fff;--gray-500:#606d7b;--text-color:#3f4d5a}body{font:14px/20px sans-serif;padding:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body><form id="longLinks" onsubmit="return false">' . $longLinksHtml . '</form><script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');

// Preset previews, in cards as wide as the chooser's.
$presetCardsHtml = '';
foreach (['buttons' => 7, 'segmented' => 8, 'chip' => 8, 'swatch' => 8, 'tile' => 3, 'card' => 6] as $presentation => $count) {
    $visual = match ($presentation) {
        'swatch' => ['color' => '#1e3a8a'],
        'tile', 'card' => ['imageUrl' => '/photo.svg'],
        default => [],
    };
    $labels = array_slice(['Hero', 'Quote', 'Gallery', 'Banner', 'Sidebar', 'Archive', 'Listing', 'Feature'], 0, $count);
    $field = new VisualChoice(['handle' => 'card' . ucfirst($presentation), 'name' => $presentation, 'presentation' => $presentation, 'options' => array_map(fn($label) => ['label' => $label, 'value' => strtolower($label)] + $visual, $labels)]);
    $presetCardsHtml .= '<div class="buttonbox-preset-card" id="card-' . $presentation . '"><div class="buttonbox-preset-card__preview" inert>' . $field->getInputHtml($field->normalizeValue(null, null), null) . '</div></div>';
}
file_put_contents('/app/web/photo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200"><path fill="#4a7c59" d="M0 0h300v200H0z"/></svg>');
file_put_contents('/app/web/presetCards.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box preset cards fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"><link rel="stylesheet" href="/dist/settings.css"><style>*{box-sizing:border-box}body{font:14px/20px sans-serif;padding:20px}.buttonbox-preset-card{inline-size:275px;margin-block-end:20px}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}</style></head><body>' . $presetCardsHtml . '</body></html>');

$view = Craft::$app->getView();
$view->setTemplateMode('cp');
$settingsHtml = '';
foreach ([
    'visual' => new VisualChoice(['options' => $options]),
    'width' => new WidthChoice(),
    'position' => new Position(),
    'rating' => new Rating(['showLabels' => true]),
    'actions' => new ActionLinks(['actions' => [['label' => 'Go', 'url' => '/go', 'urlType' => 'url']]]),
] as $handle => $field) {
    $view->setNamespace('types[' . $handle . ']');
    $view->startJsBuffer();
    $settings = $view->namespaceInputs($field->getSettingsHtml());
    $settingsHtml .= '<form id="settings-' . $handle . '" onsubmit="return false">' . $settings . '</form><script>$("#settings-' . $handle . '").data("initialSerializedValue", $("#settings-' . $handle . '").serialize());</script>' . $view->clearJsBuffer();
}
$view->setNamespace(null);
// Field settings need Craft's real Garnish classes, but no Craft requests.
file_put_contents('/app/web/settings.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box settings fixture</title><link rel="stylesheet" href="/dist/settings.css"></head><body><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.Craft = { t: (category, message) => message, sendActionRequest: async () => ({ data: { html: "", errors: [] } }), getActionUrl: () => "/" }; Craft.ButtonBoxSettingsReady = import("/dist/settings.js");</script>' . $settingsHtml . '</body></html>');
// Every Action Links button style, for Craft's "Underline links" preference.
$linksField = new ActionLinks(['actions' => array_map(fn(string $style) => ['label' => $style, 'url' => '/' . $style, 'style' => $style], \verbb\buttonbox\models\ActionLinksConfig::STYLES)]);
$linksField->handle = $linksField->name = 'links';
file_put_contents('/app/web/action-styles.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box action styles fixture</title><link rel="stylesheet" href="/dist/buttonbox.css"></head><body>' . $linksField->getInputHtml(null, $entry) . '<script src="/jquery.js"></script><script>window.Craft = {};</script><script src="/dist/buttonbox.js"></script></body></html>');
// An option saved with a custom angle.
$view->setNamespace('types[angle]');
$view->startJsBuffer();
$angleHtml = $view->namespaceInputs((new VisualChoice(['options' => [['label' => 'Split', 'value' => 'split', 'surface' => ['mode' => 'split', 'from' => '#1c1917', 'to' => '#f5f5f4', 'angle' => 30]]]]))->getSettingsHtml()) . $view->clearJsBuffer();
$view->setNamespace(null);
file_put_contents('/app/web/angle.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box angle fixture</title><link rel="stylesheet" href="/dist/settings.css"></head><body><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.Craft = { t: (category, message) => message, sendActionRequest: async () => ({ data: { html: "", errors: [] } }), getActionUrl: () => "/" }; Craft.ButtonBoxSettingsReady = import("/dist/settings.js");</script><form id="angle" onsubmit="return false">' . $angleHtml . '</form></body></html>');
// Read-only settings (allowAdminChanges off) for the same field types. The preview stub marks rendered previews.
$readOnlyHtml = '';
foreach ([
    'visual' => new VisualChoice(['options' => $options]),
    'multi' => new VisualMultiChoice(['options' => $options]),
    'width' => new WidthChoice(),
    'position' => new Position(),
    'rating' => new Rating(['showLabels' => true]),
    'actions' => new ActionLinks(['actions' => [['label' => 'Go', 'url' => '/go', 'urlType' => 'url']]]),
] as $handle => $field) {
    $view->setNamespace('types[' . $handle . ']');
    $view->startJsBuffer();
    $settings = $view->namespaceInputs($field->getReadOnlySettingsHtml());
    $readOnlyHtml .= '<form id="readonly-' . $handle . '" onsubmit="return false">' . $settings . '</form>' . $view->clearJsBuffer();
}
$view->setNamespace(null);
file_put_contents('/app/web/readonly-settings.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box read-only settings fixture</title><link rel="stylesheet" href="/dist/settings.css"></head><body><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.actionRequests = []; window.Craft = { t: (category, message) => message, sendActionRequest: async (method, action) => { actionRequests.push(action); return { data: { html: "<span data-preview-ok>Preview</span>", errors: [] } }; }, getActionUrl: () => "/" }; Craft.ButtonBoxSettingsReady = import("/dist/settings.js");</script>' . $readOnlyHtml . '</body></html>');

// Legacy Stars and Width inputs, created by the scripts they register while the page is still loading.
$legacyWidths = [['label' => 'Quarter', 'value' => 'quarter', 'default' => false], ['label' => 'Half', 'value' => 'half', 'default' => false], ['label' => 'Three quarters', 'value' => 'threeQuarters', 'default' => false], ['label' => 'Full', 'value' => 'full', 'default' => false]];
$legacyHtml = '';
$view->setNamespace('fields');
$view->startJsBuffer();
foreach ([
    'stars1' => [new Stars(), 3],
    'stars2' => [new Stars(), 4],
    'width1' => [new Width(['options' => $legacyWidths]), 'half'],
    'width2' => [new Width(['options' => $legacyWidths]), 'threeQuarters'],
] as $handle => [$field, $raw]) {
    $field->handle = $handle;
    $field->name = $handle;
    $legacyHtml .= '<fieldset id="legacy-' . $handle . '"><legend>' . $handle . '</legend>' . $view->namespaceInputs($field->getInputHtml($field->normalizeValue($raw, $entry), $entry)) . '</fieldset>';
}
$legacyJs = $view->clearJsBuffer();
$view->setNamespace(null);
// Stars render their active labels on the server, so clear them to check what the script sets.
file_put_contents('/app/web/legacy.html', '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Button Box legacy fixture</title></head><body><form id="legacy" onsubmit="return false">' . $legacyHtml . '</form><script src="/jquery.js"></script><script src="/garnish.js"></script><script>window.Craft = {}; window.legacyLoadRuns = 0; jQuery(window).on("load", () => window.legacyLoadRuns++);</script><script src="/dist/legacy.js"></script><script>jQuery("#legacy label").removeClass("active");</script>' . $legacyJs . '<script>window.legacyLoadRunsAtInit = window.legacyLoadRuns;</script></body></html>');
echo "Rendered browser fixture from Craft field templates.\n";
