<?php
namespace verbb\buttonbox\migrations;

use verbb\buttonbox\fieldlayoutelements\ActionLinksField;

use Craft;
use craft\db\Migration;
use craft\fieldlayoutelements\CustomField;
use craft\services\ProjectConfig;

/**
 * Stores Action Links placements as core `CustomField` layout elements in layouts kept in a field's settings.
 *
 * Content Block fields keep their layout in their own settings, which Craft packs to remember their order.
 * `m261202_000000_action_links_custom_fields` looked for unpacked layouts, so it left these placements as they were.
 */
class m261222_000000_field_settings_action_links extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.buttonbox.schemaVersion', true);

        // Other environments receive the rewritten fields through project config with the new schema version.
        if (version_compare((string)$schemaVersion, '3.1.2', '>=')) {
            return true;
        }

        $this->_updateFields($projectConfig->get(ProjectConfig::PATH_FIELDS) ?? []);

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261222_000000_field_settings_action_links cannot be reverted.\n";

        return false;
    }


    // Private Methods
    // =========================================================================

    private function _updateFields(array $fields): void
    {
        foreach ($fields as $uid => $config) {
            if (!is_array($config['settings'] ?? null)) {
                continue;
            }

            $changed = false;

            // Packed settings hold each element's class as a plain value, so swap it in place. Only the class changes,
            // and the placement keeps its UID, overrides and conditions.
            array_walk_recursive($config['settings'], function(mixed &$value) use (&$changed) {
                if ($value === ActionLinksField::class) {
                    $value = CustomField::class;
                    $changed = true;
                }
            });

            if ($changed) {
                // This also saves the field and its layout here.
                Craft::$app->getProjectConfig()->set(ProjectConfig::PATH_FIELDS . '.' . $uid, $config, 'Store Button Box Action Links placements as custom fields');
            }
        }
    }
}
