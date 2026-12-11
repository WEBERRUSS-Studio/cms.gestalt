<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use PHPUnit\Framework\TestCase;

/**
 * Conditional field visibility at the Blueprint boundary (v1.3 TASK-06).
 *
 * ConditionEvaluator itself was tested (ConditionEvaluatorTest), but the
 * Blueprint boundary that feeds it — isVisible()/filterConditionalFields() —
 * was measured 2026-12-11 against the shapes that actually flow through it:
 *
 *   - a saved entry carries YAML-typed values (true, 7);
 *   - a panel save posts FormData strings ("1" for a checked checkbox, "7").
 *
 * On the posted shape, `show_author === true` evaluated FALSE — so the save
 * path silently stripped the conditionally-shown field's value on every
 * write (measured: author_name vanished from filterConditionalFields output
 * while its condition field stayed). And the map form the task row itself
 * documents (`if: { show_author: true }`) evaluated false against every
 * shape, so a row-compliant blueprint hid the field always.
 *
 * The contract this file pins: the Blueprint evaluates conditions against
 * the field's declared type — a checked checkbox reads true, a numeric
 * string reads numeric — and the map form means AND of strict equalities.
 * Type-sensitivity where it was never about form encoding (string fields)
 * stays strict, and a condition that evaluates false still strips.
 */
final class BlueprintConditionalFieldsTest extends TestCase
{
    private function conditionalBlueprint(): Blueprint
    {
        return new Blueprint([
            'fields' => [
                'show_author' => ['type' => 'checkbox', 'label' => 'Show author'],
                'author_name' => [
                    'type' => 'text',
                    'label' => 'Author',
                    'if' => ['and' => ['show_author === true']],
                ],
                'count' => ['type' => 'number', 'label' => 'Count'],
                'badge' => [
                    'type' => 'text',
                    'label' => 'Badge',
                    'if' => ['and' => ['count >= 5']],
                ],
            ],
        ]);
    }

    // ── The save-path shape: FormData strings ──────────────────────

    public function testBooleanConditionHoldsForCheckedCheckboxPostShape(): void
    {
        $bp = $this->conditionalBlueprint();
        $posted = ['show_author' => '1', 'author_name' => 'Ada', 'count' => '7', 'badge' => 'x'];

        $this->assertTrue(
            $bp->isVisible('author_name', $posted),
            'a checked checkbox posts "1"; the condition show_author === true must read it as true — '
                . 'otherwise every panel save strips the conditional field\'s value (measured 2026-12-11)'
        );
        $this->assertArrayHasKey('author_name', $bp->filterConditionalFields($posted));
    }

    public function testBooleanConditionStripsForUncheckedCheckboxPostShape(): void
    {
        $bp = $this->conditionalBlueprint();
        $posted = ['show_author' => '0', 'author_name' => 'Ada', 'count' => '7', 'badge' => 'x'];

        $this->assertFalse($bp->isVisible('author_name', $posted));
        $this->assertArrayNotHasKey('author_name', $bp->filterConditionalFields($posted));
    }

    public function testNumberConditionComparesNumericallyAcrossPostStrings(): void
    {
        $bp = $this->conditionalBlueprint();

        $this->assertTrue($bp->isVisible('badge', ['count' => '7']));
        $this->assertFalse($bp->isVisible('badge', ['count' => '3']));
        $this->assertFalse($bp->isVisible('badge', ['count' => 'not-a-number']));
    }

    // ── The saved shape: YAML-typed values (regression guard) ──────

    public function testTypedConditionsKeepWorkingForSavedData(): void
    {
        $bp = $this->conditionalBlueprint();
        $saved = ['show_author' => true, 'author_name' => 'Ada', 'count' => 7, 'badge' => 'x'];

        $this->assertTrue($bp->isVisible('author_name', $saved));
        $this->assertTrue($bp->isVisible('badge', $saved));

        $falseSaved = ['show_author' => false, 'author_name' => 'Ada'];
        $this->assertFalse($bp->isVisible('author_name', $falseSaved));
    }

    // ── The map form the task row documents ─────────────────────────

    public function testMapFormConditionIsAndOfStrictEqualities(): void
    {
        $bp = new Blueprint([
            'fields' => [
                'show_author' => ['type' => 'checkbox', 'label' => 'Show'],
                'status' => ['type' => 'select', 'options' => ['draft' => 'Draft', 'live' => 'Live']],
                'author_name' => [
                    'type' => 'text',
                    'if' => ['show_author' => true, 'status' => 'live'],
                ],
            ],
        ]);

        // posted shape: checked + live → visible
        $this->assertTrue($bp->isVisible('author_name', ['show_author' => '1', 'status' => 'live']));
        // one clause false → hidden
        $this->assertFalse($bp->isVisible('author_name', ['show_author' => '1', 'status' => 'draft']));
        // saved shape → same verdict
        $this->assertTrue($bp->isVisible('author_name', ['show_author' => true, 'status' => 'live']));
    }

    // ── What must NOT change ────────────────────────────────────────

    public function testStringFieldComparisonStaysStrictlyTyped(): void
    {
        $bp = new Blueprint([
            'fields' => [
                'kind' => ['type' => 'text'],
                'extra' => ['type' => 'text', 'if' => ['and' => ['kind === "special"']]],
            ],
        ]);

        $this->assertTrue($bp->isVisible('extra', ['kind' => 'special']));
        $this->assertFalse($bp->isVisible('extra', ['kind' => 'other']));
    }

    public function testUnconditionedFieldsAreNeverStripped(): void
    {
        $bp = $this->conditionalBlueprint();
        $posted = ['show_author' => '0', 'count' => '1'];

        $out = $bp->filterConditionalFields($posted);
        $this->assertArrayHasKey('show_author', $out);
        $this->assertArrayHasKey('count', $out);
    }

    public function testFormSchemaStillCarriesTheNormalizedCondition(): void
    {
        // The panel receives schema[name]['if'] — the map form must arrive in
        // a shape the panel's evaluator implements, not the old always-false one.
        $bp = new Blueprint([
            'fields' => [
                'show_author' => ['type' => 'checkbox'],
                'author_name' => ['type' => 'text', 'if' => ['show_author' => true]],
            ],
        ]);
        $schema = $bp->formSchema();
        $this->assertArrayHasKey('if', $schema['author_name']);

        // And whatever shape it is, evaluating it against the posted shape is true.
        $this->assertTrue(
            $bp->isVisible('author_name', ['show_author' => '1', 'author_name' => 'Ada'])
        );
    }

    public function testNotClauseInvertsTheInnerCondition(): void
    {
        // AC 6.2 sketches and/or/not — and: and or: shipped 2026-07; not:
        // is the third group this row names, so the group set closes here.
        $bp = new Blueprint([
            'fields' => [
                'kind' => ['type' => 'text'],
                'extra' => ['type' => 'text', 'if' => ['not' => 'kind === "special"']],
            ],
        ]);

        $this->assertTrue($bp->isVisible('extra', ['kind' => 'normal']));
        $this->assertFalse($bp->isVisible('extra', ['kind' => 'special']));
        // not over a group, and not-of-missing is true (the inner is false):
        $this->assertTrue($bp->isVisible('extra', []));
    }
}
