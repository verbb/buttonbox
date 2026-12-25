<?php

use craft\elements\Entry;
use craft\events\DefineInputOptionsEvent;
use craft\fields\BaseOptionsField;
use craft\services\Deprecator;
use craft\web\Request;
use verbb\buttonbox\ButtonBox;
use verbb\buttonbox\fields\Buttons;
use verbb\buttonbox\fields\Colours;
use verbb\buttonbox\fields\Stars;
use verbb\buttonbox\fields\TextSize;
use verbb\buttonbox\fields\Triggers;
use verbb\buttonbox\fields\Width;
use verbb\buttonbox\fields\WidthChoice;
use verbb\buttonbox\helpers\Compatibility;
use verbb\buttonbox\web\assets\cp\ButtonBoxAsset;
use verbb\buttonbox\web\assets\cp\LegacyAsset;
use verbb\buttonbox\web\assets\cp\SettingsAsset;
use verbb\buttonbox\web\assets\cp\TriggersSettingsAsset;
use yii\base\Event;
use yii\i18n\MessageSource;

require __DIR__ . '/support/isolated.php';

$suite->test('Released Width identity, settings, markup and saved content remain independent', function() use ($suite) {
    $rows = [['label' => 'Narrow', 'value' => 'narrow', 'default' => true], ['label' => 'Full', 'value' => 'full', 'default' => false]];
    $legacy = ButtonBoxFixtures::field(Width::class, ['options' => $rows]);
    $suite->same($rows, $legacy->options, 'Legacy options were rewritten.');
    $suite->check(!array_key_exists('appearance', $legacy->getSettings()), 'Legacy settings gained modern options.');
    $suite->check(!str_contains($legacy->getSettingsHtml(), 'pk-editable-table'), 'Legacy settings switched editor.');
    $html = $legacy->getInputHtml($legacy->normalizeValue('full', null), null);
    $suite->check(str_contains($html, 'buttonbox-width  btngroup') && !str_contains($html, 'buttonbox-width-field'), 'Legacy input switched presentation.');
    $suite->same('String', $legacy->getContentGqlType()['type']->name);
    $section = ButtonBoxFixtures::section([$legacy]);
    $entry = ButtonBoxFixtures::entry($section, [$legacy->handle => 'full']);
    ButtonBoxFixtures::save($entry);
    ButtonBoxFixtures::assertFreshProcess([['id' => $entry->id, 'handle' => $legacy->handle, 'class' => Width::class, 'stored' => 'full', 'serialized' => 'full']]);
    $replacement = ButtonBox::$plugin->getConversions()->createReplacement($legacy);
    $suite->check($replacement instanceof WidthChoice, 'Opt-in Width conversion targets the wrong class.');
    $suite->same([50.0, 100.0], array_column($replacement->getWidthOptions(), 'percentage'));
    $suite->same(['narrow', 'full'], array_column($replacement->getWidthOptions(), 'value'));
    $suite->check(str_contains(Width::displayName(), '(Legacy)') && !str_contains(WidthChoice::displayName(), '(Legacy)'), 'Field picker identities are not distinct.');
    ButtonBox::$plugin->getConversions()->convert($legacy->handle);
    ButtonBoxFixtures::assertFreshProcess([['id' => $entry->id, 'handle' => $legacy->handle, 'class' => WidthChoice::class, 'stored' => 'full', 'serialized' => 'full']]);
});

$suite->test('Pre-release Width settings survive without changing the legacy input', function() use ($suite) {
    $settings = ['displayStyle' => 'samples', 'labelDisplay' => 'all', 'showTooltips' => false, 'appearance' => ['size' => 'small']];
    $legacy = ButtonBoxFixtures::field(Width::class, $settings + ['options' => [['label' => 'Half', 'value' => 'half', 'percentage' => 50, 'default' => true], ['label' => 'Full', 'value' => 'full', 'percentage' => 100, 'default' => false]]]);
    foreach ($settings as $key => $value) $suite->same($value, $legacy->getSettings()[$key]);
    $reloaded = Craft::$app->getFields()->getFieldById($legacy->id);
    foreach ($settings as $key => $value) $suite->same($value, $reloaded->getSettings()[$key]);
    $suite->check(!str_contains($reloaded->getSettingsHtml(), 'pk-editable-table'), 'Pre-release settings enabled the modern editor.');
    $replacement = ButtonBox::$plugin->getConversions()->createReplacement($reloaded);
    foreach ($settings as $key => $value) $suite->same($value, $replacement->getSettings()[$key]);
});

$suite->test('Legacy assets never pull in modern input or settings code', function() use ($suite) {
    $view = Craft::$app->getView();
    $view->assetBundles = [];
    $field = new Width(['handle' => 'width', 'options' => [['label' => 'Full', 'value' => 'full', 'default' => true]]]);
    $field->getInputHtml($field->normalizeValue('full', null), null);
    $suite->check(isset($view->assetBundles[LegacyAsset::class]) && !isset($view->assetBundles[ButtonBoxAsset::class]) && !isset($view->assetBundles[SettingsAsset::class]), 'Legacy input loads the modern runtime.');
    $suite->check(!isset($view->assetBundles[TriggersSettingsAsset::class]), 'Legacy input loads Triggers settings.');
    $view->assetBundles = [];
    $modern = new WidthChoice(['handle' => 'modernWidth']);
    $modern->getInputHtml($modern->normalizeValue('50', null), null);
    $suite->check(isset($view->assetBundles[ButtonBoxAsset::class]) && !isset($view->assetBundles[LegacyAsset::class]) && !isset($view->assetBundles[SettingsAsset::class]), 'Modern input loads unrelated assets.');
    $modern->getSettingsHtml();
    $suite->check(isset($view->assetBundles[SettingsAsset::class]), 'Modern settings are missing their runtime.');
});

$suite->test('Only element CP inputs emit non-throwing legacy deprecations', function() use ($suite) {
    $originalRequest = Craft::$app->getRequest();
    $originalDeprecator = Craft::$app->getDeprecator();
    $deprecator = new Deprecator(['throwExceptions' => true]);
    Craft::$app->set('deprecator', $deprecator);
    $request = new Request(['isCpRequest' => false, 'scriptFile' => __FILE__, 'scriptUrl' => '/index.php']);
    Craft::$app->set('request', $request);
    try {
        $entry = new Entry();
        foreach ([Buttons::class, Colours::class, TextSize::class, Stars::class, Triggers::class, Width::class] as $index => $class) {
            $settings = ['name' => 'Legacy notice ' . $index, 'handle' => 'legacyNotice' . $index, 'uid' => craft\helpers\StringHelper::UUID()];
            if ($class !== Stars::class) $settings['options'] = [['label' => 'One', 'value' => 'one', 'default' => true, 'type' => 'link', 'showLabel' => true, 'imageUrl' => '', 'newWindow' => false, 'cssColour' => '#000000', 'pxVal' => 16]];
            $field = new $class($settings);
            $request->setIsCpRequest(false);
            $field->getInputHtml($field->normalizeValue('one', $entry), $entry);
            $suite->same($index, count($deprecator->getRequestLogs()), 'Frontend input emitted a notice.');
            $request->setIsCpRequest(true);
            $field->getInputHtml($field->normalizeValue('one', null), null);
            $suite->same($index, count($deprecator->getRequestLogs()), 'Settings preview emitted a notice.');
            $field->getInputHtml($field->normalizeValue('one', $entry), $entry);
            $suite->same($index + 1, count($deprecator->getRequestLogs()), 'Element input did not emit its notice.');
            $field->getInputHtml($field->normalizeValue('one', $entry), $entry);
            $suite->same($index + 1, count($deprecator->getRequestLogs()), 'Repeated input duplicated its notice.');
            $suite->same(true, $deprecator->throwExceptions, 'Global deprecation policy changed.');
        }
        $suite->check($deprecator->getTotalLogs() >= 6, 'Strict-mode notices were not stored.');
        $modern = new WidthChoice(['handle' => 'modernWidth']);
        $modern->getInputHtml($modern->normalizeValue('50', $entry), $entry);
        $suite->same(6, count($deprecator->getRequestLogs()), 'Modern field emitted a legacy notice.');
    } finally {
        Craft::$app->set('request', $originalRequest);
        Craft::$app->set('deprecator', $originalDeprecator);
    }
});

$suite->test('Legacy settings notices show the full conversion command', function() use ($suite) {
    $command = '<code>php craft buttonbox/convert/field &lt;handle&gt;</code>';
    $suite->check(str_contains(Compatibility::settingsNotice('Visual Choice'), $command), 'The notice dropped the conversion command placeholder.');
    $field = new Buttons(['handle' => 'legacyNoticeButtons', 'options' => [['label' => 'One', 'value' => 'one', 'default' => true, 'showLabel' => true, 'imageUrl' => '']]]);
    $suite->check(str_contains($field->getSettingsHtml(), $command), 'Legacy field settings dropped the conversion command placeholder.');
});

$suite->test('Legacy field settings hold the stored options, and show Craft\'s errors', function() use ($suite) {
    $rows = fn(string $label) => [
        ['label' => 'Left', 'value' => 'left', 'default' => true, 'showLabel' => true, 'imageUrl' => '', 'imageAlign' => 'left', 'type' => 'link', 'newWindow' => false, 'cssColour' => 'e11d48', 'pxVal' => 12],
        ['label' => $label, 'value' => 'right', 'default' => false, 'showLabel' => true, 'imageUrl' => '', 'imageAlign' => 'left', 'type' => 'link', 'newWindow' => false, 'cssColour' => '', 'pxVal' => ''],
    ];
    // Translate every site message, as a translated control panel would.
    $i18n = Craft::$app->getI18n();
    $source = $i18n->translations['site'] ?? null;
    $i18n->translations['site'] = new class extends MessageSource {
        public function translate($category, $message, $language) { return 'Translated ' . $message; }
    };
    $define = function(DefineInputOptionsEvent $event): void {
        array_pop($event->options);
        $event->options[] = ['label' => 'Added', 'value' => 'added'] + $event->options[0];
    };
    Event::on(BaseOptionsField::class, BaseOptionsField::EVENT_DEFINE_OPTIONS, $define);
    try {
        foreach ([Buttons::class, Colours::class, TextSize::class, Triggers::class, Width::class] as $class) {
            $html = (new $class(['handle' => 'legacySettings', 'options' => $rows('Right')]))->getSettingsHtml();
            $suite->check(str_contains($html, '>Left</textarea>') && !str_contains($html, 'Translated'), 'Settings show translated labels: ' . $class);
            $suite->check(str_contains($html, '>Right</textarea>') && !str_contains($html, '>Added</textarea>'), 'Settings show options from an event: ' . $class);
            if ($class === Colours::class) $suite->check(str_contains($html, '#e11d48'), 'A colour lost its #.');

            // Craft marks a repeated label by replacing it with an array.
            $repeated = new $class(['name' => 'Legacy settings', 'handle' => 'legacySettings', 'options' => $rows('Left')]);
            $suite->check(!$repeated->validate(['options']), 'A repeated label was accepted: ' . $class);
            $suite->check(str_contains($repeated->getSettingsHtml(), Craft::t('app', 'All option labels must be unique.')), 'A repeated label is not explained: ' . $class);

            $suite->check(str_contains((new $class(['handle' => 'legacySettings']))->getSettingsHtml(), 'options[0][label]'), 'Settings without options have no blank row: ' . $class);
            $suite->check(str_contains((new $class(['handle' => 'legacySettings', 'options' => [['label' => 'Only', 'value' => 'only']]]))->getSettingsHtml(), '>Only</textarea>'), 'An option with only a label and value is missing: ' . $class);
        }
    } finally {
        Event::off(BaseOptionsField::class, BaseOptionsField::EVENT_DEFINE_OPTIONS, $define);
        if ($source) $i18n->translations['site'] = $source; else unset($i18n->translations['site']);
    }
});

$triggerHtml = function(array $rows, string $title = 'Example'): string {
    $option = ['default' => false, 'showLabel' => true, 'imageUrl' => '', 'newWindow' => false];
    $field = new Triggers(['handle' => 'triggers', 'options' => array_map(fn(array $row) => $row + $option, $rows)]);
    $entry = new Entry(['title' => $title]);

    return $field->getInputHtml($field->normalizeValue(null, $entry), $entry);
};

$suite->test('Legacy Stars settings explain a star count that is refused', function() use ($suite) {
    foreach ([1, 0, '', 'five'] as $count) {
        $field = new Stars(['name' => 'Stars', 'handle' => 'stars', 'totalStars' => $count]);
        $suite->check(!$field->validate(), 'A star count was accepted: ' . json_encode($count));
        $suite->check(str_contains($field->getSettingsHtml(), $field->getFirstError('totalStars')), 'The settings do not say why a star count was refused: ' . json_encode($count));
    }
    $field = new Stars(['name' => 'Stars', 'handle' => 'stars', 'totalStars' => 5]);
    $suite->check($field->validate() && !str_contains($field->getSettingsHtml(), 'class="errors"'), 'A valid star count shows an error.');
});

$suite->test('Triggers output decoded links with element tags parsed, and JavaScript as written', function() use ($suite, $triggerHtml) {
    $html = $triggerHtml([
        ['label' => 'Open', 'value' => '/preview/{title}', 'type' => 'link'],
        ['label' => 'Run', 'value' => 'runTrigger(1)', 'type' => 'js'],
        ['label' => 'Block', 'value' => 'if (a) { go(); }', 'type' => 'js'],
        ['label' => 'Function', 'value' => 'function run() { go(); }', 'type' => 'js'],
        ['label' => 'Tag', 'value' => "go('{title}')", 'type' => 'js'],
    ], "x');alert(1);//");
    $suite->check(!str_contains($html, 'base64:'), 'Triggers output encoded option values.');
    $suite->check(str_contains($html, 'href="/preview/x&#039;);alert(1);//"'), 'Trigger links did not parse element tags.');
    $suite->check(str_contains($html, 'onclick="runTrigger(1)"'), 'Trigger JavaScript was not output.');
    $suite->check(str_contains($html, 'onclick="if (a) { go(); }"'), 'Trigger JavaScript blocks were not output as written.');
    $suite->check(str_contains($html, 'onclick="function run() { go(); }"'), 'Trigger JavaScript functions were not output as written.');
    $suite->check(str_contains($html, 'onclick="go(&#039;{title}&#039;)"'), 'Trigger JavaScript received element values.');
});

$suite->test('Triggers links reject invalid templates and unsafe schemes', function() use ($suite, $triggerHtml) {
    $suite->check(str_contains($triggerHtml([['label' => 'Open', 'value' => '/x/{{ oops', 'type' => 'link']]), 'href="#"'), 'An invalid link template was not replaced.');
    $suite->check(str_contains($triggerHtml([['label' => 'Open', 'value' => '{% if %}', 'type' => 'link']]), 'href="#"'), 'An invalid link tag was not replaced.');

    foreach (['javascript:alert(1)', ' JavaScript:alert(1)', "java\tscript:alert(1)", 'data:text/html,x', 'vbscript:x'] as $title) {
        $html = $triggerHtml([['label' => 'Open', 'value' => '{title}', 'type' => 'link']], $title);
        $suite->check(str_contains($html, 'href="#"'), 'An unsafe link was not replaced: ' . $title);
    }

    $suite->check(str_contains($triggerHtml([['label' => 'Open', 'value' => 'javascript:alert(1)', 'type' => 'link']]), 'href="#"'), 'A configured unsafe link was not replaced.');
    $suite->check(str_contains($triggerHtml([['label' => 'Open', 'value' => 'https://example.test/{title}', 'type' => 'link']]), 'href="https://example.test/Example"'), 'A safe link was replaced.');
});

$suite->test('Empty Colours and Text Size fields without a default post a blank option', function() use ($suite) {
    $fields = [
        new Colours(['handle' => 'blankColours', 'options' => [['label' => 'Red', 'value' => 'red', 'cssColour' => 'F00', 'default' => false], ['label' => 'Blue', 'value' => 'blue', 'cssColour' => '00F', 'default' => false]]]),
        new TextSize(['handle' => 'blankTextSize', 'options' => [['label' => 'Small', 'value' => 'small', 'pxVal' => 12, 'default' => false], ['label' => 'Large', 'value' => 'large', 'pxVal' => 24, 'default' => false]]]),
    ];

    foreach ($fields as $field) {
        $html = $field->getInputHtml($field->normalizeValue(null, null), null);
        $suite->check(str_contains($html, '<option value="__blank__" selected></option>'), 'An empty legacy field did not select a blank option.');
        $suite->same('', $field->serializeValue($field->normalizeValue('__blank__', null), null), 'The blank option did not save as empty.');

        $html = $field->getInputHtml($field->normalizeValue($field->options[1]['value'], null), null);
        $suite->check(!str_contains($html, '__blank__'), 'A legacy field with a value gained a blank option.');

        $options = $field->options;
        array_unshift($options, ['label' => 'None', 'value' => '', 'default' => false] + array_intersect_key($options[0], ['cssColour' => true, 'pxVal' => true]));
        $field->options = $options;
        $html = $field->getInputHtml($field->normalizeValue(null, null), null);
        $suite->check(!str_contains($html, '__blank__'), 'A legacy field with an empty option gained a second blank option.');
        array_shift($options);

        $options[1]['default'] = true;
        $field->options = $options;
        $html = $field->getInputHtml($field->normalizeValue(null, null), null);
        $suite->check(!str_contains($html, '__blank__'), 'A legacy field with a default gained a blank option.');
    }
});

$suite->finish();
