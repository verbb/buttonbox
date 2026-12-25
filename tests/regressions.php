<?php

use craft\elements\Entry;
use craft\fields\data\ColorData;
use craft\fields\data\MultiOptionsFieldData;
use craft\fields\data\OptionData as CraftOptionData;
use craft\fields\data\SingleOptionFieldData;
use verbb\buttonbox\ButtonBox;
use verbb\buttonbox\fields\ActionLinks;
use verbb\buttonbox\fields\Colours;
use verbb\buttonbox\fields\data\MultiVisualOptionData;
use verbb\buttonbox\fields\Position;
use verbb\buttonbox\fields\Rating;
use verbb\buttonbox\fields\VisualChoice;
use verbb\buttonbox\fields\VisualMultiChoice;
use verbb\buttonbox\fields\WidthChoice;
use yii\validators\Validator;

require ($argv[1] ?? throw new RuntimeException('Pass a Craft application path.')) . '/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->init();
require __DIR__ . '/support/Suite.php';
$suite = new ButtonBoxTestSuite();
$existing = new Entry(['id' => 123, 'siteSettingsId' => 123]);
$existing->setIsFresh(false);

foreach ([['one', 'removed'], ['removed'], ['0', 'removed', 'one']] as $values) {
    $suite->test('Multi-choice retains unavailable identities: ' . json_encode($values), function() use ($suite, $values, $existing) {
        $field = new VisualMultiChoice(['options' => [['label' => 'One', 'value' => 'one'], ['label' => 'Zero', 'value' => '0']]]);
        $normalized = $field->normalizeValue($values, $existing);
        $stored = $field->serializeValue($normalized, $existing);
        $expected = array_values(array_filter(['one', '0'], fn($value) => in_array($value, $values, true)));
        $expected[] = 'removed';
        $suite->same($expected, $stored);
        $restored = iterator_to_array($field->normalizeValue($stored, $existing));
        $suite->same('removed', end($restored)->value);
        $suite->same(false, end($restored)->valid);
    });
}
$suite->test('Stored disabled choices stay on their configured option, and only removed values get a stand-in', function() use ($suite, $existing) {
    $options = [['label' => 'Editorial', 'value' => 'editorial'], ['label' => 'Retired', 'value' => 'retired', 'disabled' => true, 'explanation' => 'Retired in 2026']];
    $retired = 'base64:' . base64_encode('retired');
    foreach ([
        [new VisualChoice(['handle' => 'choice', 'presentation' => 'segmented', 'options' => $options]), 'retired', 'removed'],
        [new VisualMultiChoice(['handle' => 'multi', 'presentation' => 'chip', 'options' => $options]), ['editorial', 'retired'], ['removed']],
    ] as [$field, $raw, $removed]) {
        $html = $field->getInputHtml($field->normalizeValue($raw, $existing), $existing);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $inputs = (new DOMXPath($dom))->query('//input[@value="' . $retired . '"]');
        $suite->check(!str_contains($html, 'Unavailable:'), $field::class . ' showed a disabled choice as removed.');
        $suite->same(1, $inputs->length, $field::class . ' duplicated the disabled choice.');
        $suite->check($inputs->item(0)->hasAttribute('checked') && !$inputs->item(0)->hasAttribute('disabled'), $field::class . ' did not keep the stored disabled choice selected and submitted.');
        $suite->check(str_contains($inputs->item(0)->parentNode->getAttribute('class'), 'is-invalid'), $field::class . ' did not flag the stored disabled choice.');
        $suite->check(!$inputs->item(0)->parentNode->hasAttribute('aria-disabled'), $field::class . ' announced the stored disabled choice as disabled while it can be changed.');
        $suite->check(str_contains($html, 'Retired in 2026'), $field::class . ' lost the unavailable reason.');
        $static = $field->getStaticHtml($field->normalizeValue($raw, $existing), $existing);
        $suite->check(!str_contains($static, 'Unavailable:') && !preg_match('/<input(?![^>]*\bdisabled\b)[^>]*buttonbox-visual__input/', $static), $field::class . ' static output became interactive.');
        $suite->check(str_contains($field->getInputHtml($field->normalizeValue($removed, $existing), $existing), 'Unavailable: removed'), $field::class . ' lost the removed-value stand-in.');
    }
});
$suite->test('Multi-choice retains Craft option order, deduplication and empty storage', function() use ($suite, $existing) {
    $field = new VisualMultiChoice(['options' => [['label' => 'One', 'value' => 'one'], ['label' => 'Two', 'value' => 'two']]]);
    $suite->same(['one', 'two', 'removed'], $field->serializeValue($field->normalizeValue(['two', 'one', 'one', 'removed', 'removed'], $existing), $existing));
    $suite->same(null, $field->serializeValue($field->normalizeValue([], $existing), $existing));
    $suite->same(1, count($field->normalizeValue(['one', 'one'], $existing)), 'Duplicate identities must not count as multiple selections.');
});
$suite->test('Choices read values carried over from Craft option and colour fields', function() use ($suite, $existing) {
    // Craft passes the old field's value object to the new field when an entry changes type.
    $options = [['label' => 'Red label', 'value' => 'red'], ['label' => 'Blue label', 'value' => 'blue'], ['label' => 'Hex', 'value' => '#ff0000']];
    $field = new VisualChoice(['handle' => 'choice', 'options' => $options]);
    foreach ([
        'red' => new SingleOptionFieldData('Red label', 'red', true, true),
        '#ff0000' => new ColorData('#ff0000'),
    ] as $expected => $carried) {
        $value = $field->normalizeValue($carried, $existing);
        $suite->same($expected, $value->value, 'A carried ' . $carried::class . ' was not read as its value.');
        $suite->check($value->valid, 'A carried ' . $carried::class . ' became an unavailable value.');
    }
    $blank = $field->normalizeValue(new SingleOptionFieldData(null, null, true, false), $existing);
    $suite->check($blank->value === null, 'A carried blank option became a value.');
    $multi = new VisualMultiChoice(['handle' => 'multi', 'options' => $options]);
    $suite->same(['red'], $multi->serializeValue($multi->normalizeValue(new SingleOptionFieldData('Red label', 'red', true, true), $existing), $existing));
    $carried = new MultiOptionsFieldData([new CraftOptionData('Red label', 'red', true), new CraftOptionData('Blue label', 'blue', true)]);
    $suite->same(['red', 'blue'], $multi->serializeValue($multi->normalizeValue($carried, $existing), $existing));
});
$suite->test('Rating applies defaults only to missing fresh values', function() use ($suite, $existing) {
    $field = new Rating(['defaultValue' => 3]);
    $suite->same(3, $field->normalizeValue(null, null));
    $suite->same(null, $field->normalizeValue(null, $existing));
    foreach (['', 0, '0'] as $empty) {
        $suite->same(null, $field->normalizeValue($empty, null), 'Explicit clear must not reapply a default.');
        $suite->same(null, $field->normalizeValue($empty, $existing));
    }
});
foreach (['2.9', 2.9, 'not-a-rating', true, [], '999999999999999999999999999'] as $raw) {
    $suite->test('Rating rejects invalid input ' . json_encode($raw), function() use ($suite, $existing, $raw) {
        $field = new Rating(['max' => 5]);
        $normalized = $field->normalizeValue($raw, $existing);
        $rule = $field->getElementValidationRules()[0];
        $type = array_shift($rule);
        $validator = Validator::createValidator($type, new Entry(), ['rating'], $rule);
        $suite->check($normalized !== null && !$validator->validate($normalized), 'Invalid input became a valid integer or empty value.');
    });
}
$suite->test('Rating accepts integer identities and rejects out-of-range values', function() use ($suite, $existing) {
    $field = new Rating(['max' => 5]);
    foreach ([1, '1', 5, '5'] as $raw) {
        $suite->same((int)$raw, $field->normalizeValue($raw, $existing));
    }
    $suite->same(-1, $field->normalizeValue('-1', $existing));
    $suite->same(6, $field->normalizeValue('6', $existing));
});
$suite->test('Editor rows with a blank angle save with the rendered default angle', function() use ($suite) {
    $row = ['surfaceValue' => '#2563eb', 'surfaceSecondary' => '#db2777', 'surfaceAngle' => ''];
    $field = new VisualChoice(['name' => 'Angles', 'handle' => 'angles', 'options' => [
        ['label' => 'Split', 'value' => 'split', 'visualType' => 'split'] + $row,
        ['label' => 'Gradient', 'value' => 'gradient', 'visualType' => 'gradient'] + $row,
    ]]);
    $suite->check($field->validate(['options']), 'Blank angles failed validation: ' . json_encode($field->getErrors()));
    $options = $field->resolveOptions();
    $suite->same(90, $options[0]['surface']['angle'] ?? null);
    $suite->same(135, $options[1]['surface']['angle'] ?? null);
});
$suite->test('Element previews encode stored values and labels', function() use ($suite, $existing) {
    $payload = '<img src=x onerror=alert(1)>';
    $options = [['label' => 'Black & <b>white</b>', 'value' => 'mono'], ['label' => 'Plain', 'value' => 'plain']];
    $fields = [
        [new VisualChoice(['options' => $options]), $payload],
        [new VisualMultiChoice(['options' => $options]), [$payload]],
        [new Position(), $payload],
        [new WidthChoice(), $payload],
    ];
    foreach ($fields as [$field, $raw]) {
        $html = $field->getPreviewHtml($field->normalizeValue($raw, $existing), $existing);
        $suite->check(!str_contains($html, '<img'), $field::class . ' output an unencoded value.');
        $suite->check(str_contains($html, '&lt;img'), $field::class . ' lost the stored value.');
    }
    foreach ([[new VisualChoice(['options' => $options]), 'mono'], [new VisualMultiChoice(['options' => $options]), ['mono']]] as [$field, $raw]) {
        $html = $field->getPreviewHtml($field->normalizeValue($raw, $existing), $existing);
        $suite->check(str_contains($html, 'Black &amp; &lt;b&gt;white&lt;/b&gt;'), $field::class . ' did not encode its label.');
    }
    $single = new VisualChoice(['options' => $options]);
    $suite->check(str_contains($single->getPreviewHtml($single->normalizeValue('plain', $existing), $existing), 'Plain'), 'Preview lost a plain label.');
    $rating = new Rating(['max' => 5]);
    $suite->same('3 of 5', $rating->getPreviewHtml(3, $existing));
    foreach ([$payload, 2.5, ['a'], null] as $raw) {
        $suite->same('', $rating->getPreviewHtml($raw, $existing), 'Rating previewed a value that is not a rating.');
    }
});
$suite->test('Element previews draw colour swatches', function() use ($suite, $existing) {
    $options = [
        ['label' => 'White', 'value' => 'white', 'visualType' => 'solid', 'surfaceValue' => '#ffffff'],
        ['label' => 'Fade', 'value' => 'fade', 'visualType' => 'gradient', 'surfaceValue' => '#000000', 'surfaceSecondary' => '#ffffff', 'surfaceAngle' => 90],
        ['label' => 'Ring', 'value' => 'ring', 'visualType' => 'foregroundBackground', 'surfaceValue' => '#111111', 'surfaceSecondary' => '#eeeeee'],
        ['label' => 'Wide', 'value' => 'wide', 'visualType' => 'width', 'surfaceValue' => '50'],
        ['label' => 'Broken', 'value' => 'broken', 'visualType' => 'solid', 'surfaceValue' => 'red;background:url(x)'],
        ['label' => 'Plain', 'value' => 'plain'],
    ];
    $single = new VisualChoice(['options' => $options]);
    $preview = fn(string $raw) => $single->getPreviewHtml($single->normalizeValue($raw, $existing), $existing);
    $suite->check(str_contains($preview('white'), 'background-color: #ffffff') && str_contains($preview('white'), 'White'), 'Solid swatch missing from preview.');
    $suite->check(str_contains($preview('fade'), 'background: linear-gradient(90deg,#000000,#ffffff)'), 'Gradient swatch missing from preview.');
    $suite->check(str_contains($preview('ring'), 'inset 0 0 0 4px #eeeeee'), 'Foreground and background swatch missing from preview.');
    foreach (['wide', 'broken', 'plain'] as $raw) {
        $suite->check(!str_contains($preview($raw), 'color-preview'), 'Drew a swatch for ' . $raw . '.');
    }
    $multi = new VisualMultiChoice(['options' => $options]);
    $html = $multi->getPreviewHtml($multi->normalizeValue(['white', 'plain'], $existing), $existing);
    $suite->check(substr_count($html, 'color-preview') === 1 && str_contains($html, 'White,') && str_contains($html, 'Plain'), 'Multi-choice preview lost a swatch or label.');
    $suite->check((bool)preg_match('/^<div class="[^"]*\bno-truncate\b/', $html), 'Multi-choice swatches would be cut off on element cards.');
    $suite->same('Plain', $multi->getPreviewHtml($multi->normalizeValue(['plain'], $existing), $existing));
    $legacy = new Colours(['options' => [['label' => 'Red', 'value' => 'red', 'cssColour' => 'F00', 'default' => false], ['label' => 'Bad', 'value' => 'bad', 'cssColour' => 'nope;', 'default' => false]]]);
    $suite->check(str_contains($legacy->getPreviewHtml($legacy->normalizeValue('red', $existing), $existing), 'background-color: #ff0000'), 'Legacy colour swatch missing from preview.');
    $suite->check(!str_contains($legacy->getPreviewHtml($legacy->normalizeValue('bad', $existing), $existing), 'color-preview'), 'Legacy preview drew an invalid colour.');
});
$suite->test('Element previews draw the bundled spacing icons', function() use ($suite, $existing) {
    $icons = ['align-left', ...array_column(ButtonBox::$plugin->getGallery()->getPresetIcons(), 'value')];
    $field = new VisualChoice(['options' => array_map(fn($icon) => ['label' => $icon, 'value' => $icon, 'icon' => $icon], $icons)]);

    foreach ($icons as $icon) {
        $value = $field->normalizeValue($icon, $existing);
        $suite->check(str_contains($field->getPreviewHtml($value, $existing), '<svg'), "Preview lost its icon for $icon.");
        $suite->same($icon, $value->icon, 'Previewing changed the option’s icon.');
    }
});

$suite->test('Swatch previews show a label of 0', function() use ($suite, $existing) {
    $options = [
        ['label' => '0', 'value' => 'none', 'visualType' => 'solid', 'surfaceValue' => '#ffffff'],
        ['label' => '1', 'value' => 'single', 'visualType' => 'solid', 'surfaceValue' => '#000000'],
    ];
    $single = new VisualChoice(['options' => $options]);
    $multi = new VisualMultiChoice(['options' => $options]);
    $text = fn($field, $raw) => strip_tags($field->getPreviewHtml($field->normalizeValue($raw, $existing), $existing));
    $suite->same('0', $text($single, 'none'));
    $suite->same('0,1', $text($multi, ['none', 'single']));
    $suite->same('0,removed', $text($multi, ['none', 'removed']), 'A removed value lost its stored identity.');
});
$suite->test('Aspect ratios need two positive dimensions', function() use ($suite) {
    foreach (['16:9' => true, '1.5:1' => true, '0.5:1' => true, '16:0' => false, '0:9' => false, '0.0:1' => false, 'abc:9' => false] as $ratio => $valid) {
        foreach ([VisualChoice::class, VisualMultiChoice::class] as $class) {
            $field = new $class(['name' => 'Ratio', 'handle' => 'ratio', 'options' => [['label' => 'A', 'value' => 'a', 'surface' => ['mode' => 'ratio', 'value' => (string)$ratio]]]]);
            $suite->same($valid, $field->validate(['options']), $class . ' ratio ' . $ratio);
        }
    }
});
$suite->test('Option colours are normalised before validation', function() use ($suite) {
    foreach (['#2563EB' => '#2563eb', '#fff' => '#ffffff', '#FFF' => '#ffffff', 'transparent' => 'transparent'] as $color => $expected) {
        $field = new VisualChoice(['name' => 'Colour', 'handle' => 'colour', 'options' => [['label' => 'A', 'value' => 'a', 'color' => $color]]]);
        $suite->check($field->validate(['options']), 'Rejected colour ' . $color);
        $suite->same($expected, $field->resolveOptions()[0]['color']);
    }
    foreach (['red', '#12', 'rgb(0,0,0)'] as $color) {
        $field = new VisualChoice(['name' => 'Colour', 'handle' => 'colour', 'options' => [['label' => 'A', 'value' => 'a', 'color' => $color]]]);
        $suite->check(!$field->validate(['options']), 'Accepted invalid colour ' . $color);
    }
});
$suite->test('Rating rejects blank colours and still renders fields saved with one', function() use ($suite) {
    foreach (['activeColor', 'inactiveColor'] as $attribute) {
        $field = new Rating(['name' => 'Rating', 'handle' => 'rating', $attribute => '']);
        $html = $field->getInputHtml(3, null);
        $suite->check(str_contains($html, '--buttonbox-rating-active:#f4b638;--buttonbox-rating-inactive:#cdd8e4'), "Blank $attribute did not render the default colour.");
        $suite->check(!$field->validate([$attribute]) && $field->hasErrors($attribute), "Blank $attribute accepted.");
    }
});
$suite->test('Visual choices reject a disabled default and never preselect one', function() use ($suite) {
    $options = [['label' => 'Alpha', 'value' => 'a'], ['label' => 'Bravo', 'value' => 'b', 'default' => '1', 'disabled' => '1']];
    $selected = fn($value) => $value instanceof MultiVisualOptionData ? array_map(fn($option) => $option->value, iterator_to_array($value)) : $value->value;
    foreach ([new VisualChoice(['options' => $options]), new VisualMultiChoice(['options' => $options])] as $field) {
        $suite->check(!$field->validate(['options']) && $field->hasErrors('options'), $field::class . ' accepted a disabled default.');
        $suite->same($field instanceof VisualMultiChoice ? [] : null, $selected($field->normalizeValue(null, null)), $field::class . ' preselected a disabled default.');
        $field->options[1]['disabled'] = '';
        $suite->check($field->validate(['options']), $field::class . ' rejected an enabled default.');
        $suite->same($field instanceof VisualMultiChoice ? ['b'] : 'b', $selected($field->normalizeValue(null, null)), $field::class . ' lost an enabled default.');
    }
});
$suite->test('Option set fields require a chosen set', function() use ($suite) {
    foreach ([VisualChoice::class, VisualMultiChoice::class] as $class) {
        foreach ([null, ''] as $projectSet) {
            $field = new $class(['optionSource' => 'projectSet', 'projectSet' => $projectSet]);
            $suite->check(!$field->validate(['projectSet']) && $field->hasErrors('projectSet'), $class . ' accepted an option set field without a set: ' . var_export($projectSet, true));
        }
        $suite->check((new $class(['optionSource' => 'local', 'projectSet' => null]))->validate(['projectSet']), $class . ' required a set for custom options.');
    }
});
$suite->test('Settings slideouts can place selection limit errors', function() use ($suite) {
    // Slideouts put each error on the element whose key matches, as they don't render the form again.
    $field = new VisualMultiChoice(['name' => 'Limits', 'handle' => 'limits', 'options' => [['label' => 'One', 'value' => 'one']], 'minSelections' => 3, 'maxSelections' => 1]);
    $suite->check(!$field->validate(['minSelections', 'maxSelections']), 'A minimum above the maximum was accepted.');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $field->getSettingsHtml());
    foreach (['minSelections', 'maxSelections'] as $key) {
        $suite->same(1, (new DOMXPath($dom))->query('//*[@id="' . $key . '-field" and @data-error-key="' . $key . '"]')->length, $key);
    }
});

$suite->test('Inputs are described by the field\'s error, instructions, tip and warning', function() use ($suite) {
    $options = [['label' => 'One', 'value' => 'one', 'description' => 'First'], ['label' => 'Two', 'value' => 'two']];
    foreach ([
        new VisualChoice(['presentation' => 'card', 'options' => $options]),
        new VisualMultiChoice(['presentation' => 'card', 'options' => $options]),
        new VisualChoice(['presentation' => 'dropdown', 'options' => $options]),
        new Position(),
        new WidthChoice(),
        new Rating(),
    ] as $field) {
        $field->handle = 'described';
        $described = function(?string $describedBy) use ($field): array {
            $field->describedBy = $describedBy;
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $field->getInputHtml($field->normalizeValue(null, null), null));
            $ids = [];
            // The dropdown's own button is out of reach of ids on the page, so the group around it carries them.
            foreach ((new DOMXPath($dom))->query('//input[@type="radio" or @type="checkbox"] | //buttonbox-dropdown[not(@aria-describedby) or (@role="group" and @aria-label)]') as $control) {
                $ids[] = array_filter(explode(' ', $control->getAttribute('aria-describedby')));
            }
            if ($ids === []) throw new RuntimeException($field::class . ' has no controls to describe.');

            return $ids;
        };
        foreach ($described('field-errors field-instructions') as $ids) {
            $suite->same(['field-errors', 'field-instructions'], array_slice($ids, 0, 2), $field::class);
        }
        foreach ($described(null) as $ids) {
            $suite->check(!array_filter($ids, fn($id) => str_starts_with($id, 'field-')) && count($ids) <= 1, $field::class . ' describes its inputs with nothing to say.');
        }
    }
});

$suite->test('Settings submitted before the settings script has run keep what is stored', function() use ($suite) {
    // What a browser submits from the settings as they're first rendered.
    $submitted = function(string $html): array {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . preg_replace('/<template.*?<\/template>/s', '', $html));
        $pairs = [];
        foreach ((new DOMXPath($dom))->query('//input[@name and not(@disabled)] | //select[@name and not(@disabled)]') as $control) {
            if (in_array($control->getAttribute('type'), ['radio', 'checkbox'], true) && !$control->hasAttribute('checked')) continue;
            $value = $control->getAttribute('value');
            if ($control->nodeName === 'select') {
                foreach ($control->getElementsByTagName('option') as $option) if ($option->hasAttribute('selected')) $value = $option->getAttribute('value');
            }
            $pairs[] = urlencode($control->getAttribute('name')) . '=' . urlencode($value);
        }
        parse_str(implode('&', $pairs), $settings);

        return $settings;
    };
    // Submitted numbers and switches come back as text.
    $keeps = function(mixed $was, mixed $is) use (&$keeps): bool {
        if (!is_array($was)) return is_bool($was) ? $was === (bool)$is : (string)$was === (string)$is;
        foreach ($was as $key => $value) if (!$keeps($value, $is[$key] ?? null)) return false;
        return true;
    };
    $visual = [
        'presentation' => 'card', 'columns' => 4, 'imageSize' => 'small', 'imageFit' => 'contain',
        'appearance' => ['size' => 'lg', 'textColor' => '#123456', 'radius' => 4, 'showLabels' => false, 'labelTooltips' => true],
        'options' => [
            ['label' => 'Tom & "Jerry"', 'value' => 'one', 'description' => '<b>First</b>', 'surface' => ['mode' => 'split', 'from' => '#1c1917', 'to' => '#f5f5f4', 'angle' => 30]],
            ['label' => 'Zero', 'value' => '0', 'default' => true, 'color' => '#1e3a8a'],
            ['label' => 'Closed', 'value' => 'closed', 'disabled' => true, 'explanation' => 'Until spring', 'imageUrl' => '/photo.jpg'],
        ],
    ];
    foreach ([
        new VisualChoice($visual + ['showClearButton' => true]),
        new VisualMultiChoice($visual),
        new VisualChoice(['options' => [['label' => 'Only', 'value' => 'only']]]),
        new Position(['mode' => 'horizontal', 'showTooltips' => false, 'showClearButton' => true, 'appearance' => ['size' => 'sm', 'selectionColor' => '#147d35'], 'options' => [['label' => 'Left', 'value' => 'left', 'default' => true], ['label' => 'Right', 'value' => 'right', 'disabled' => true, 'explanation' => 'Later']]]),
        new WidthChoice(['displayStyle' => 'samples', 'labelDisplay' => 'all', 'showTooltips' => false, 'showClearButton' => true, 'appearance' => ['fillColor' => '#ffeedd', 'borderWidth' => 2], 'options' => [['label' => 'Third', 'value' => 'third', 'percentage' => 33.3333], ['label' => 'Full', 'value' => 'full', 'percentage' => 100, 'default' => true]]]),
        new Rating(['max' => 7, 'defaultValue' => 3, 'symbol' => 'heart', 'activeColor' => '#e11d48', 'inactiveColor' => '#fecdd3', 'showLabels' => true, 'showClearButton' => true]),
        new ActionLinks(['size' => 'lg', 'alignment' => 'end', 'spacing' => 'compact', 'actions' => [['label' => 'Docs', 'url' => '/docs?a=1&b=2', 'style' => 'primary', 'icon' => 'star', 'newWindow' => true], ['label' => 'Site', 'url' => '{url}']]]),
    ] as $field) {
        $field->name = 'Stored';
        $field->handle = 'stored';
        $suite->check($field->validate(), json_encode($field->getErrors()));
        $settings = $submitted($field->getSettingsHtml());
        // The settings script reads any text except an empty one as on.
        foreach (array_merge((array)($settings['options'] ?? []), (array)($settings['actions'] ?? [])) as $row) {
            $suite->check(!is_array($row) || !in_array('0', array_intersect_key($row, ['default' => 1, 'disabled' => 1, 'newWindow' => 1]), true), $field::class . ' submits a switched-off option as on.');
        }
        $saved = new ($field::class)($settings + ['name' => 'Stored', 'handle' => 'stored']);
        $suite->check($saved->validate(), json_encode($saved->getErrors()));
        foreach ($field->getSettings() as $name => $value) {
            $suite->check($keeps($value, $saved->getSettings()[$name]), $field::class . ' lost its ' . $name . '.');
        }
    }
});

$suite->test('Option editor rows leave the mode unset for colour-only options', function() use ($suite) {
    $field = new VisualChoice(['options' => [['label' => 'Slate', 'value' => 'slate', 'color' => '#64748b']]]);
    preg_match('/data-config="([^"]*)"/', $field->getOptionEditorHtml(), $match);
    $row = json_decode(html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5), true)['rows'][0] ?? [];
    // The editor only reads `color` as a solid colour when the row has no mode.
    $suite->same(null, $row['surfaceMode'] ?? null, 'Colour-only option reached the editor with a mode.');
    $suite->same('#64748b', $row['surfaceValue'] ?? null);
});
$suite->test('Untouched unavailable single choices serialise to their initial delta value', function() use ($suite, $existing) {
    $options = [['label' => 'Alpha', 'value' => 'alpha'], ['label' => 'Gamma', 'value' => 'gamma', 'disabled' => true, 'explanation' => 'Retired']];
    $view = Craft::$app->getView();
    foreach (['buttons', 'segmented', 'chip', 'dropdown'] as $presentation) {
        foreach (['gamma', 'removed'] as $raw) {
            $handle = 'delta' . ucfirst($presentation) . ucfirst($raw);
            $field = new VisualChoice(['handle' => $handle, 'presentation' => $presentation, 'options' => $options]);
            $view->setIsDeltaRegistrationActive(true);
            try {
                $html = $field->getInputHtml($field->normalizeValue($raw, $existing), $existing);
            } finally {
                $view->setIsDeltaRegistrationActive(false);
            }
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $posted = [];
            foreach ((new DOMXPath($dom))->query('//input[@name="' . $handle . '"]') as $input) {
                if (!$input->hasAttribute('disabled') && ($input->getAttribute('type') === 'hidden' || $input->hasAttribute('checked'))) {
                    $posted[] = $input->getAttribute('value');
                }
            }
            if (array_key_exists($handle, $view->getInitialDeltaValues())) {
                // Craft compares an initial delta value with the params the form posts, so an untouched field must match it.
                $suite->same([(string)$view->getInitialDeltaValues()[$handle]], $posted, "An untouched $presentation field holding '$raw' is posted as changed.");
            } else {
                // Without an initial value, Craft's baseline is the form itself, so it must still post the stored value.
                $suite->same('base64:' . base64_encode($raw), end($posted), "An untouched $presentation field holding '$raw' no longer posts its stored value.");
            }
        }
    }
});
$suite->test('Ratings above the maximum show as unavailable instead of full', function() use ($suite) {
    $field = new Rating(['name' => 'Rating', 'handle' => 'rating', 'max' => 5]);
    $dom = function(string $html) {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        return new DOMXPath($dom);
    };
    foreach (['input' => $field->getInputHtml(8, null), 'static' => $field->getStaticHtml(8, new Entry())] as $mode => $html) {
        $xpath = $dom($html);
        $suite->check(str_contains($html, 'Unavailable: 8'), "The $mode Rating did not warn about a value above its maximum.");
        $suite->same(0, $xpath->query('//*[contains(@class, "is-selected")]')->length, "The $mode Rating lit symbols for a value above its maximum.");
    }
    // Untouched, the stored value still submits so validation reports it rather than it being silently cleared.
    $hidden = $dom($field->getInputHtml(8, null))->query('//input[@type="hidden"]')->item(0);
    $suite->same('8', $hidden->getAttribute('value'));
    $suite->same('8', $hidden->getAttribute('data-bb-fallback'));
    // A fraction kept after a Number field was switched to Rating can't be shown as a rating either.
    foreach ([4.5, '4.5'] as $fraction) {
        $xpath = $dom($html = $field->getInputHtml($fraction, null));
        $suite->check(str_contains($html, 'Unavailable: 4.5'), 'A fractional Rating did not warn that it is unavailable.');
        $suite->same(0, $xpath->query('//*[contains(@class, "is-selected")]')->length, 'A fractional Rating lit symbols.');
        $suite->same('4.5', $xpath->query('//input[@type="hidden"]')->item(0)->getAttribute('value'));
    }
    $xpath = $dom($html = $field->getInputHtml(3, null));
    $suite->check(!str_contains($html, 'Unavailable:'), 'An in-range Rating showed a warning.');
    $suite->same(3, $xpath->query('//*[contains(@class, "is-selected")]')->length);
    $suite->same('', $xpath->query('//input[@type="hidden"]')->item(0)->getAttribute('value'));
});
$suite->test('Read-only field settings keep the settings script and disable every input', function() use ($suite) {
    $options = [['label' => 'Read Alpha', 'value' => 'alpha', 'default' => true], ['label' => 'Read Beta', 'value' => 'beta']];
    $view = Craft::$app->getView();
    foreach ([
        ['ButtonBoxVisualSettings', new VisualChoice(['options' => $options]), 'Read Alpha'],
        ['ButtonBoxVisualSettings', new VisualMultiChoice(['options' => $options]), 'Read Beta'],
        ['ButtonBoxPositionSettings', new Position(['options' => [['label' => 'Read Left', 'value' => 'left']]]), 'Read Left'],
        ['ButtonBoxWidthSettings', new WidthChoice(['options' => [['label' => 'Read Half', 'value' => '50', 'percentage' => 50]]]), 'Read Half'],
        ['ButtonBoxActionSettings', new ActionLinks(['actions' => [['label' => 'Read Action', 'urlType' => 'url', 'url' => '/read']]]), 'Read Action'],
        ['ButtonBoxRatingSettings', new Rating(), null],
    ] as [$script, $field, $label]) {
        $view->startJsBuffer();
        $editable = $field->getSettingsHtml();
        $view->clearJsBuffer(false);
        $view->startJsBuffer();
        $html = $field->getReadOnlySettingsHtml();
        $js = (string)$view->clearJsBuffer(false);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
        $xpath = new DOMXPath($dom);
        $root = $xpath->query('/html/body/*');

        // Craft's default read-only settings discard this script, which builds the tables and preview.
        $suite->check(str_contains($js, "new Craft.$script("), $field::class . ' read-only settings dropped the settings script.');
        $suite->check(!str_starts_with($editable, '<fieldset'), $field::class . ' editable settings were wrapped as read-only.');
        $suite->same(1, $root->length, $field::class . ' read-only settings must have one wrapper.');
        $suite->same('fieldset', $root->item(0)->nodeName, $field::class . ' read-only settings are not in a fieldset.');
        $suite->check($root->item(0)->hasAttribute('disabled'), $field::class . ' read-only fieldset is not disabled.');
        $suite->same(1, $xpath->query('//*[@data-config]')->length, $field::class . ' read-only settings lost their configuration.');

        if ($label !== null) {
            $suite->check(str_contains($xpath->query('//*[@data-config]')->item(0)->getAttribute('data-config'), $label), $field::class . ' read-only settings lost their rows.');
        }

        $enabled = [];

        foreach ($xpath->query('//input | //select | //textarea | //button') as $input) {
            if (!$input->hasAttribute('disabled')) {
                $enabled[] = $input->getAttribute('name') ?: $input->nodeName;
            }
        }

        $suite->same([], $enabled, $field::class . ' read-only settings left server-rendered inputs enabled.');
    }
});
$suite->finish();
