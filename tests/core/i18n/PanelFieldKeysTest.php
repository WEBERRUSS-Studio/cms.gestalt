<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the wizard's field-type keys (task E29).
 *
 * The collection wizard used to label the image field with "block.image" — the
 * block editor's key — and it offered neither file, structure, blocks,
 * multiselect nor time. Both halves are guarded here: the list the wizard
 * renders, and the keys that list names existing in both panel catalogues.
 */
class PanelFieldKeysTest extends TestCase
{
    private const APP_JS = __DIR__ . '/../../../panel/js/app.js';
    // GODFILE-22 stage 3 (issue #162): the wizard moved to
    // components/collectionWizard.js — the field-type list scans follow the
    // code and read both sources.
    private const WIZARD_JS = __DIR__ . '/../../../panel/js/components/collectionWizard.js';
    // GODFILE-22 stage 3 (issue #171): the file picker moved to
    // components/revisionHistory.js — the picker-keys scan follows the code.
    private const PICKER_JS = __DIR__ . '/../../../panel/js/components/revisionHistory.js';
    private const EN = __DIR__ . '/../../../panel/translations/en.json';
    private const DE = __DIR__ . '/../../../panel/translations/de.json';

    /**
     * Field types the wizard must offer (measured need: D52 structure, D74
     * blocks, D89 tel, plus the plain file / multiselect / time types).
     *
     * @var list<string>
     */
    private const REQUIRED_TYPES = [
        'text', 'textarea', 'number', 'email', 'tel', 'url', 'date', 'time',
        'checkbox', 'select', 'multiselect', 'tags', 'image', 'file',
        'markdown', 'structure', 'blocks',
    ];

    private static function appJs(): string
    {
        return (string) file_get_contents(self::APP_JS);
    }

    /** The wizard's sources: app.js plus the module the wizard moved to. */
    private static function wizardJs(): string
    {
        return self::appJs() . "\n" . (string) file_get_contents(self::WIZARD_JS);
    }

    /** The picker's sources: app.js plus the module the picker moved to. */
    private static function pickerJs(): string
    {
        return self::appJs() . "\n" . (string) file_get_contents(self::PICKER_JS);
    }

    /**
     * @return array<string, string>
     */
    private static function catalog(string $path): array
    {
        $decoded = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($decoded, $path . ' is not valid JSON');
        $flat = [];
        array_walk_recursive($decoded, static function () {});
        // The catalogues are flat key/value objects.
        foreach ($decoded as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $flat[$key] = $value;
            }
        }
        return $flat;
    }

    public function testWizardOffersEveryBuiltInFieldType(): void
    {
        $app = self::wizardJs();

        // Both wizard steps build their own copy of the list; both must carry
        // the full set.
        $lists = preg_match_all('/const fieldTypes = \[(.*?)\n\t\t\];/s', $app, $matches) === false
            ? []
            : $matches[1];

        $this->assertGreaterThanOrEqual(2, count($lists), 'both wizards must build a field-type list');

        foreach ($lists as $list) {
            foreach (self::REQUIRED_TYPES as $type) {
                $this->assertMatchesRegularExpression(
                    '/type:\s*"' . preg_quote($type, '/') . '"/',
                    $list,
                    'the wizard must offer the ' . $type . ' field type'
                );
            }
        }
    }

    public function testImageFieldLabelIsNotTheBlockKey(): void
    {
        $app = self::wizardJs();

        // Scoped to the wizard lists: the block editor legitimately uses its own
        // block.* keys (its types are blocks, not fields).
        $lists = preg_match('/const fieldTypes = \[(.*?)\n\t\t\];/s', $app, $matches)
            ? $matches[1]
            : '';
        $this->assertNotSame('', $lists, 'the wizard field-type list must be found');

        $this->assertStringNotContainsString(
            'label: "block.image"',
            $lists,
            'the field type must not reuse the block editor label key'
        );
        $this->assertStringNotContainsString(
            'label: "block.text"',
            $lists,
            'the text field type must not reuse the block label key either'
        );
        $this->assertStringContainsString('label: "field.image"', $lists);
    }

    public function testFieldKeysExistInBothCatalogues(): void
    {
        $en = self::catalog(self::EN);
        $de = self::catalog(self::DE);

        $keys = [];
        foreach (self::REQUIRED_TYPES as $type) {
            $keys[] = 'field.' . $type;
            $keys[] = 'field.' . $type . '_desc';
        }

        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $en, 'en.json must carry ' . $key);
            $this->assertArrayHasKey($key, $de, 'de.json must carry ' . $key);
            $this->assertNotSame($en[$key], 'translation-missing', $key . ' must be translated');
        }

        // The two catalogues stay separate: the German label is German.
        $this->assertSame('Bild', $de['field.image']);
        $this->assertSame('Image', $en['field.image']);
        $this->assertSame('Telefon', $de['field.tel']);
    }

    public function testFilePickerStringsExistInBothCatalogues(): void
    {
        $en = self::catalog(self::EN);
        $de = self::catalog(self::DE);

        foreach (['file.picker_filter', 'file.picker_none', 'file.picker_none_match', 'file.picker_reject'] as $key) {
            $this->assertArrayHasKey($key, $en, 'en.json must carry ' . $key);
            $this->assertArrayHasKey($key, $de, 'de.json must carry ' . $key);
        }

        $app = self::pickerJs();
        foreach (['file.picker_filter', 'file.picker_none', 'file.picker_none_match', 'file.picker_reject'] as $key) {
            $this->assertStringContainsString(
                'i18n.t("' . $key . '")',
                $app,
                'the picker must read ' . $key . ' from the catalogue'
            );
        }

        // The rejection message must not be hard-coded German in a bilingual panel.
        $this->assertStringNotContainsString('passt nicht zu den akzeptierten Typen', $app);
    }
}
