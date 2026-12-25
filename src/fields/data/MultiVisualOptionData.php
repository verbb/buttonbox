<?php
namespace verbb\buttonbox\fields\data;

use craft\base\Serializable;
use craft\web\twig\AllowedInSandbox;

use ArrayObject;
use ReturnTypeWillChange;

class MultiVisualOptionData extends ArrayObject implements Serializable
{
    // Traits
    // =========================================================================

    use OptionsTrait;


    // Public Methods
    // =========================================================================

    #[AllowedInSandbox]
    public function contains(mixed $value): bool
    {
        $value = (string)$value;

        foreach ($this as $option) {
            if ($option->value === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the selected values, so another field type can still store them after an entry’s type changes.
     */
    #[ReturnTypeWillChange]
    public function serialize(): ?array
    {
        $selected = [];

        // Persist configured choices in option order, then retain removed identities.
        foreach ($this->getOptions() as $option) {
            if ($this->contains($option->value)) {
                $selected[] = $option->value;
            }
        }

        foreach ($this as $option) {
            if ($option->value !== null && !in_array($option->value, $selected, true)) {
                $selected[] = $option->value;
            }
        }

        return $selected ?: null;
    }
}
