<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\BlueprintValidator;
use gestalt\tests\TestCase;

/**
 * The validation seam of `Blueprint`, split out of it (QUALITY-08 split #3 —
 * pure move, no behaviour change).
 *
 * The seam was chosen by WHY IT CHANGES, not by size: a rule here changes when
 * a field type gains or loses a constraint; the blueprint's parse/format code
 * changes when the file format changes; the accessors change when a field
 * property is added. Those three reasons share one 1 324-line file today. The
 * rules carried exactly one piece of Blueprint state — the `$fields` array —
 * plus the two accept-rule constants, and one caller.
 *
 * The characterization net is the existing suite — `BlueprintTest`,
 * `BlueprintAcceptTest`, `BlueprintFieldErrorsTest`,
 * `BlueprintStructureSchemaTest`, `StructureFieldRoundtripTest`,
 * `PageBlueprintRulesTest` all drive the public `Blueprint::validate()` and run
 * UNCHANGED across the move. This file covers the seam directly so the moved
 * rules have a home with named tests.
 */
final class BlueprintValidatorTest extends TestCase
{
    /**
     * Fields normalized by the real parse path — the validator receives exactly
     * the array shape Blueprint hands it, not a hand-made one.
     */
    private function validatorFor(array $fields): BlueprintValidator
    {
        $blueprint = new Blueprint();
        $blueprint->parse(['fields' => $fields]);

        return new BlueprintValidator($blueprint->fields());
    }

    public function testARequiredFieldThatIsAbsentOrEmptyIsReportedPerField(): void
    {
        $validator = $this->validatorFor([
            'title' => ['type' => 'text', 'label' => 'Title', 'required' => true],
        ]);

        foreach ([null, '', []] as $missing) {
            $result = $validator->validate(['title' => $missing]);
            $this->assertFalse($result['valid']);
            $this->assertSame('Title is required.', $result['errors'][0]);
            $this->assertArrayHasKey('title', $result['fieldErrors']);
        }
    }

    public function testEmailAndUrlRulesBelongToTheValidator(): void
    {
        $validator = $this->validatorFor([
            'mail' => ['type' => 'email', 'label' => 'E-Mail'],
            'site' => ['type' => 'url', 'label' => 'Website'],
        ]);

        $result = $validator->validate(['mail' => 'not-an-address', 'site' => 'nope']);

        // E34: a type error carries the field name, a required error carries the
        // label — that shape is the existing contract and moved with the rules.
        $this->assertSame(
            ['mail: E-Mail must be a valid email address.', 'site: Website must be a valid URL.'],
            $result['errors']
        );
        $this->assertSame(['mail', 'site'], array_keys($result['fieldErrors']));
    }

    public function testNumberRangeUsesTheFieldDefinition(): void
    {
        $validator = $this->validatorFor([
            'qty' => ['type' => 'number', 'label' => 'Qty', 'min' => 2, 'max' => 5],
        ]);

        $below = $validator->validate(['qty' => 1]);
        $above = $validator->validate(['qty' => 9]);
        $wrong = $validator->validate(['qty' => 'three']);

        $this->assertSame('qty: Qty must be at least 2.', $below['errors'][0]);
        $this->assertSame('qty: Qty must not exceed 5.', $above['errors'][0]);
        $this->assertSame('qty: Qty must be a number.', $wrong['errors'][0]);
        $this->assertTrue($validator->validate(['qty' => 3])['valid']);
    }

    public function testSelectAndMultiselectCheckMembershipInTheOptions(): void
    {
        $options = ['a' => 'A', 'b' => 'B'];
        $validator = $this->validatorFor([
            'one' => ['type' => 'select', 'label' => 'One', 'options' => $options],
            'many' => ['type' => 'multiselect', 'label' => 'Many', 'options' => $options],
        ]);

        $result = $validator->validate(['one' => 'zzz', 'many' => ['a', 'zzz']]);

        $this->assertSame(
            ['one: One has an invalid value.', 'many: Many contains an invalid value: zzz.'],
            $result['errors']
        );
        $this->assertTrue($validator->validate(['one' => 'a', 'many' => ['a', 'b']])['valid']);
    }

    public function testDateRulesRejectBothShapeAndCalendar(): void
    {
        $validator = $this->validatorFor([
            'when' => ['type' => 'date', 'label' => 'When'],
        ]);

        $this->assertSame(
            'when: When must be a valid date in YYYY-MM-DD format.',
            $validator->validate(['when' => '15.03.2024'])['errors'][0]
        );
        $this->assertSame(
            'when: When is not a valid calendar date.',
            $validator->validate(['when' => '2024-13-01'])['errors'][0]
        );
        // Measured on PHP 8.2 and pinned as-is: the calendar check is
        // `@strtotime() === false`, and strtotime() rolls 2024-02-31 over to
        // March 2 instead of failing. So an impossible-in-this-year date passes.
        // This is the behaviour BEFORE the split too — a pure move does not fix
        // it, and pretending otherwise would hide it. Recorded on the row.
        $this->assertTrue(
            $validator->validate(['when' => '2024-02-31'])['valid'],
            'strtotime() accepts the rollover — see the QUALITY-08 row note'
        );
        $this->assertTrue($validator->validate(['when' => '2024-03-15'])['valid']);
    }

    public function testTheAcceptAttributeIsEnforcedOnFilesAndImages(): void
    {
        // E29: `accept` used to be decorative — written onto the input, checked
        // by nothing on save. The rule lives with the validator now.
        $validator = $this->validatorFor([
            'doc' => ['type' => 'file', 'label' => 'Doc', 'accept' => 'application/pdf'],
        ]);

        $result = $validator->validate(['doc' => 'notes.txt']);

        $this->assertFalse($result['valid']);
        $this->assertSame('doc: Doc must match the accepted types: application/pdf.', $result['errors'][0]);
        $this->assertTrue($validator->validate(['doc' => 'report.pdf'])['valid']);
    }

    public function testPatternAndMaxlengthArePartOfTheSameRulePass(): void
    {
        $validator = $this->validatorFor([
            'code' => [
                'type' => 'text',
                'label' => 'Code',
                'pattern' => '/^[A-Z]{3}$/',
                'maxlength' => 3,
            ],
        ]);

        $this->assertSame(
            'code: Code does not match the required format.',
            $validator->validate(['code' => 'abc'])['errors'][0]
        );
        $this->assertTrue($validator->validate(['code' => 'ABC'])['valid']);
    }

    public function testBlueprintDelegatesAndKeepsItsPublicContract(): void
    {
        // Decision 0031 § 2: the FQCN and the method are the contract; the rules
        // moved, the entry point did not.
        $blueprint = new Blueprint();
        $blueprint->parse(['fields' => ['mail' => ['type' => 'email', 'label' => 'E-Mail']]]);

        $result = $blueprint->validate(['mail' => 'nope']);

        $this->assertFalse($result['valid']);
        $this->assertSame('mail: E-Mail must be a valid email address.', $result['errors'][0]);
    }

    public function testTheRulesDoNotLiveInTheBlueprintAnymore(): void
    {
        // The anti-dodge companion: a delegator that keeps a private copy of the
        // rules next to the new class would pass every test above.
        $blueprint = (string) file_get_contents(BASE_PATH . '/modules/content/src/entries/blueprint.php');
        $validator = (string) file_get_contents(BASE_PATH . '/modules/content/src/entries/blueprint-validator.php');

        foreach (
            [
                'validateField', 'validateEmail', 'validateUrl', 'validateNumber', 'validateSelect',
                'validateMultiSelect', 'validateDateType', 'validateImageType', 'validateFileType',
                'validateTelType', 'validateStructureType', 'validateDefaultType',
                'applyNameBasedValidation', 'acceptAllows',
            ] as $method
        ) {
            $this->assertStringNotContainsString(
                "function {$method}(",
                $blueprint,
                "blueprint.php still defines {$method}() — the move left a copy behind"
            );
            $this->assertStringContainsString(
                "function {$method}(",
                $validator,
                "blueprint-validator.php must own {$method}()"
            );
        }

        $this->assertStringNotContainsString('ACCEPT_MEDIA_EXTENSIONS', $blueprint);
    }
}
