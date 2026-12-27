# Changelog

## 5.1.5 - 2026-12-28

### Changed
- Updated Plugin Kit to 2.6.2 and the frontend build toolchain to Vite 8.4.6.

### Fixed
- Fixed field settings, option sets and Rating presets losing their options, actions or colours when saved before the settings script had loaded.
- Fixed Action Links placements in Content Block fields being removed when the field was saved while Button Box was disabled. Updating rewrites affected fields in project config, so commit the resulting YAML changes.
- Fixed fields showing the saved choice but holding an unsaved one after using the browser’s Back button, which could save the wrong value on global sets.
- Fixed an error, or an option’s label being saved instead of its value, when changing an entry’s type replaced a Dropdown, Radio Buttons, Button Group or Color field with a Visual Choice field using the same handle.
- Fixed Position fields throwing an error, or losing their value on the next save, when given a list value, such as from a front-end form or after switching a multi-choice field to Position.
- Fixed Visual Multi-Choice values being stored incorrectly when an entry’s type was changed to one that uses the same handle for a Checkboxes or Multi-select field, which could stop the entries index from loading.
- Fixed legacy Text Size and Colours fields without a default saving their first option when an entry was saved without one being picked.
- Fixed Visual Choice and Visual Multi-Choice fields switched from Custom to Dynamic (PHP) passing their hidden custom options to the provider, which could bring back old choices and defaults. Entries that still store one of those old values now show it as unavailable.
- Fixed cached templates showing an option set’s old options after the set was changed.
- Fixed Visual Choice and Visual Multi-Choice fields losing their default on a new global set deployed together with its option set.
- Fixed legacy fields saving translated option labels over the original ones.
- Fixed an error when saving a legacy field with a repeated option label.
- Fixed Visual Multi-Choice selection limits being enforced on elements that aren’t live, which stopped authors from saving unfinished disabled entries, disabling published entries and adding tags in groups that use the field.
- Fixed Position fields changing when pressing browser shortcuts, such as going back.
- Fixed fields showing their previous choice when another was picked before the page had finished loading.
- Fixed Rating fields showing a stored fractional value, such as one kept after switching from a Number field, as a whole rating, instead of warning that it’s unavailable.
- Fixed a stored fractional value in a Rating field, such as one kept after switching from a Number field, breaking sorting and filtering on PostgreSQL, matching whole ratings in queries on MySQL, and causing an error in GraphQL, which now returns `null` for it.
- Fixed shape options saved from the field settings without an aspect ratio returning an empty `aspectRatio` in templates and GraphQL instead of `null`.
- Fixed Position fields indexing their label for search in the language of whoever ran the queue, which made searches miss entries. Run `php craft resave/entries --update-search-index` to update existing entries.
- Fixed querying legacy Stars fields by `:empty:` or `:notempty:` failing on PostgreSQL.
- Fixed `option.color` being empty in templates and GraphQL for options that use the **Colour** type, including older options whose colour disappeared after their field’s settings were saved.
- Fixed clearing a legacy Stars field from a front-end form, GraphQL or `resave/entries` storing a blank value, which broke queries on PostgreSQL. Run `php craft resave/entries` to clear blank values that are already stored.
- Fixed Visual Choice and Visual Multi-Choice fields with many options rendering slowly when they use the Dropdown presentation or show option tooltips.
- Fixed Visual Choice and Visual Multi-Choice fields that use gallery icons rendering slowly when many are shown on one page, such as element indexes with inline editing.
- Fixed Visual Choice and Visual Multi-Choice fields that use gallery images slowing down when read across many entries.
- Fixed pages with many legacy Stars or Width fields, such as large Matrix fields, loading slowly in the control panel.
- Fixed option tooltips blocking clicks on the option above them.
- Fixed wide Position fields cutting off their last columns in narrow spaces instead of scrolling.
- Fixed arrow keys not reaching some enabled positions in Position fields when disabled positions separate them.
- Fixed required Position fields being stuck for keyboard users in Safari when the stored position had been disabled.
- Fixed Rating, Width, Visual Choice and Visual Multi-Choice fields still looking selected on touchscreens after a tap cleared them.
- Fixed Width fields flickering and missing clicks in narrow columns.
- Fixed visual choice labels being unreadable in the Tiles and Cards presentations when the field is narrow.
- Fixed visual choice fields in the Tiles and Cards presentations showing two columns on narrow screens when set to one.
- Fixed the Dropdown presentation choosing the wrong option when typing a name that contains a space.
- Fixed menus, and the icon and image galleries in field settings, staying open after moving on with the Tab key.
- Fixed options moving when the clear button appears in narrow fields.
- Fixed long action labels covering the field beside them.
- Fixed unreadable Dropdown menu options, unavailable choices and chosen Width samples when a field uses light text on a dark background.
- Fixed Width labels beside or below the bar being unreadable when a field uses light text on a dark background. These labels now use the control panel’s text colour whenever the field has a **Background**.
- Fixed chosen options being hard to read, or losing their width sample, in the Buttons, Button group and Chips presentations.
- Fixed Dropdown icons not following the field’s text colour.
- Fixed foreground and background swatches losing their foreground colour in the Buttons, Button group, Chips and Dropdown presentations.
- Fixed the checkmark covering the end of a chosen label in the Swatches presentation when the option has no visual.
- Fixed large typography samples spilling out of their buttons in the Buttons, Button group and Chips presentations.
- Fixed custom outline icons being filled in solid in Visual Choice, Visual Multi-Choice and Action Links fields.
- Fixed Action Links in the Link style sitting higher than the buttons beside them.
- Fixed Action Links images ignoring the field’s button size.
- Fixed Action Links ignoring the “Underline links” accessibility preference.
- Fixed collapsed Matrix blocks showing encoded values instead of option labels.
- Fixed the Spacing preset’s icons missing from element cards and index columns.
- Fixed Visual Multi-Choice colour swatches being cut off on element cards.
- Fixed field errors, instructions, tips and warnings not being linked to the inputs for screen readers.
- Fixed Visual Choice fields in the Dropdown presentation being announced as “__blank__” to screen readers when the field’s label is hidden.
- Fixed the Dropdown presentation, and menus in field settings, not telling screen readers which option is chosen.
- Fixed the Label and Value inputs in the options and actions tables having no name for screen readers.
- Fixed Position fields not showing their tooltips on keyboard focus.
- Fixed legacy Colours and Text Size fields keeping their previous accessible name after another option was chosen.
- Fixed the accessible name of legacy Colours and Text Size fields showing HTML entities for labels with ampersands or quotes.
- Fixed legacy Buttons, Width and Stars fields not showing keyboard focus.
- Fixed legacy Stars, Buttons and Width fields scrolling the page sideways in right-to-left control panel languages.
- Fixed Visual Choice, Visual Multi-Choice, Position, Width, Action Links and Rating field settings showing no options, actions or preview when admin changes aren’t allowed.
- Fixed pressing Escape in the Edit option, Edit action and Browse presets dialogs, or in a table row’s actions menu, also closing field settings opened in a slideout.
- Fixed the Option Sets settings page erroring in Dev Mode, and General Settings failing to save with no explanation, when `config/buttonbox.php` defines an option set without an `options` array.
- Fixed pages failing to load when a field uses an option set whose `options` in `config/buttonbox.php` isn’t an array. If `options` is missing or isn’t an array, the field now shows no options, and its settings can’t be saved while it uses that set.
- Fixed duplicating an option set saving it under a handle generated from its name, rather than the unique handle shown, so a second copy of the same set failed to save.
- Fixed typing in the options table of Visual Choice and Visual Multi-Choice field settings and option sets becoming slow with many options.
- Fixed the options table cutting off labels and values in narrow windows. The **Type** controls now wrap onto more lines when there isn’t room beside them.
- Fixed the “Choose asset…” button not responding in Safari when the options table had been scrolled.
- Fixed rows in the options and actions tables appearing in the wrong order, or the wrong row being deleted, when changed after a row was dragged.
- Fixed keyboard focus being lost after deleting a row in the options and actions tables. Adding a row now moves focus to its first input.
- Fixed colours pasted into field settings losing their last digit when they start with `#`.
- Fixed the icon and image galleries running off the top of short windows, showing outline icons filled in, and losing letters typed in the search box after images failed to load.
- Fixed keyboard focus being lost after choosing an image asset for a visual option or action.
- Fixed the custom angle box closing while an angle was being typed in an option’s settings.
- Fixed preset previews being cropped or unreadable for presets with many options or images.
- Fixed the image gallery cutting off its message when there are no images, and showing it when a search has no results.
- Fixed images chosen from Assets not showing a preview in the Action Links settings table.
- Fixed the image menu in the options table keeping an option’s old label after it was renamed.
- Fixed the title of the option and action dialogs when a label contains dollar signs.
- Fixed legacy Stars field settings not saying why a star count was refused.
- Fixed Visual Multi-Choice field settings opened in a slideout not saying why a minimum or maximum number of selections was refused.
- Fixed the Action Links settings describing `{url}` as an element reference tag.

## 5.1.4 - 2026-12-19

### Fixed
- Fixed new entries missing the default choice in Visual Choice and Visual Multi-Choice fields when dynamic options depend on the entry.
- Fixed a stored disabled option in Visual Choice and Visual Multi-Choice fields being selectable again after it was replaced or cleared, which made the entry fail validation.
- Fixed colour swatch previews in element indexes showing an option’s value instead of its label when the label is `0`.
- Fixed visual options accepting an aspect ratio with a zero width or height.
- Fixed input schemas for Visual Choice, Visual Multi-Choice, Width and Position fields listing disabled options, which entries can’t be saved with.

## 5.1.3 - 2026-12-11

### Fixed
- Fixed Action Links field layout placements being removed when a field layout was saved while Button Box was disabled. Updating rewrites affected field layouts in project config, so commit the resulting YAML changes.
- Fixed Action Links fields not refreshing entry-dependent labels and URLs when added with the field layout designer’s New field button, and field layout placements not being replaceable with another field.
- Fixed Rating fields and presets accepting a blank active or inactive colour, which made pages showing the field fail to load.
- Fixed Rating fields showing a stored rating above a lowered maximum as a full rating, instead of warning that it’s unavailable.
- Fixed Visual Choice and Visual Multi-Choice fields allowing a disabled option to be the default, which made new entries fail validation.
- Fixed Visual Choice and Visual Multi-Choice fields saving with Options Type set to “Option set” but no option set chosen.
- Fixed visual options with only a `color` losing their colour when saved from the option editor.
- Fixed split and gradient options without an angle failing to save, and Convert to Custom changing a split’s default angle from 90° to 135°.
- Fixed visual choice fields showing a stored disabled option as a removed value, instead of selecting it with its Unavailable reason.
- Fixed untouched visual choice fields holding an unavailable value being marked as changed in drafts, which stopped updates to the entry from merging into them.
- Fixed element condition rules for Visual Multi-Choice fields not offering the choices from an option set or dynamic options.
- Fixed field layout previews and input schemas for visual fields not using the choices from an option set or dynamic options.
- Fixed Visual Choice and Visual Multi-Choice fields that use an option set slowing down as more option sets are added.
- Fixed Position fields mirroring their grid in right-to-left control panel languages, which selected the opposite side and reversed the arrow keys.
- Fixed optional Position and Width fields not clearing a disabled or removed value when it was chosen again or Delete was pressed, unless the clear button was shown.
- Fixed option and action dialogs requesting scripts from the site root, which caused 404 errors in the browser console.
- Fixed converting a Triggers field not clearing the required setting on its placements in the User and Address field layouts.
- Fixed converting a legacy field clearing its Default Tip and Default Warning on Craft 5.12 and later.
- Fixed the legacy field settings notice not showing the field handle placeholder in its conversion command.

## 5.1.2 - 2026-12-05

### Fixed
- Fixed Visual Choice, Visual Multi-Choice and Colours fields not showing colour swatches in element cards and index tables. ([#71](https://github.com/verbb/buttonbox/issues/71))

## 5.1.1 - 2026-11-24

### Changed
- Changed the empty Option Sets page to explain what an option set is, with a button to create the first one.

## 5.1.0 - 2026-11-12

### Added
- Added Visual Choice and Visual Multi-Choice fields for single and multiple selections, with configurable options and selection limits.
- Added Position fields with configurable spatial arrangements and keyboard navigation.
- Added a new Width field with explicit percentage stops, Bar and Width samples styles, and configurable labels and tooltips.
- Added Rating fields with whole-number values, configurable limits and defaults, optional clearing, and star, heart, circle or diamond symbols.
- Added reusable Action Links fields for conditional editor links, with configurable labels, icons, images and button styles.
- Added Buttons, Button group, Chips, List, Tiles, Cards, Swatches and Visual samples presentations for visual choices, plus Dropdown for single choices.
- Added visual option metadata for descriptions, icons, images, colours, split colours, foreground/background pairs, gradients, width, aspect ratio, typography and shapes.
- Added shared option sets managed in the control panel or configuration files, with project-config support and the option to copy choices into individual fields. Visual choices can also receive options dynamically through PHP events.
- Added built-in and customisable presets for visual choices, Position, Width and Rating, with appearance settings and live field previews.
- Added configurable icon and image galleries, with support for selecting Craft assets.
- Added typed Twig values for visual choices, Position and Width, typed GraphQL output for visual choices and Position, and integer GraphQL output for Rating.
- Added element previews, search, conditions, sorting and inline editing for the new content fields, according to each field’s capabilities.
- Added command-line previews and optional conversion of existing Buttons, Colours, Text Size, Width, Stars and Triggers fields to their replacements.

### Changed
- Button Box now requires Craft CMS 5.10.11 or greater.
- Triggers field JavaScript values are now output as written, without parsing element tags.
- Triggers field links no longer output `javascript:`, `data:` or `vbscript:` URLs. Use a JavaScript trigger instead.

### Deprecated
- Deprecated the original Buttons, Colours, Text Size, Width, Stars and Triggers fields, which now display a Legacy label and log control-panel deprecation notices. Existing fields retain their settings and stored values; conversion is optional.

## 5.0.6 - 2026-11-01

### Fixed
- Fix Triggers field buttons outputting encoded `base64:` values for their link or JavaScript, and not parsing element tags.
- Fix Button Box log messages being written to the Asset Count log file.

## 5.0.5 - 2026-10-22

### Changed
- Updated the frontend build toolchain to Vite 8.3.4.

## 5.0.4 - 2026-10-02

### Changed
- Updated the required version of `verbb/base` to 3.0.19.

## 5.0.3 - 2026-09-14

### Changed
- Updated documentation for clearer, more consistent guidance.

## 5.0.2 - 2026-07-15

### Fixed
- Fix large button style for Triggers and Width types.

## 5.0.1 - 2025-07-18

### Changed
- Update English translations.

## 5.0.0 - 2024-05-11

### Changed
- Now requires PHP `8.2.0+`.
- Now requires Craft `5.0.0+`.

### Fixed
- Fix an error with `normalizeValue()` when editing fields.

## 4.2.6 - 2026-07-15

### Fixed
- Fix large button style for Triggers and Width types.

## 4.2.5 - 2025-07-18

### Changed
- Update English translations.

## 4.2.4 - 2024-03-04

### Fixed
- Fix an issue where fields weren’t being initialized properly when in Matrix/Super Table/Neo blocks.

## 4.2.3 - 2024-02-08

### Added
- Added “Placeholder Text” field setting for Colour and Text Size fields.

### Changed
- Colour and Text Size fields now show a dropdown consistent with Craft’s UI.

### Fixed
- Fix Colour and Text Size fields not triggering an updated value call when changing their value.
- Fix double-binding of JS menubtn for some fields.
- Fix an error when displaying Colour and Text Size buttons for new elements.

## 4.2.2 - 2023-10-05

### Added
- Add “Image Align” option to “Buttons” buttons.

### Changed
- Improve alignment of “Buttons” type fields.

### Fixed
- Fix default value for fields not working correctly in some instances.
- Fix invalid (removed) options causing issues when save fields.

## 4.2.1 - 2023-08-12

### Changed
- Update color for button labels for better contrast.

### Fixed
- Fix some fields using the first option automatically as the default value.

## 4.2.0 - 2023-03-09

### Changed
- Now requires Craft 4.4.0+.

### Fixed
- Fix a type error occurring on Craft 4.4.0+.

## 4.1.0 - 2022-06-29

### Changed
- Now requires Craft 4.1.0+.

### Fixed
- Fix a type error occurring on Craft 4.1.0.

## 4.0.3 - 2022-06-21

### Changed
- Now requires Button Box `3.0.0` in order to update from Craft 3.

### Removed
- Removed Craft 2 migration.

## 4.0.2 - 2022-06-21

### Fixed
- Fix an error when creating new fields.

## 4.0.1 - 2022-06-21

### Fixed
- Merge fixes from `3.0.2`.

## 4.0.0 - 2022-06-20

### Changed
- Now requires PHP `8.0.2+`.
- Now requires Craft `4.0.0+`.

## 3.1.0 - 2022-06-29

### Changed
- Now requires Craft 3.7.46+.

### Fixed
- Fix a type error occurring on Craft 3.7.46.
- Fix colour field default value not being set correctly.

## 3.0.2 - 2022-06-21

### Fixed
- Fix an error when saving a Colour field.

## 3.0.1 - 2022-06-20

### Added
- Add Craft 2 migration (thanks @bossanova808).
- New icon.

## 3.0.0 - 2022-06-04

### Changed
- Migration to `verbb/buttonbox`.
- Now requires Craft 3.7+.

## 2.0.4 - 2019-06-20

### Fixed
- Merge the fix by @lindseydiloreto about Trigger field

## 2.0.3 - 2019-04-08

### Fixed
- Fixes Mulitsite error normalizeValue #25

## 2.0.2 - 2018-07-13

### Fixed
- Fix PHP 7.2 count error for buttons, text size and width field types

## 2.0.1 - 2018-06-14

### Fixed
- Fix PHP 7.2 count error

## 2.0.0 - 2018-04-09

### Added
- Initial Craft CMS 3 release
