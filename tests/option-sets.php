<?php

use verbb\buttonbox\ButtonBox;
use verbb\buttonbox\fields\VisualChoice;
use verbb\buttonbox\fields\VisualMultiChoice;
use verbb\buttonbox\models\OptionSet;
use verbb\buttonbox\services\OptionSets;

use craft\db\Query;
use craft\db\Table;
use craft\elements\GlobalSet;
use craft\fieldlayoutelements\CustomField;
use craft\helpers\FileHelper;
use craft\helpers\ProjectConfig;
use craft\models\FieldLayout;
use craft\services\Elements;
use craft\services\Globals;

use yii\base\Application;
use yii\base\Event;
use yii\caching\TagDependency;

$basePath = $argv[1] ?? null;
if (!$basePath || !is_file($basePath . '/bootstrap.php')) {
    throw new RuntimeException('Pass the installed Craft project path.');
}
require $basePath . '/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->init();

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$service = ButtonBox::$plugin->getOptionSets();

// `{% cache %}` blocks depend on element caches, so every change to a set must clear them, once Craft has stored it.
$cachedSet = new OptionSet(['name' => 'Cached', 'handle' => 'buttonBoxCached' . bin2hex(random_bytes(5)), 'options' => [['label' => 'Cached one', 'value' => 'one']]]);
$storedLabels = null;
$readStoredLabels = function() use (&$storedLabels, $cachedSet) {
    $storedLabels = implode(' ', (new Query())->select('value')->from(Table::PROJECTCONFIG)->where(['like', 'path', OptionSets::CONFIG_PATH . '.' . $cachedSet->uid])->column());
};
yii\base\Event::on(Elements::class, Elements::EVENT_INVALIDATE_CACHES, $readStoredLabels);
$checkClears = function(callable $change, string $what) use (&$storedLabels): void {
    Craft::$app->getCache()->set('buttonBoxElementCache', 'old', 0, new TagDependency(['tags' => ['element']]));
    $storedLabels = null;
    $change();
    Craft::$app->trigger(Application::EVENT_AFTER_REQUEST);
    check(Craft::$app->getCache()->get('buttonBoxElementCache') === false, "$what an option set left element caches in place.");
};
try {
    $checkClears(fn() => check($service->save($cachedSet), json_encode($cachedSet->getErrors())), 'Adding');
    check(str_contains($storedLabels, 'Cached one'), 'Caches were cleared before a new option set was stored.');
    $cachedSet->options[0]['label'] = 'Cached two';
    $checkClears(fn() => check($service->save($cachedSet), json_encode($cachedSet->getErrors())), 'Updating');
    check(str_contains($storedLabels, 'Cached two'), 'Caches were cleared before an option set change was stored.');
    $checkClears(fn() => $service->delete($cachedSet->uid), 'Deleting');
    check($storedLabels === '', 'Caches were cleared before an option set was deleted.');
} finally {
    if ($cachedSet->uid && $service->getByUid($cachedSet->uid)) {
        $service->delete($cachedSet->uid);
        Craft::$app->trigger(Application::EVENT_AFTER_REQUEST);
    }
    yii\base\Event::off(Elements::class, Elements::EVENT_INVALIDATE_CACHES, $readStoredLabels);
}

$set = new OptionSet([
    'name' => 'Option set integration fixture',
    'handle' => 'buttonBoxTest' . bin2hex(random_bytes(5)),
    'iconSize' => 'large',
    'imageSize' => 'small',
    'imageFit' => 'contain',
    'appearance' => ['size' => 'xs', 'textColor' => '#123456', 'backgroundColor' => '#ffffff', 'borderColor' => '#ccc', 'selectionColor' => '#147d35', 'borderWidth' => '0', 'radius' => '0', 'showLabels' => '0', 'labelTooltips' => '1'],
    'options' => [['label' => 'Zero', 'value' => 'zero', 'visualType' => 'shape', 'surfaceValue' => '0', 'surfaceSecondary' => '1:1', 'default' => true]],
]);
$field = null;
try {
    check($service->save($set), json_encode($set->getErrors()));
    $uid = $set->uid;
    check($service->getByUid($uid)?->options === $set->options, 'Option metadata did not round-trip.');
    $restored = $service->getByUid($uid);
    check($restored->createField()->iconSize === 'large' && $restored->createField()->imageSize === 'small' && $restored->createField()->imageFit === 'contain', 'Media settings did not round-trip into the preview field.');
    check($restored->createField()->appearance === $set->appearance, 'Appearance did not round-trip into the preview field.');
    $field = new VisualChoice([
        'name' => 'Button Box option-set test',
        'handle' => $set->handle,
        'optionSource' => 'projectSet',
        'projectSet' => $uid,
        'iconSize' => 'small',
        'imageSize' => 'large',
        'imageFit' => 'contain',
        'appearance' => $set->appearance,
    ]);
    check(Craft::$app->getFields()->saveField($field), json_encode($field->getErrors()));
    $reloadedField = Craft::$app->getFields()->getFieldById($field->id);
    check($reloadedField->getSettings()['iconSize'] === 'small' && $reloadedField->getSettings()['imageSize'] === 'large' && $reloadedField->getSettings()['imageFit'] === 'contain', 'Field media settings were not serialized.');
    check($reloadedField->getSettings()['appearance'] === $set->appearance, 'Field appearance was not serialized.');
    check(str_contains($field->getAppearanceStyle(), '--buttonbox-choice-border-width:0px') && str_contains($field->getAppearanceStyle(), '--buttonbox-choice-radius:0px'), 'Zero appearance overrides were lost.');
    foreach (VisualChoice::PRESENTATIONS as $presentation) {
        $field->presentation = $presentation;
        $html = $field->getInputHtml(null, null);
        check(str_contains($html, '--buttonbox-choice-text:#123456') && str_contains($html, '--buttonbox-choice-radius:0px'), 'Appearance missing from ' . $presentation);
        if (in_array($presentation, ['tile', 'card'], true)) {
            check(str_contains($html, '--buttonbox-visual-columns:3'), 'Appearance replaced grid columns.');
        }
    }
    $field->presentation = 'segmented';
    foreach ([['size' => 'huge'], ['textColor' => 'red;display:none'], ['borderWidth' => '-1'], ['radius' => '101'], ['showLabels' => 'invalid'], ['labelTooltips' => 'invalid'], ['labelTooltips' => '']] as $appearance) {
        $invalidAppearance = new VisualChoice(['appearance' => $appearance]);
        check(!$invalidAppearance->validate(['appearance']), 'Invalid appearance accepted.');
        check($invalidAppearance->getAppearanceStyle() === '', 'Invalid appearance rendered CSS.');
    }
    $defaults = new VisualChoice(['appearance' => ['textColor' => '', 'borderWidth' => '', 'radius' => '']]);
    check($defaults->validate(['appearance']) && !str_contains($defaults->getAppearanceStyle(), '--buttonbox-choice-radius:'), 'Empty appearance did not restore defaults.');
    $invalidMedia = new VisualChoice(['iconSize' => 'huge', 'imageSize' => 'huge', 'imageFit' => 'stretch']);
    check(!$invalidMedia->validate(['iconSize', 'imageSize', 'imageFit']) && count($invalidMedia->getErrors()) === 3, 'Invalid media settings accepted.');
    $ratioStyle = ButtonBox::$plugin->getOptions()->getSurfaceStyle(['surface' => ['mode' => 'ratio', 'value' => '1:100']]);
    check(str_contains($ratioStyle, '--buttonbox-visual-ratio-width:1%') && str_contains($ratioStyle, '--buttonbox-visual-ratio-height:100%'), 'Tall ratio was not fitted proportionally.');
    check(count($service->getUsages($uid)) === 1, 'Field usage not found.');
    try {
        $service->delete($uid);
        throw new RuntimeException('An in-use set was deleted.');
    } catch (yii\base\InvalidArgumentException $exception) {
        check($service->getByUid($uid) !== null, 'In-use set was not preserved.');
    }
    $set->name = 'Renamed test set';
    $set->handle .= 'Renamed';
    check($service->save($set), 'Could not rename set.');
    check($field->resolveOptions()[0]['value'] === 'zero', 'Renaming broke a field reference.');
    check($field->normalizeValue('zero', null)->surface->radius === 0.0 || $field->normalizeValue('zero', null)->surface->radius === 0, 'Zero-radius metadata was lost.');
    $set->options[0]['label'] = 'Updated zero';
    check($service->save($set), 'Could not update set options.');
    check($field->resolveOptions()[0]['label'] === 'Updated zero', 'Referenced options did not refresh.');

    // Resolving values must not rebuild every option set for each value.
    $builds = 0;
    $countBuild = function() use (&$builds) {
        $builds++;
    };
    yii\base\Event::on(OptionSet::class, OptionSet::EVENT_INIT, $countBuild);
    try {
        for ($i = 0; $i < 20; $i++) {
            $field->normalizeValue('zero', null);
        }
    } finally {
        yii\base\Event::off(OptionSet::class, OptionSet::EVENT_INIT, $countBuild);
    }
    check($builds <= 1, "Option sets were rebuilt for each resolved value ($builds builds).");

    // Changes applied straight to project config, as from a YAML apply, must still be picked up in the same request.
    $setPath = OptionSets::CONFIG_PATH . '.' . $uid;
    $setConfig = ProjectConfig::unpackAssociativeArrays(Craft::$app->getProjectConfig()->get($setPath));
    $setConfig['options'][0]['label'] = 'Applied zero';
    Craft::$app->getProjectConfig()->set($setPath, ProjectConfig::packAssociativeArrays($setConfig));
    check($field->resolveOptions()[0]['label'] === 'Applied zero', 'A project config change to a set was not picked up.');
    $service->getByUid($uid)->options = [];
    check(($field->resolveOptions()[0]['label'] ?? null) === 'Applied zero', 'Changing a returned option set changed the resolved options.');

    $removable = new OptionSet(['name' => 'Removable', 'handle' => 'buttonBoxRemovable' . bin2hex(random_bytes(5)), 'options' => [['label' => 'Gone', 'value' => 'gone']]]);
    check($service->save($removable), json_encode($removable->getErrors()));
    $removableField = new VisualChoice(['optionSource' => 'projectSet', 'projectSet' => $removable->uid]);
    check($removableField->resolveOptions()[0]['value'] === 'gone', 'A new set did not resolve.');
    $service->delete($removable->uid);
    check($removableField->resolveOptions() === [] && ButtonBox::$plugin->getOptions()->getProjectSet($removable->uid) === null, 'A deleted set still resolved.');

    $configuredSets = ButtonBox::$plugin->getSettings()->optionSets;
    ButtonBox::$plugin->getSettings()->optionSets = ['buttonBoxConfigured' => ['label' => 'Configured', 'options' => [['label' => 'Config', 'value' => 'config']]]];
    try {
        $configuredField = new VisualChoice(['optionSource' => 'projectSet', 'projectSet' => 'buttonBoxConfigured']);
        check($configuredField->resolveOptions()[0]['value'] === 'config' && $configuredField->validate(['projectSet']), 'A config-file set did not resolve.');
        check(ButtonBox::$plugin->getOptions()->getProjectSet($uid)['label'] === $set->name, 'A project set did not resolve alongside config-file sets.');

        // Pages must keep loading while a config-file set is malformed, but settings must not save against it.
        foreach (['brand', 5, null] as $malformed) {
            ButtonBox::$plugin->getSettings()->optionSets = ['buttonBoxMalformed' => ['label' => 'Malformed', 'options' => $malformed]];
            $malformedField = new VisualChoice(['optionSource' => 'projectSet', 'projectSet' => 'buttonBoxMalformed']);
            check($malformedField->resolveOptions() === [] && $malformedField->normalizeValue('gone', null)->valid === false, 'A malformed config-file set offered options.');
            check(!isset(ButtonBox::$plugin->getOptions()->getProjectSets()['buttonBoxMalformed']), 'A malformed config-file set reached the settings script.');
            check(!$malformedField->validate(['projectSet']) && str_contains((string)$malformedField->getFirstError('projectSet'), 'config/buttonbox.php'), 'A field was saved against a malformed config-file set.');
        }

        // A config-file set without options can't be saved past, so its error must say where to fix it.
        $broken = clone ButtonBox::$plugin->getSettings();
        $broken->optionSets = ['buttonBoxBroken' => ['label' => 'Broken']];
        check(!$broken->validate() && str_contains((string)$broken->getFirstError('optionSets'), 'config/buttonbox.php'), 'A config-file set without options was not reported.');
    } finally {
        ButtonBox::$plugin->getSettings()->optionSets = $configuredSets;
    }

    $duplicate = new OptionSet(['name' => 'Duplicate', 'handle' => $set->handle, 'options' => $set->options]);
    check(!$service->save($duplicate) && $duplicate->hasErrors('handle'), 'Duplicate handle accepted.');
    $invalid = new OptionSet(['name' => 'Invalid', 'handle' => 'invalid', 'options' => [
        ['label' => 'One', 'value' => 'same'], ['label' => 'Two', 'value' => 'same'],
    ]]);
    check(!$invalid->validate(), 'Duplicate option values accepted.');
    check(is_string($invalid->options[1]['value']), 'Failed validation corrupted the submitted values.');
    $invalid->options = [['label' => 'Broken', 'value' => 'broken', 'visualType' => 'gradient', 'surfaceValue' => 'invalid', 'surfaceSecondary' => '#fff']];
    check(!$invalid->validate(), 'Invalid gradient accepted.');
    $invalid->options = [['label' => 'Broken', 'value' => 'broken', 'visualType' => 'unknown']];
    check(!$invalid->validate(), 'Unknown visual accepted.');

    $options = [
        ['label' => 'One', 'value' => 'one', 'default' => true],
        ['label' => 'Two', 'value' => 'two', 'default' => true],
    ];
    check(!(new VisualChoice(['options' => $options]))->validate(['options']), 'Single choice accepted multiple defaults.');
    check((new VisualMultiChoice(['options' => $options]))->validate(['options']), 'Multi-choice rejected multiple defaults.');

    $raw = ['label' => 'Shape', 'value' => 'shape', 'visualType' => 'shape', 'surfaceValue' => 0, 'surfaceAngle' => 0, 'icon' => 'star', 'imageUrl' => '/old.png'];
    $resolved = ButtonBox::$plugin->getOptions()->normalizeOptions([$raw])[0];
    check($resolved['surface']['radius'] === 0, 'Zero metadata lost.');
    check($resolved['icon'] === null && $resolved['imageUrl'] === '', 'Inactive visual metadata leaked into rendering.');
    check($raw['icon'] === 'star' && $raw['imageUrl'] === '/old.png', 'Inactive editor metadata was erased.');
    $rounded = ButtonBox::$plugin->getOptions()->normalizeOptions([['label' => 'Rounded', 'value' => 'rounded', 'visualType' => 'shape', 'surfaceValue' => '8', 'surfaceSecondary' => '']])[0];
    $roundedSurface = (new VisualChoice(['options' => [$rounded]]))->normalizeValue('rounded', null)->surface;
    check($roundedSurface->radius === 8.0 && $roundedSurface->aspectRatio === null, 'A blank editor aspect ratio was not read as null.');

    $html = (new VisualChoice(['options' => [['label' => 'A', 'value' => 'a', 'default' => '', 'disabled' => '']]]))->getOptionEditorHtml();
    check(str_contains($html, 'data-bb-row-template') && str_contains($html, '<pk-editable-table'), 'Editable option table not rendered.');
    check(!str_contains($html, 'checked=""'), 'Empty checkbox values rendered as checked.');
    echo "Button Box option-set integration tests passed.\n";
} finally {
    if ($field?->id) {
        Craft::$app->getFields()->deleteField($field);
    }
    if ($set->uid && $service->getByUid($set->uid)) {
        $service->delete($set->uid);
    }
}

// A global set and its option set can arrive in the same deployment, and Craft creates the global set first.
$projectConfig = Craft::$app->getProjectConfig();
$handle = 'buttonBoxDeployed' . bin2hex(random_bytes(5));
$deployedSet = new OptionSet(['name' => 'Deployed', 'handle' => $handle, 'options' => [['label' => 'Light', 'value' => 'light'], ['label' => 'Dark', 'value' => 'dark', 'default' => true]]]);
check($service->save($deployedSet), json_encode($deployedSet->getErrors()));
$deployedFields = [];
foreach ([VisualChoice::class, VisualMultiChoice::class] as $class) {
    $deployedFields[] = $deployedField = new $class(['name' => 'Deployed', 'handle' => $handle . count($deployedFields), 'optionSource' => 'projectSet', 'projectSet' => $deployedSet->uid]);
    check(Craft::$app->getFields()->saveField($deployedField), json_encode($deployedField->getErrors()));
}
$globalSet = new GlobalSet(['name' => 'Deployed', 'handle' => $handle]);
$layout = new FieldLayout(['type' => GlobalSet::class]);
$layout->setTabs([['name' => 'Content', 'elements' => array_map(fn($field) => new CustomField($field), $deployedFields)]]);
$globalSet->setFieldLayout($layout);
check(Craft::$app->getGlobals()->saveSet($globalSet), json_encode($globalSet->getErrors()));
$projectConfig->flush();
$folderName = $projectConfig->folderName;
$deployedPath = Craft::getAlias('@storage') . '/runtime/' . $handle;
$removeDeployed = function() use ($handle, $service, $deployedSet, $projectConfig) {
    if ($globalSet = GlobalSet::find()->handle($handle)->one()) {
        Craft::$app->getGlobals()->deleteSet($globalSet);
        Craft::$app->getElements()->deleteElement($globalSet, true);
    }
    foreach ([0, 1] as $index) {
        if ($field = Craft::$app->getFields()->getFieldByHandle($handle . $index)) {
            Craft::$app->getFields()->deleteField($field);
        }
    }
    if ($service->getByUid($deployedSet->uid)) {
        $service->delete($deployedSet->uid);
    }
    $projectConfig->flush();
};
try {
    FileHelper::copyDirectory(Craft::$app->getPath()->getProjectConfigPath(), $deployedPath);
    $removeDeployed();
    check(!GlobalSet::find()->handle($handle)->status(null)->trashed(null)->exists() && $service->getByUid($deployedSet->uid) === null, 'The deployed fixtures were not removed.');

    // The set can also be live already, without the option that's now its default.
    check($service->save(new OptionSet(['uid' => $deployedSet->uid, 'name' => 'Deployed', 'handle' => $handle, 'options' => [['label' => 'Light', 'value' => 'light']]])), 'The older option set was not saved.');
    $projectConfig->flush();

    // Code can also save a set of its own while Craft is applying YAML.
    $savedDuringApply = null;
    $saveDuringApply = function() use (&$savedDuringApply, $service, $handle, $projectConfig) {
        $set = new OptionSet(['name' => 'Saved during apply', 'handle' => $handle . 'During', 'options' => [['label' => 'One', 'value' => 'one']]]);
        $service->save($set);
        $savedDuringApply = $service->getByUid($set->uid);
        $projectConfig->remove(OptionSets::CONFIG_PATH . '.' . $set->uid);
    };
    Event::on(Globals::class, Globals::EVENT_AFTER_SAVE_GLOBAL_SET, $saveDuringApply);
    $projectConfig->folderName = '../storage/runtime/' . $handle;
    $projectConfig->applyExternalChanges();
    Event::off(Globals::class, Globals::EVENT_AFTER_SAVE_GLOBAL_SET, $saveDuringApply);
    check($savedDuringApply !== null, 'An option set saved while YAML was being applied could not be read back.');
    $projectConfig->folderName = $folderName;
    $deployed = GlobalSet::find()->handle($handle)->one();
    check($deployed?->getFieldValue($handle . '0')?->value === 'dark', 'A deployed global set lost its Visual Choice default.');
    check(array_map(fn($option) => $option->value, iterator_to_array($deployed->getFieldValue($handle . '1'))) === ['dark'], 'A deployed global set lost its Visual Multi-Choice default.');
} finally {
    $projectConfig->folderName = $folderName;
    $removeDeployed();
    FileHelper::removeDirectory($deployedPath);
}
