<?php
namespace verbb\buttonbox\base;

use craft\helpers\Html;

/**
 * Read-only field settings (`allowAdminChanges` off) for settings that build their tables and preview in JS.
 *
 * Craft's default `getReadOnlySettingsHtml()` discards the registered JS, which leaves these settings without
 * their options, actions or preview. This keeps the JS, disables the server-rendered inputs as Craft does, and
 * wraps the settings in a disabled fieldset, as the plugin's own read-only preset and option set pages do. The
 * fieldset also disables the controls and hidden inputs the JS adds, and tells the settings JS to start read-only.
 */
trait ReadOnlySettingsTrait
{
    // Public Methods
    // =========================================================================

    public function getReadOnlySettingsHtml(): ?string
    {
        // Passing the HTML rather than a callable keeps the JS that getSettingsHtml() registered.
        return Html::tag('fieldset', Html::disableInputs($this->getSettingsHtml()), [
            'class' => 'buttonbox-read-only-settings',
            'disabled' => true,
        ]);
    }
}
