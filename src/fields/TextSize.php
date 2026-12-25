<?php
namespace verbb\buttonbox\fields;

use verbb\buttonbox\helpers\Compatibility;
use verbb\buttonbox\web\assets\cp\LegacyAsset;

use Craft;
use craft\base\ElementInterface;
use craft\events\DefineInputOptionsEvent;
use craft\fields\BaseOptionsField;
use craft\helpers\Cp;

use yii\db\Schema;

class TextSize extends BaseOptionsField
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('buttonbox', 'Button Box - Text Size (Legacy)');
    }

    public static function icon(): string
    {
        return '@verbb/buttonbox/icon-mask.svg';
    }

    public static function dbType(): string
    {
        return Schema::TYPE_TEXT;
    }


    // Properties
    // =========================================================================

    public ?string $placeholderText = 'Select an option';


    // Public Methods
    // =========================================================================

    public function getSettingsHtml(): ?string
    {
        $options = $this->options;

        if (!$options) {
            $options = [
                [
                    'label' => '',
                    'value' => '',
                    'pxVal' => '',
                ],
            ];
        }

        return Compatibility::settingsNotice(Craft::t('buttonbox', 'Visual Choice')) . Cp::editableTableFieldHtml([
            'label' => $this->optionsSettingLabel(),
            'instructions' => Craft::t('buttonbox', 'Pixel Size is optional and should be a single number.'),
            'id' => 'options',
            'name' => 'options',
            'addRowLabel' => Craft::t('buttonbox', 'Add an option'),
            'cols' => [
                'label' => [
                    'heading' => Craft::t('buttonbox', 'Option Label'),
                    'type' => 'singleline',
                    'autopopulate' => 'value',
                ],
                'value' => [
                    'heading' => Craft::t('buttonbox', 'Value'),
                    'type' => 'singleline',
                    'class' => 'code',
                ],
                'pxVal' => [
                    'heading' => Craft::t('buttonbox', 'Pixel Size'),
                    'type' => 'number',
                ],
                'default' => [
                    'heading' => Craft::t('buttonbox', 'Default?'),
                    'type' => 'checkbox',
                    'class' => 'thin',
                ],
            ],
            'rows' => $options,
            'errors' => $this->getErrors('options'),
            'static' => false,
            'allowAdd' => true,
            'allowDelete' => true,
            'allowReorder' => true,
        ]) . Cp::textFieldHtml([
            'label' => Craft::t('buttonbox', 'Placholder Text'),
            'instructions' => Craft::t('buttonbox', 'When no options are set, and no default, this text will be shown.'),
            'id' => 'placeholderText',
            'name' => 'placeholderText',
            'value' => $this->placeholderText,
        ]);
    }


    // Protected Methods
    // =========================================================================

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        Compatibility::logInput($this, $element);

        $name = $this->handle;
        $options = $this->translatedOptions(true, $value, $element);

        // An option with an empty value already acts as the blank choice, so the input doesn't add its own.
        $hasBlankOption = in_array('', array_column($options, 'value'), true);

        if (!$value->valid) {
            // An empty value posts the blank option, so compare against that rather than counting every save as a change.
            $initialValue = $this->encodeValue($value->value);

            if (!$hasBlankOption && ($initialValue === null || $initialValue === '')) {
                $initialValue = '__blank__';
            }

            Craft::$app->getView()->setInitialDeltaValue($this->handle, $initialValue);
            $default = $this->defaultValue();

            if ($default !== null) {
                $value = $this->normalizeValue($this->defaultValue(), $element);
            } else {
                $value = null;
            }
        }

        Craft::$app->getView()->registerAssetBundle(LegacyAsset::class);
        Craft::$app->getView()->registerJs('new Craft.ButtonBoxFancyOptions("' . Craft::$app->getView()->namespaceInputId($name) . '");');

        return Craft::$app->getView()->renderTemplate('buttonbox/_field/textsize/input', [
            'field' => $this,
            'name' => $name,
            'value' => $this->encodeValue($value),
            'options' => $options,
            'hasBlankOption' => $hasBlankOption,
        ]);
    }

    protected function optionsSettingLabel(): string
    {
        return Craft::t('buttonbox', 'Text Size Options');
    }

    protected function translatedOptions(bool $encode = false, mixed $value = null, ?ElementInterface $element = null): array
    {
        $options = $this->options();
        $translatedOptions = [];

        if ($this->hasEventHandlers(self::EVENT_DEFINE_OPTIONS)) {
            $event = new DefineInputOptionsEvent([
                'options' => $options,
                'value' => $value,
                'element' => $element,
            ]);
            $this->trigger(self::EVENT_DEFINE_OPTIONS, $event);
            $options = $event->options;
        }

        foreach ($options as $option) {
            $translatedOptions[] = [
                'label' => Craft::t('site', $option['label']),
                'value' => $encode ? $this->encodeValue($option['value']) : $option['value'],
                'pxVal' => $option['pxVal'],
                'default' => $option['default'],
            ];
        }

        return $translatedOptions;
    }
}
