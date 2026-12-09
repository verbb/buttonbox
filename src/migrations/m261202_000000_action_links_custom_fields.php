<?php
namespace verbb\buttonbox\migrations;

use verbb\buttonbox\fieldlayoutelements\ActionLinksField;

use Craft;
use craft\db\Migration;
use craft\db\Query;
use craft\db\Table;
use craft\fieldlayoutelements\CustomField;
use craft\helpers\Db;
use craft\helpers\Json;

/**
 * Stores Action Links placements as core `CustomField` layout elements.
 *
 * Earlier releases stored placements added from the layout designer's library, and converted Triggers placements,
 * as the plugin-owned `ActionLinksField`. Craft drops plugin-owned layout elements when a layout is saved while
 * their plugin is disabled, and only replaces the field of a core `CustomField`. The refresh behaviour now comes
 * from the rendered form, so the stored placements can use the core class.
 */
class m261202_000000_action_links_custom_fields extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.buttonbox.schemaVersion', true);

        // Other environments receive the rewritten layouts through project config with the new schema version.
        if (version_compare((string)$schemaVersion, '3.1.1', '<')) {
            $this->_updateProjectConfig($projectConfig->get() ?? []);
        }

        // Covers layouts kept only in the database, and the rows of layouts updated in project config above.
        $this->_updateLayoutRows();

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261202_000000_action_links_custom_fields cannot be reverted.\n";

        return false;
    }


    // Private Methods
    // =========================================================================

    private function _updateProjectConfig(array $config, string $prefix = ''): void
    {
        foreach ($config as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            $path = $prefix === '' ? (string)$key : $prefix . '.' . $key;

            if (isset($value['tabs']) && is_array($value['tabs'])) {
                $layout = $this->_convertLayout($value);

                if ($layout !== null) {
                    // This also runs the owner's handler here, which saves the layout, and other environments get the
                    // change through project config. The row pass below covers anything a handler didn't save.
                    Craft::$app->getProjectConfig()->set($path, $layout, 'Store Button Box Action Links placements as custom fields');
                }

                continue;
            }

            $this->_updateProjectConfig($value, $path);
        }
    }

    private function _updateLayoutRows(): void
    {
        // Filter in PHP, since a LIKE on the JSON column isn't portable to PostgreSQL.
        $rows = (new Query())
            ->select(['id', 'config'])
            ->from(Table::FIELDLAYOUTS)
            ->each();

        $updates = [];

        foreach ($rows as $row) {
            if (!is_string($row['config']) || !str_contains($row['config'], 'ActionLinksField')) {
                continue;
            }

            $config = Json::decodeIfJson($row['config']);
            $layout = is_array($config) && is_array($config['tabs'] ?? null) ? $this->_convertLayout($config) : null;

            if ($layout !== null) {
                $updates[$row['id']] = $layout;
            }
        }

        // Update after the batch query has finished reading.
        foreach ($updates as $id => $layout) {
            // The query builder encodes arrays for the JSON column, as Craft's layout record does.
            Db::update(Table::FIELDLAYOUTS, ['config' => $layout], ['id' => $id], updateTimestamp: false);
        }
    }

    private function _convertLayout(array $layout): ?array
    {
        $changed = false;

        foreach ($layout['tabs'] as $tabIndex => $tab) {
            if (!is_array($tab) || !is_array($tab['elements'] ?? null)) {
                continue;
            }

            foreach ($tab['elements'] as $index => $element) {
                if (is_array($element) && ($element['type'] ?? null) === ActionLinksField::class) {
                    // Only the class changes, so the placement keeps its UID, overrides and conditions.
                    $layout['tabs'][$tabIndex]['elements'][$index]['type'] = CustomField::class;
                    $changed = true;
                }
            }
        }

        return $changed ? $layout : null;
    }
}
