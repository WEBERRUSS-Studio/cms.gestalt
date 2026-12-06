<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use PHPUnit\Framework\TestCase;

/**
 * E34 — a rejected save has to name the field it rejected.
 *
 * Measured in the live panel: the contact globals form answered a failed save with
 * "Validation failed." only. The API did say which fields failed, but as a flat list
 * of sentences ("Telefon is required." carries a label, "phone: …" carries a name) —
 * neither can be matched to a control. Blueprint::validate() now returns a keyed map
 * next to the flat list, and the endpoints pass it through as `fieldErrors`.
 *
 * The flat list is deliberately left untouched: three existing test files assert on
 * it, and it is the human-readable half of the payload.
 */
final class BlueprintFieldErrorsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /**
     * @return array<string, mixed>
     */
    private static function config(): array
    {
        return [
            'fields' => [
                'capacity' => ['type' => 'select', 'label' => 'Capacity-State', 'options' => ['open' => 'Offen']],
                'phone'    => ['type' => 'text', 'label' => 'Telefon', 'required' => true],
                'email'    => ['type' => 'email', 'label' => 'E-Mail', 'required' => true],
                'website'  => ['type' => 'url', 'label' => 'Website'],
            ],
        ];
    }

    public function testRequiredErrorsAreKeyedByNameNotOnlyPhrased(): void
    {
        $result = (new Blueprint(self::config()))->validate(['capacity' => 'open']);

        $this->assertFalse($result['valid']);
        $this->assertArrayHasKey('fieldErrors', $result);
        $this->assertSame(['phone', 'email'], array_keys($result['fieldErrors']));
        $this->assertSame(['Telefon is required.'], $result['fieldErrors']['phone']);
        $this->assertSame(['E-Mail is required.'], $result['fieldErrors']['email']);
    }

    public function testTypeErrorsArriveUnderTheFieldTheyBelongTo(): void
    {
        $result = (new Blueprint(self::config()))->validate([
            'phone'   => '+49 30 1234567',
            'email'   => 'not-an-address',
            'website' => 'not-a-url',
        ]);

        $this->assertFalse($result['valid']);
        $this->assertArrayHasKey('email', $result['fieldErrors']);
        $this->assertArrayHasKey('website', $result['fieldErrors']);
        $this->assertStringContainsString('valid email', strtolower($result['fieldErrors']['email'][0]));
        $this->assertStringContainsString('valid url', strtolower($result['fieldErrors']['website'][0]));
        // A field that passed is absent - the client marks only what failed.
        $this->assertArrayNotHasKey('phone', $result['fieldErrors']);
    }

    public function testEveryValueInTheMapIsAListSoTheClientNeverGuesses(): void
    {
        $result = (new Blueprint(self::config()))->validate(['email' => 'nope']);

        foreach ($result['fieldErrors'] as $field => $messages) {
            $this->assertIsArray($messages, "fieldErrors[{$field}] must be a list");
            $this->assertNotEmpty($messages);
            foreach ($messages as $message) {
                $this->assertIsString($message);
            }
        }
    }

    public function testTheFlatListStaysAsItWasForEveryExistingConsumer(): void
    {
        $result = (new Blueprint(self::config()))->validate(['capacity' => 'open']);

        // The label-phrased required errors and the name-prefixed type errors are the
        // historical shape; three test files and the panel toast depend on it.
        $this->assertContains('Telefon is required.', $result['errors']);
        $this->assertContains('E-Mail is required.', $result['errors']);
    }

    public function testValidDataCarriesAnEmptyMap(): void
    {
        $result = (new Blueprint(self::config()))->validate([
            'phone' => '+49 30 1234567',
            'email' => 'studio@weberruss.studio',
        ]);

        $this->assertTrue($result['valid'], var_export($result['errors'], true));
        $this->assertSame([], $result['fieldErrors']);
    }

    public function testNormalizeFieldErrorsTurnsSingleMessagesIntoLists(): void
    {
        $normalized = \normalizeFieldErrors([
            'slug'  => 'Slug contains invalid characters.',
            'image' => ['Image must be a valid URL.', 'second'],
        ]);

        $this->assertSame(
            [
                'slug'  => ['Slug contains invalid characters.'],
                'image' => ['Image must be a valid URL.', 'second'],
            ],
            $normalized
        );
    }

    /**
     * Tripwire: the endpoints must hand the map to the response. Dropping the argument
     * is silent - the panel would keep showing "Validation failed." with no field.
     */
    public function testWriteEndpointsHandTheFieldMapToTheirValidationResponse(): void
    {
        $sites = 0;
        foreach (['api/entries/update.php', 'api/entries/create.php'] as $relative) {
            $path = self::ROOT . '/' . $relative;
            $this->assertFileExists($path);
            $count = substr_count((string) file_get_contents($path), 'normalizeFieldErrors(');
            $this->assertGreaterThan(0, $count, "{$relative} never passes a field-keyed error map");
            $sites += $count;
        }

        // update.php has four validation failure sites (well-known fields, blueprint,
        // saveAs, save); a silent removal of one of them must fail here.
        $this->assertGreaterThanOrEqual(5, $sites);
    }
}
