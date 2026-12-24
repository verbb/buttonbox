<?php
namespace verbb\buttonbox\fields;

use verbb\buttonbox\helpers\Compatibility;
use verbb\buttonbox\web\assets\cp\LegacyAsset;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;

use yii\db\ExpressionInterface;
use yii\db\Schema;

class Stars extends Field
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('buttonbox', 'Button Box - Stars (Legacy)');
    }

    public static function icon(): string
    {
        return '@verbb/buttonbox/icon-mask.svg';
    }

    public static function dbType(): string
    {
        return Schema::TYPE_INTEGER;
    }

    public static function queryCondition(array $instances, mixed $value, array &$params): array|string|ExpressionInterface|false|null
    {
        $condition = parent::queryCondition($instances, $value, $params);

        // Craft's `:empty:` condition includes a blank string, which PostgreSQL can't compare with an integer.
        // MySQL compares it as 0, which the input stores for cleared stars, so use that value on both.
        if (is_array($condition)) {
            array_walk_recursive($condition, function(mixed &$item) {
                $item = $item === '' ? 0 : $item;
            });
        }

        return $condition;
    }


    // Properties
    // =========================================================================

    public int $totalStars = 5;


    // Public Methods
    // =========================================================================

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        // A blank string can't be stored as an integer, and breaks PostgreSQL queries on the field.
        return $value === '' ? null : $value;
    }

    public function getSettingsHtml(): ?string
    {
        return Compatibility::settingsNotice(Craft::t('buttonbox', 'Rating')) . Craft::$app->getView()->renderTemplate('buttonbox/_field/stars/settings', [
            'settings' => $this->getSettings(),
            'errors' => $this->getErrors('totalStars'),
        ]);
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['totalStars'], 'required'];
        $rules[] = [['totalStars'], 'integer', 'min' => 2];

        return $rules;
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        Compatibility::logInput($this, $element);

        $name = $this->handle;

        Craft::$app->getView()->registerAssetBundle(LegacyAsset::class);
        Craft::$app->getView()->registerJs('new Craft.ButtonBoxHovers("' . Craft::$app->getView()->namespaceInputId($name) . '");');

        return Craft::$app->getView()->renderTemplate('buttonbox/_field/stars/input', [
            'name' => $name,
            'value' => $value,
            'totalStars' => $this->totalStars,
        ]);
    }
}
