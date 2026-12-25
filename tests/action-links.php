<?php
use verbb\buttonbox\fields\ActionLinks;
use verbb\buttonbox\fieldlayoutelements\ActionLinksField;
use verbb\buttonbox\models\ActionLinksConfig;
use verbb\buttonbox\ButtonBox;
use verbb\buttonbox\migrations\m261202_000000_action_links_custom_fields;
use verbb\buttonbox\migrations\m261222_000000_field_settings_action_links;
use verbb\buttonbox\fields\Triggers;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Address;
use craft\elements\ContentBlock as ContentBlockElement;
use craft\elements\Entry;
use craft\elements\User;
use craft\fieldlayoutelements\CustomField;
use craft\fields\ContentBlock;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\helpers\StringHelper;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;

$basePath = $argv[1] ?? null;
if (!$basePath || !is_file($basePath . '/bootstrap.php')) throw new RuntimeException('Pass the installed Craft project path.');
require $basePath . '/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->init();
function checkAction(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$actions = [['label' => 'View {title}', 'urlType' => 'url', 'url' => 'https://example.com/{slug}', 'icon' => 'book', 'iconPosition' => 'end', 'style' => 'outline', 'newWindow' => true]];
$field = new ActionLinks(['name' => 'Actions', 'handle' => 'actionTest', 'actions' => $actions, 'size' => 'xs', 'alignment' => 'end', 'spacing' => 'compact']);
checkAction($field->validate(), implode(' ', $field->getErrorSummary(true)));
checkAction(ActionLinks::dbType() === null && !ActionLinks::isRequirable() && ActionLinks::isMultiInstance(), 'Incorrect content capabilities.');
checkAction(!$field->includeInGqlSchema(new craft\models\GqlSchema()), 'Action Links must not expose GraphQL content.');
checkAction($field->normalizeValue('old', null) === null && $field->serializeValue('old', null) === null, 'Must not store content.');
$entry = new Entry(['title' => 'Example', 'slug' => 'example']);
$html = $field->getInputHtml(null, $entry);
checkAction(str_contains($html, 'View Example') && str_contains($html, 'https://example.com/example'), 'Element templates did not resolve.');
checkAction(str_contains($html, 'slot="end"') && str_contains($html, 'size="xs"') && str_contains($html, 'variant="outline"'), 'Button configuration was lost.');
checkAction(str_contains($html, 'target="_blank"') && str_contains($html, 'noopener noreferrer'), 'New-window attributes were lost.');
checkAction(!str_contains($field->getActionConfig()->render(null, true), 'href='), 'Preview buttons must not navigate.');
$settings = ButtonBox::$plugin->getSettings();
$iconsPath = $settings->iconsPath;
$settings->iconsPath = sys_get_temp_dir() . '/buttonbox-icons-' . StringHelper::randomString(8);
craft\helpers\FileHelper::createDirectory($settings->iconsPath);
foreach (['none' => 'none', '#111111' => 'currentColor'] as $fill => $expected) {
    // The gallery remembers each icon it has read, so give each one its own file.
    $icon = 'own-' . ltrim($fill, '#') . '.svg';
    file_put_contents($settings->iconsPath . '/' . $icon, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="' . $fill . '" stroke="currentColor"><circle cx="12" cy="12" r="10"/></svg>');
    $rendered = (new ActionLinksConfig(['actions' => [['label' => 'Link', 'url' => '/link', 'icon' => '@buttonboxIcons/' . $icon]]]))->render($entry);
    checkAction(str_contains($rendered, 'fill="' . $expected . '"') && substr_count($rendered, 'fill=') === 1, 'Icon with fill ' . $fill . ' was not drawn with ' . $expected . '.');
}
craft\helpers\FileHelper::removeDirectory($settings->iconsPath);
$settings->iconsPath = $iconsPath;
foreach (['https://example.com/{{ oops', '{% if %}', '{{ nope() }}'] as $template) {
    foreach (['url', 'label'] as $key) {
        $invalid = ['label' => 'Bad', 'url' => '/bad', $key => $template];
        $invalidField = new ActionLinks(['name' => 'Actions', 'handle' => 'invalidActions', 'actions' => [$invalid]]);
        checkAction(!$invalidField->validate(['actions']), 'Invalid template passed validation: ' . $template);
        // Previously saved configuration must not stop the element editor from opening.
        $saved = (new ActionLinksConfig(['actions' => [$invalid, ['label' => 'Good', 'url' => '/good']]]))->render($entry);
        checkAction(!str_contains($saved, '/bad') && str_contains($saved, 'href="/good"'), 'Invalid template was not skipped: ' . $template);
    }
}
foreach (['https://example.com/?q={', '/news/{slug}', '{{ object.slug }}', '{% if true %}/yes{% endif %}'] as $template) {
    checkAction((new ActionLinksConfig(['actions' => [['label' => 'Link', 'url' => $template]]]))->validate(), 'Valid template failed validation: ' . $template);
}
$templateMode = Craft::$app->getView()->getTemplateMode();
(new ActionLinksConfig(['actions' => [['label' => 'Link', 'url' => '/{slug}']]]))->validate();
checkAction(Craft::$app->getView()->getTemplateMode() === $templateMode, 'Validation changed the template mode.');
foreach (['/admin/my-page', '/my-page', 'https://example.com/my-page', '/news/{slug}', '//example.com/path', '#details', '?view=full', 'mailto:editor@example.com', 'tel:+61312345678', 'slack://channel'] as $url) {
    $config = new ActionLinksConfig(['actions' => [['label' => 'Link', 'url' => $url]]]);
    checkAction($config->validate(), 'Plain URL configuration was rejected.');
    checkAction(str_contains($config->render($entry), 'href="' . str_replace('{slug}', 'example', $url) . '"'), 'Plain URL was unexpectedly rebased.');
    checkAction($config->getSettingsActions()[0]['displayUrl'] === $url, 'Plain URL changed in settings.');
}
foreach (["java\tscript:alert(1)", "JaVa\nScRiPt:alert(1)", "java\r\nscript:alert(1)", "\x01javascript:alert(1)", "da\tta:text/html,test", "vb\rscript:msgbox(1)"] as $unsafe) {
    $config = new ActionLinksConfig(['actions' => [['label' => 'Unsafe', 'url' => $unsafe]]]);
    checkAction(!$config->validate(), 'Obfuscated executable URL passed settings validation.');
    checkAction(!str_contains($config->render($entry), 'href='), 'Unvalidated executable URL reached the rendered link.');
    $dynamic = new ActionLinksConfig(['actions' => [['label' => 'Dynamic', 'url' => '{title}']]]);
    checkAction(!str_contains($dynamic->render(new Entry(['title' => $unsafe])), 'href='), 'Element-derived executable URL reached the rendered link.');
    Craft::setAlias('@buttonboxUnsafeImage', $unsafe);
    $image = new ActionLinksConfig(['actions' => [['label' => 'Safe', 'url' => '/safe', 'imageUrl' => '@buttonboxUnsafeImage', 'icon' => 'book']]]);
    $imageHtml = $image->render();
    checkAction(!str_contains($imageHtml, '<img') && str_contains($imageHtml, '<svg') && str_contains($imageHtml, 'href="/safe"'), 'Unsafe resolved artwork did not preserve the safe link and icon fallback.');
}
Craft::setAlias('@buttonboxUnsafeImage', null);
foreach (['cp', 'site'] as $type) {
    $config = new ActionLinksConfig(['actions' => [['label' => 'Legacy', 'urlType' => $type, 'url' => 'news/{slug}']]]);
    $expected = $type === 'cp' ? craft\helpers\UrlHelper::cpUrl('news/example') : craft\helpers\UrlHelper::siteUrl('news/example');
    checkAction(str_contains($config->render($entry), 'href="' . craft\helpers\Html::encode($expected) . '"'), 'Legacy destination changed.');
    $settings = $config->getSettingsActions()[0];
    checkAction($settings['url'] === 'news/{slug}' && $settings['urlType'] === $type, 'Settings discarded the stored legacy path.');
    checkAction(str_contains($settings['displayUrl'], '{slug}'), 'Settings resolved element tags prematurely.');
}
$restricted = new ActionLinksConfig(['actions' => [['label' => 'Restricted', 'url' => '/entries', 'permission' => 'performUpdates', 'requireEditable' => true]]]);
checkAction(str_contains($restricted->render(), 'href="/entries"') && !str_contains($restricted->render(), 'disabled'), 'Removed availability settings must not disable links.');
foreach ([['size' => 'huge'], ['alignment' => 'bad'], ['spacing' => 'bad'], ['actions' => [['label' => 'Unsafe', 'url' => 'javascript:alert(1)']]], ['actions' => [['label' => 'Bad', 'url' => '/', 'iconPosition' => 'bad']]]] as $config) {
    checkAction(!(new ActionLinksConfig($config))->validate(), 'Invalid settings accepted.');
}
if (!in_array('--persist', $argv, true)) { echo "Action Links rendering and validation passed.\n"; exit; }
$types = []; $createdFields = []; $legacyField = null; $ownerLayouts = [];
$suffix = bin2hex(random_bytes(5)); $original = [];
$saveLayout = [User::class => [Craft::$app->getUsers(), 'saveLayout'], Address::class => [Craft::$app->getAddresses(), 'saveFieldLayout']];
try {
    $shared = new ActionLinks(['name' => 'Shared actions', 'handle' => 'sharedActions' . $suffix, 'actions' => $actions]);
    checkAction(Craft::$app->getFields()->saveField($shared), 'Cannot create shared field.');
    $createdFields[$shared->uid] = $shared;
    // The layout designer's library and its New field button both create core placements.
    $library = array_merge(...array_values((new FieldLayout(['type' => Entry::class]))->getAvailableCustomFields()));
    $libraryPlacements = array_values(array_filter($library, fn($element) => $element instanceof CustomField && $element->getFieldUid() === $shared->uid));
    checkAction(count($libraryPlacements) === 1 && get_class($libraryPlacements[0]) === CustomField::class, 'Library Action Links placement is not a core custom field.');
    $legacyField = new Triggers(['name' => 'Trigger conversion test', 'handle' => 'triggerConversion' . $suffix, 'options' => [['label' => 'Docs', 'value' => 'https://example.com', 'type' => 'link']]]);
    checkAction(Craft::$app->getFields()->saveField($legacyField), 'Cannot create legacy fixture.');
    foreach ([0, 1] as $index) {
        $layout = new FieldLayout(['type' => Entry::class]);
        $tab = new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
        $placement = new CustomField($legacyField, ['uid' => StringHelper::UUID(), 'width' => 50, 'required' => true, 'label' => 'Links', 'layout' => $layout]);
        $condition = craft\elements\User::createCondition();
        $condition->setConditionRules([['class' => craft\elements\conditions\users\AdminConditionRule::class, 'value' => true]]);
        $placement->setUserCondition($condition);
        // A placement stored by earlier releases as ActionLinksField, then a separate standard placement
        // that must not be rewritten by another field's conversion.
        $tab->setElements([new ActionLinksField($shared, ['uid' => StringHelper::UUID(), 'layout' => $layout, 'label' => 'Stored actions']), $placement, new CustomField($shared, ['uid' => StringHelper::UUID(), 'layout' => $layout, 'handle' => 'secondaryActions'])]);
        $layout->setTabs([$tab]);
        $type = new EntryType(['name' => "Action reuse $suffix $index", 'handle' => "actionReuse{$suffix}x{$index}"]);
        $type->setFieldLayout($layout);
        checkAction(Craft::$app->getEntries()->saveEntryType($type), 'Cannot save field layout: ' . implode(' ', $type->getErrorSummary(true)));
        $types[] = $type;
        $original[$type->uid] = Craft::$app->getProjectConfig()->get('entryTypes.' . $type->uid . '.fieldLayouts.' . $type->getFieldLayout()->uid);
    }
    // The upgrade migration stores earlier ActionLinksField placements as core custom fields.
    $migration = new m261202_000000_action_links_custom_fields();
    foreach ($types as $type) {
        $path = 'entryTypes.' . $type->uid . '.fieldLayouts.' . $type->getFieldLayout()->uid;
        // Run both passes directly: this runtime installed at the new schema version, so safeUp() skips project config.
        (fn() => $this->_updateProjectConfig([$path => Craft::$app->getProjectConfig()->get($path)]))->call($migration);
        (fn() => $this->_updateLayoutRows())->call($migration);
        $original[$type->uid]['tabs'][0]['elements'][0]['type'] = CustomField::class;
        checkAction(Craft::$app->getProjectConfig()->get($path) === $original[$type->uid], 'Migration changed more than the stored placement class.');
        $row = Json::decode((new Query())->select('config')->from(Table::FIELDLAYOUTS)->where(['uid' => $type->getFieldLayout()->uid])->scalar());
        checkAction($row['tabs'][0]['elements'][0]['type'] === CustomField::class, 'Migration did not update the database layout.');
    }
    $legacyRow = ['type' => Entry::class, 'uid' => StringHelper::UUID(), 'config' => ['tabs' => [['name' => 'Content', 'elements' => [['type' => ActionLinksField::class, 'fieldUid' => $shared->uid]]]]]];
    Db::insert(Table::FIELDLAYOUTS, $legacyRow);
    (fn() => $this->_updateLayoutRows())->call($migration);
    $row = Json::decode((new Query())->select('config')->from(Table::FIELDLAYOUTS)->where(['uid' => $legacyRow['uid']])->scalar());
    checkAction($row['tabs'][0]['elements'][0]['type'] === CustomField::class && $row['tabs'][0]['elements'][0]['fieldUid'] === $shared->uid, 'Migration did not update a database-only layout.');
    Db::delete(Table::FIELDLAYOUTS, ['uid' => $legacyRow['uid']]);
    // Content Block fields keep their layout in packed field settings.
    $blockLayout = new FieldLayout(['type' => ContentBlockElement::class]);
    $blockTab = new FieldLayoutTab(['name' => 'Content', 'layout' => $blockLayout]);
    $blockTab->setElements([new ActionLinksField($shared, ['uid' => StringHelper::UUID(), 'layout' => $blockLayout, 'label' => 'Block actions', 'width' => 50])]);
    $blockLayout->setTabs([$blockTab]);
    $block = new ContentBlock(['name' => 'Action block', 'handle' => 'actionBlock' . $suffix]);
    $block->setFieldLayout($blockLayout);
    checkAction(Craft::$app->getFields()->saveField($block), 'Cannot save Content Block field: ' . implode(' ', $block->getErrorSummary(true)));
    $blockPath = 'fields.' . $block->uid;
    $blockConfig = Craft::$app->getProjectConfig()->get($blockPath);
    $blockSettings = ProjectConfigHelper::unpackAssociativeArrays($blockConfig['settings']);
    $blockLayoutUid = array_key_first($blockSettings['fieldLayouts']);
    checkAction($blockSettings['fieldLayouts'][$blockLayoutUid]['tabs'][0]['elements'][0]['type'] === ActionLinksField::class, 'Content Block fixture does not hold a stored Action Links placement.');
    $fieldsMigration = new m261222_000000_field_settings_action_links();
    // As above, safeUp() skips project config here.
    (fn() => $this->_updateFields([$block->uid => $blockConfig]))->call($fieldsMigration);
    $blockSettings['fieldLayouts'][$blockLayoutUid]['tabs'][0]['elements'][0]['type'] = CustomField::class;
    $convertedConfig = Craft::$app->getProjectConfig()->get($blockPath);
    checkAction(ProjectConfigHelper::unpackAssociativeArrays($convertedConfig['settings']) === $blockSettings, 'Migration changed more than the Content Block placement class.');
    checkAction(array_diff_key($convertedConfig, ['settings' => true]) === array_diff_key($blockConfig, ['settings' => true]), 'Migration changed other Content Block field config.');
    $row = Json::decode((new Query())->select('settings')->from(Table::FIELDS)->where(['uid' => $block->uid])->scalar());
    checkAction($row['fieldLayouts'][$blockLayoutUid]['tabs'][0]['elements'][0]['type'] === CustomField::class, 'Migration did not update the Content Block field row.');
    (fn() => $this->_updateFields([$block->uid => $convertedConfig]))->call($fieldsMigration);
    checkAction(Craft::$app->getProjectConfig()->get($blockPath) === $convertedConfig, 'Running the migration again changed the field.');
    $shared->actions[0]['label'] = 'Updated shared action';
    checkAction(Craft::$app->getFields()->saveField($shared), 'Cannot update shared field.');
    // User and Address layouts are handled on their own fieldLayouts paths rather than an owner UID.
    foreach ($saveLayout as $elementType => $save) {
        $layout = Craft::$app->getFields()->getLayoutByType($elementType);
        $tab = new FieldLayoutTab(['name' => 'Links ' . $suffix, 'layout' => $layout]);
        $tab->setElements([new CustomField($legacyField, ['uid' => StringHelper::UUID(), 'required' => true, 'label' => 'Links', 'layout' => $layout])]);
        $layout->setTabs([...$layout->getTabs(), $tab]);
        checkAction($save($layout), 'Cannot save ' . $elementType . ' layout: ' . implode(' ', $layout->getErrorSummary(true)));
        $ownerLayouts[$elementType] = $layout->uid;
    }
    ButtonBox::$plugin->getConversions()->convert($legacyField->handle);
    $pathsByType = [User::class => 'users.fieldLayouts', Address::class => 'addresses.fieldLayouts'];
    foreach ($ownerLayouts as $elementType => $layoutUid) {
        $tabs = Craft::$app->getProjectConfig()->get($pathsByType[$elementType] . '.' . $layoutUid . '.tabs');
        $configElement = end($tabs)['elements'][0];
        checkAction($configElement['type'] === CustomField::class && $configElement['required'] === false, "$elementType placement was not converted in project config.");
        // Read the stored row as well, since later requests rebuild the runtime layout from it.
        $stored = Json::decode((new Query())->select('config')->from(Table::FIELDLAYOUTS)->where(['uid' => $layoutUid])->scalar());
        $storedElement = end($stored['tabs'])['elements'][0];
        checkAction($storedElement['type'] === CustomField::class && empty($storedElement['required']), "$elementType placement was not converted in the database layout.");
        $tabs = Craft::$app->getFields()->getLayoutByType($elementType)->getTabs();
        $element = end($tabs)->getElements()[0];
        checkAction(get_class($element) === CustomField::class && !$element->required, "$elementType placement was not converted at runtime.");
    }
    foreach ($types as $type) {
        $config = Craft::$app->getProjectConfig()->get('entryTypes.' . $type->uid . '.fieldLayouts.' . $type->getFieldLayout()->uid);
        $expected = $original[$type->uid];
        $expected['tabs'][0]['elements'][1]['required'] = false;
        checkAction($config === $expected, 'Conversion changed unrelated layout settings or placement metadata.');
        $layout = Craft::$app->getFields()->getLayoutByUid($type->getFieldLayout()->uid);
        $placements = $layout->getTabs()[0]->getElements();
        checkAction(array_map('get_class', $placements) === [CustomField::class, CustomField::class, CustomField::class], 'Action Links placements must be stored as core custom fields.');
        checkAction(str_contains($placements[0]->getField()->getInputHtml(null, $entry), 'Updated shared action'), 'Shared edit did not reach every placement.');
        // Every Action Links placement re-renders when the editor asks only for missing elements.
        $tabUid = $layout->getTabs()[0]->uid;
        // An unsaved entry outside a section can't resolve its type, so it reports this layout directly.
        $editing = new class(['title' => 'Refreshed', 'slug' => 'refreshed']) extends Entry {
            public ?FieldLayout $testLayout = null;
            public function getFieldLayout(): ?FieldLayout { return $this->testLayout; }
        };
        $editing->testLayout = $layout;
        // Render as an admin so the converted placement's admin-only condition shows it too.
        Craft::$app->getUser()->setIdentity(Craft::$app->getUsers()->getUserByUsernameOrEmail('admin'));
        try {
            $form = $layout->createForm($editing, false, [
                'visibleElements' => [$tabUid => array_map(fn($placement) => $placement->uid, $placements)],
            ]);
        } finally {
            Craft::$app->getUser()->setIdentity(null);
        }
        $rendered = $form->tabs[0]->elements;
        checkAction(count($rendered) === 3, 'The form lost an Action Links placement.');
        foreach ($rendered as $index => [$element, , $html]) {
            // Markup means the placement re-rendered. `true` would mean the editor kept its stale markup.
            checkAction($element instanceof ActionLinksField && $element->uid === $placements[$index]->uid && is_string($html), 'Action Links placement ' . $index . ' did not refresh: ' . get_debug_type($html) . '.');
        }
        checkAction(str_contains($rendered[1][2], 'Links') && str_contains($rendered[1][2], 'https://example.com'), 'The converted placement did not render its label and links.');
        checkAction(str_contains($rendered[0][2], 'Stored actions') && str_contains($rendered[0][2], 'https://example.com/refreshed'), 'Refreshed placement lost its overrides or element tags.');
        checkAction(array_map('get_class', $layout->getTabs()[0]->getElements()) === [CustomField::class, CustomField::class, CustomField::class], 'Rendering changed the stored placement class.');
    }
    $converted = Craft::$app->getFields()->getFieldByUid($legacyField->uid);
    checkAction($converted instanceof ActionLinks && $converted->id === $legacyField->id && $converted->actions[0]['url'] === 'https://example.com', 'Triggers conversion lost identity or links.');
    // A placement from the library survives a layout save while Button Box is disabled.
    $libraryLayout = new FieldLayout(['type' => Entry::class]);
    $libraryTab = new FieldLayoutTab(['name' => 'Content', 'layout' => $libraryLayout]);
    $libraryTab->setElements([$libraryPlacements[0]]);
    $libraryLayout->setTabs([$libraryTab]);
    $libraryType = new EntryType(['name' => "Action library $suffix", 'handle' => "actionLibrary{$suffix}"]);
    $libraryType->setFieldLayout($libraryLayout);
    checkAction(Craft::$app->getEntries()->saveEntryType($libraryType), 'Cannot save library layout.');
    $types[] = $libraryType;
    $libraryPath = 'entryTypes.' . $libraryType->uid . '.fieldLayouts.' . $libraryType->getFieldLayout()->uid;
    Craft::$app->getPlugins()->disablePlugin('buttonbox');
    try {
        // Rebuild the layout from stored config, as the layout designer does while the plugin is disabled.
        $libraryType->setFieldLayout(Craft::$app->getFields()->createLayout(Craft::$app->getProjectConfig()->get($libraryPath)));
        checkAction(Craft::$app->getEntries()->saveEntryType($libraryType), 'Cannot save library layout while disabled.');
    } finally {
        Craft::$app->getPlugins()->enablePlugin('buttonbox');
    }
    $stored = Craft::$app->getProjectConfig()->get('entryTypes.' . $libraryType->uid . '.fieldLayouts.' . $libraryType->getFieldLayout()->uid);
    checkAction(($stored['tabs'][0]['elements'][0]['fieldUid'] ?? null) === $shared->uid, 'Saving while Button Box was disabled dropped the Action Links placement.');
    echo "Action Links reuse and Triggers conversion passed.\n";
} finally {
    foreach ($types as $type) Craft::$app->getEntries()->deleteEntryType($type);
    foreach (array_keys($ownerLayouts) as $elementType) {
        $layout = Craft::$app->getFields()->getLayoutByType($elementType);
        $layout->setTabs(array_values(array_filter($layout->getTabs(), fn(FieldLayoutTab $tab) => $tab->name !== 'Links ' . $suffix)));
        $saveLayout[$elementType]($layout, false);
    }
    foreach ($createdFields as $created) Craft::$app->getFields()->deleteField($created);
    if ($legacyField) Craft::$app->getFields()->deleteField(Craft::$app->getFields()->getFieldByUid($legacyField->uid));
    // Standalone scripts do not dispatch Craft's normal after-request flush.
    Craft::$app->getProjectConfig()->flush();
}
