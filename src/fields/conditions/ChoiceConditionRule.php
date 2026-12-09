<?php
namespace verbb\buttonbox\fields\conditions;

use verbb\buttonbox\fields\BaseVisualOptionsField;
use verbb\buttonbox\fields\data\MultiVisualOptionData;
use verbb\buttonbox\fields\data\OptionData;

use craft\fields\conditions\OptionsFieldConditionRule;

class ChoiceConditionRule extends OptionsFieldConditionRule
{
    // Protected Methods
    // =========================================================================

    protected function options(): array
    {
        $field = $this->field();

        if (!$field instanceof BaseVisualOptionsField) {
            return parent::options();
        }

        // Craft reads the Custom rows, which aren't the choices for option sets or providers.
        $options = [];

        foreach ($field->resolveOptions() as $option) {
            if ($option['value'] !== '' && $option['label'] !== '') {
                $options[] = ['value' => $option['value'], 'label' => $option['label']];
            }
        }

        return $options;
    }

    protected function matchFieldValue($value): bool
    {
        if ($value instanceof MultiVisualOptionData) {
            $value = array_map(fn(OptionData $option) => $option->value, iterator_to_array($value));
        } elseif ($value instanceof OptionData) {
            $value = $value->value;
        }

        return $this->matchValue($value);
    }
}
