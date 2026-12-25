<?php
namespace verbb\buttonbox\fields\data;

use craft\validators\ColorValidator;
use craft\web\twig\AllowedInSandbox;

class VisualOptionData extends OptionData
{
    // Static Methods
    // =========================================================================

    private static function _nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string)$value;
    }

    private static function _validColor(mixed $value): ?string
    {
        // Fields create these for every option they read, so share the validator.
        static $validator = new ColorValidator();

        if (!is_string($value) || $value === '') {
            return null;
        }

        $color = ColorValidator::normalizeColor($value);

        return $validator->validate($color) ? $color : null;
    }


    // Properties
    // =========================================================================

    #[AllowedInSandbox]
    public ?string $description = null;

    #[AllowedInSandbox]
    public ?string $imageUrl = null;

    #[AllowedInSandbox]
    public ?string $imageAlt = null;

    #[AllowedInSandbox]
    public ?string $category = null;

    #[AllowedInSandbox]
    public bool $disabled = false;

    #[AllowedInSandbox]
    public ?string $explanation = null;

    #[AllowedInSandbox]
    public VisualSurfaceData $surface;


    // Public Methods
    // =========================================================================

    public function __construct(
        ?string $label,
        ?string $value,
        bool $selected,
        bool $valid = true,
        ?string $icon = null,
        ?string $color = null,
        array $metadata = [],
    ) {
        parent::__construct($label, $value, $selected, $valid, $icon, $color);

        $this->description = self::_nullableString($metadata['description'] ?? null);
        $this->imageUrl = self::_nullableString($metadata['imageUrl'] ?? null);
        $this->imageAlt = self::_nullableString($metadata['imageAlt'] ?? null);
        $this->category = self::_nullableString($metadata['category'] ?? null);
        $this->disabled = (bool)($metadata['disabled'] ?? false);
        $this->explanation = self::_nullableString($metadata['explanation'] ?? null);
        $this->surface = new VisualSurfaceData($metadata['surface'] ?? []);

        // Saving field settings moves a plain colour into the surface, so keep it readable here too.
        // Craft tints an icon with this colour, so leave out one that was only meant for the surface behind it.
        if ($this->color === null && $this->icon === null && $this->surface->mode === 'solid') {
            $this->color = self::_validColor($this->surface->value);
        }
    }
}
