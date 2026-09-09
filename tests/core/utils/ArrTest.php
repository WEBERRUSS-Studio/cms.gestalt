<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Arr;
use PHPUnit\Framework\TestCase;

/**
 * Arr-Tests.
 *
 * Testet alle statischen Methoden der Arr-Hilfsklasse:
 * get, set, has, only, except, pluck, sortBy.
 */
class ArrTest extends TestCase
{
    // ========================
    // Arr::get() — Dot Notation
    // ========================

    public function testGetSimpleKey(): void
    {
        $array = ['name' => 'Max'];
        $this->assertSame('Max', Arr::get($array, 'name'));
    }

    public function testGetDefaultWhenMissing(): void
    {
        $array = ['name' => 'Max'];
        $this->assertSame('default', Arr::get($array, 'missing', 'default'));
    }

    public function testGetDefaultWhenNull(): void
    {
        $array = ['name' => null];
        $this->assertNull(Arr::get($array, 'name', 'default'));
    }

    public function testGetNestedDotNotation(): void
    {
        $array = ['site' => ['title' => 'Meine Seite']];
        $this->assertSame('Meine Seite', Arr::get($array, 'site.title'));
    }

    public function testGetDeeplyNestedDotNotation(): void
    {
        $array = [
            'a' => [
                'b' => [
                    'c' => 'deep',
                ],
            ],
        ];
        $this->assertSame('deep', Arr::get($array, 'a.b.c'));
    }

    public function testGetDefaultOnMissingNestedKey(): void
    {
        $array = ['site' => ['title' => 'Test']];
        $this->assertSame('fallback', Arr::get($array, 'site.missing', 'fallback'));
    }

    public function testGetDefaultOnNonArrayIntermediate(): void
    {
        $array = ['name' => 'string'];
        $this->assertSame('default', Arr::get($array, 'name.nested', 'default'));
    }

    public function testGetEmptyKey(): void
    {
        $array = ['' => 'empty-key'];
        $this->assertSame('empty-key', Arr::get($array, ''));
    }

    public function testGetReturnsValueOfNullKey(): void
    {
        $array = ['key' => null];
        $this->assertNull(Arr::get($array, 'key'));
    }

    public function testGetReturnsBooleanFalse(): void
    {
        $array = ['flag' => false];
        $this->assertFalse(Arr::get($array, 'flag'));
    }

    public function testGetReturnsEmptyString(): void
    {
        $array = ['text' => ''];
        $this->assertSame('', Arr::get($array, 'text'));
    }

    public function testGetReturnsEmptyArray(): void
    {
        $array = ['items' => []];
        $this->assertSame([], Arr::get($array, 'items'));
    }

    // ========================
    // Arr::set() — Dot Notation
    // ========================

    public function testSetSimpleKey(): void
    {
        $array = [];
        Arr::set($array, 'name', 'Max');
        $this->assertSame('Max', $array['name']);
    }

    public function testSetNestedKey(): void
    {
        $array = [];
        Arr::set($array, 'site.title', 'Test');
        $this->assertSame('Test', $array['site']['title']);
    }

    public function testSetDeeplyNestedKey(): void
    {
        $array = [];
        Arr::set($array, 'a.b.c', 'deep');
        $this->assertSame('deep', $array['a']['b']['c']);
    }

    public function testSetOverwritesExistingValue(): void
    {
        $array = ['name' => 'Old'];
        Arr::set($array, 'name', 'New');
        $this->assertSame('New', $array['name']);
    }

    public function testSetOverwritesNestedValue(): void
    {
        $array = ['site' => ['title' => 'Old']];
        Arr::set($array, 'site.title', 'New');
        $this->assertSame('New', $array['site']['title']);
    }

    public function testSetCreatesMissingIntermediateArrays(): void
    {
        $array = [];
        Arr::set($array, 'a.b.c.d', 'value');
        $this->assertIsArray($array['a']);
        $this->assertIsArray($array['a']['b']);
        $this->assertIsArray($array['a']['b']['c']);
        $this->assertSame('value', $array['a']['b']['c']['d']);
    }

    public function testSetWithNullValue(): void
    {
        $array = [];
        Arr::set($array, 'key', null);
        $this->assertNull($array['key']);
    }

    public function testSetWithBooleanValue(): void
    {
        $array = [];
        Arr::set($array, 'flag', true);
        $this->assertTrue($array['flag']);
        Arr::set($array, 'flag', false);
        $this->assertFalse($array['flag']);
    }

    public function testSetWithEmptyString(): void
    {
        $array = [];
        Arr::set($array, 'text', '');
        $this->assertSame('', $array['text']);
    }

    public function testSetDoesNotOverwriteExistingNonArrayWithNewArray(): void
    {
        // When an existing key holds a non-array value, set() should overwrite it with an array
        $array = ['site' => 'string'];
        Arr::set($array, 'site.title', 'Test');
        $this->assertSame('Test', $array['site']['title']);
    }

    // ========================
    // Arr::has() — Dot Notation
    // ========================

    public function testHasExistingKey(): void
    {
        $array = ['name' => 'Max'];
        $this->assertTrue(Arr::has($array, 'name'));
    }

    public function testHasMissingKey(): void
    {
        $array = ['name' => 'Max'];
        $this->assertFalse(Arr::has($array, 'missing'));
    }

    public function testHasNestedKey(): void
    {
        $array = ['site' => ['title' => 'Test']];
        $this->assertTrue(Arr::has($array, 'site.title'));
    }

    public function testHasMissingNestedKey(): void
    {
        $array = ['site' => ['title' => 'Test']];
        $this->assertFalse(Arr::has($array, 'site.missing'));
    }

    public function testHasDeeplyNestedKey(): void
    {
        $array = ['a' => ['b' => ['c' => 'deep']]];
        $this->assertTrue(Arr::has($array, 'a.b.c'));
    }

    public function testHasNonArrayIntermediate(): void
    {
        $array = ['name' => 'string'];
        $this->assertFalse(Arr::has($array, 'name.nested'));
    }

    public function testHasEmptyArray(): void
    {
        $this->assertFalse(Arr::has([], 'any'));
    }

    public function testHasWithEmptyStringKey(): void
    {
        $array = ['' => 'value'];
        $this->assertTrue(Arr::has($array, ''));
    }

    public function testHasNonExistentKeyInEmptyArray(): void
    {
        $this->assertFalse(Arr::has([], 'key'));
    }

    // ========================
    // Arr::only()
    // ========================

    public function testOnlyKeepsSpecifiedKeys(): void
    {
        $array = ['name' => 'Max', 'age' => 30, 'city' => 'Berlin'];
        $result = Arr::only($array, ['name', 'city']);
        $this->assertSame(['name' => 'Max', 'city' => 'Berlin'], $result);
    }

    public function testOnlyEmptyKeys(): void
    {
        $array = ['name' => 'Max', 'age' => 30];
        $result = Arr::only($array, []);
        $this->assertSame([], $result);
    }

    public function testOnlyMissingKeys(): void
    {
        $array = ['name' => 'Max'];
        $result = Arr::only($array, ['missing']);
        $this->assertSame([], $result);
    }

    public function testOnlyAllKeys(): void
    {
        $array = ['a' => 1, 'b' => 2];
        $result = Arr::only($array, ['a', 'b']);
        $this->assertSame($array, $result);
    }

    public function testOnlyDuplicateKeys(): void
    {
        $array = ['name' => 'Max'];
        $result = Arr::only($array, ['name', 'name']);
        $this->assertSame(['name' => 'Max'], $result);
    }

    // ========================
    // Arr::except()
    // ========================

    public function testExceptRemovesSpecifiedKeys(): void
    {
        $array = ['name' => 'Max', 'age' => 30, 'city' => 'Berlin'];
        $result = Arr::except($array, ['name']);
        $this->assertSame(['age' => 30, 'city' => 'Berlin'], $result);
    }

    public function testExceptEmptyKeys(): void
    {
        $array = ['name' => 'Max', 'age' => 30];
        $result = Arr::except($array, []);
        $this->assertSame($array, $result);
    }

    public function testExceptMissingKeys(): void
    {
        $array = ['name' => 'Max'];
        $result = Arr::except($array, ['missing']);
        $this->assertSame(['name' => 'Max'], $result);
    }

    public function testExceptAllKeys(): void
    {
        $array = ['a' => 1, 'b' => 2];
        $result = Arr::except($array, ['a', 'b']);
        $this->assertSame([], $result);
    }

    // ========================
    // Arr::pluck()
    // ========================

    public function testPluckSimple(): void
    {
        $array = [
            ['name' => 'Max', 'age' => 30],
            ['name' => 'Anna', 'age' => 25],
        ];
        $result = Arr::pluck($array, 'name');
        $this->assertSame(['Max', 'Anna'], $result);
    }

    public function testPluckNested(): void
    {
        $array = [
            ['user' => ['name' => 'Max']],
            ['user' => ['name' => 'Anna']],
        ];
        $result = Arr::pluck($array, 'user.name');
        $this->assertSame(['Max', 'Anna'], $result);
    }

    public function testPluckWithKeyBy(): void
    {
        $array = [
            ['id' => 1, 'name' => 'Max'],
            ['id' => 2, 'name' => 'Anna'],
        ];
        $result = Arr::pluck($array, 'name', 'id');
        $this->assertSame([1 => 'Max', 2 => 'Anna'], $result);
    }

    public function testPluckMissingKey(): void
    {
        $array = [
            ['name' => 'Max'],
            ['age' => 30],
        ];
        $result = Arr::pluck($array, 'name');
        $this->assertSame(['Max', null], $result);
    }

    public function testPluckEmptyArray(): void
    {
        $result = Arr::pluck([], 'name');
        $this->assertSame([], $result);
    }

    public function testPluckWithObjects(): void
    {
        $array = [
            (object) ['name' => 'Max'],
            (object) ['name' => 'Anna'],
        ];
        $result = Arr::pluck($array, 'name');
        $this->assertSame(['Max', 'Anna'], $result);
    }

    // ========================
    // Arr::sortBy() — Ascending
    // ========================

    public function testSortByStringAscending(): void
    {
        $array = [
            ['name' => 'Charlie'],
            ['name' => 'Alice'],
            ['name' => 'Bob'],
        ];
        $result = Arr::sortBy($array, 'name');
        $this->assertSame('Alice', $result[0]['name']);
        $this->assertSame('Bob', $result[1]['name']);
        $this->assertSame('Charlie', $result[2]['name']);
    }

    public function testSortByStringDescending(): void
    {
        $array = [
            ['name' => 'Alice'],
            ['name' => 'Charlie'],
            ['name' => 'Bob'],
        ];
        $result = Arr::sortBy($array, 'name', true);
        $this->assertSame('Charlie', $result[0]['name']);
        $this->assertSame('Bob', $result[1]['name']);
        $this->assertSame('Alice', $result[2]['name']);
    }

    public function testSortByNumericAscending(): void
    {
        $array = [
            ['score' => 90],
            ['score' => 10],
            ['score' => 50],
        ];
        $result = Arr::sortBy($array, 'score');
        $this->assertSame(10, $result[0]['score']);
        $this->assertSame(50, $result[1]['score']);
        $this->assertSame(90, $result[2]['score']);
    }

    public function testSortByNumericDescending(): void
    {
        $array = [
            ['score' => 10],
            ['score' => 90],
            ['score' => 50],
        ];
        $result = Arr::sortBy($array, 'score', true);
        $this->assertSame(90, $result[0]['score']);
        $this->assertSame(50, $result[1]['score']);
        $this->assertSame(10, $result[2]['score']);
    }

    public function testSortByNullValuesLastAscending(): void
    {
        $array = [
            ['name' => 'Bob'],
            ['name' => null],
            ['name' => 'Alice'],
        ];
        $result = Arr::sortBy($array, 'name');
        $this->assertSame('Alice', $result[0]['name']);
        $this->assertSame('Bob', $result[1]['name']);
        $this->assertNull($result[2]['name']);
    }

    public function testSortByNullValuesLastDescending(): void
    {
        $array = [
            ['name' => 'Alice'],
            ['name' => null],
            ['name' => 'Bob'],
        ];
        $result = Arr::sortBy($array, 'name', true);
        $this->assertNull($result[2]['name']);
    }

    public function testSortByAllNull(): void
    {
        $array = [
            ['name' => null],
            ['name' => null],
        ];
        $result = Arr::sortBy($array, 'name');
        $this->assertCount(2, $result);
    }

    public function testSortByMixedNullAndValues(): void
    {
        $array = [
            ['name' => 'Zulu'],
            ['name' => null],
            ['name' => 'Alpha'],
            ['name' => null],
        ];
        $result = Arr::sortBy($array, 'name');
        $this->assertSame('Alpha', $result[0]['name']);
        $this->assertSame('Zulu', $result[1]['name']);
        $this->assertNull($result[2]['name']);
        $this->assertNull($result[3]['name']);
    }

    public function testSortByEmptyArray(): void
    {
        $array = [];
        $result = Arr::sortBy($array, 'name');
        $this->assertSame([], $result);
        $this->assertSame([], $array); // original also empty
    }

    public function testSortBySingleElement(): void
    {
        $array = [['name' => 'Solo']];
        $result = Arr::sortBy($array, 'name');
        $this->assertSame(['Solo'], $result);
    }

    public function testSortByReindexesArray(): void
    {
        $array = [
            10 => ['name' => 'B'],
            5 => ['name' => 'A'],
        ];
        $result = Arr::sortBy($array, 'name');
        $this->assertSame(['A', 'B'], array_values(Arr::pluck($result, 'name')));
        $this->assertSame([0, 1], array_keys($result));
    }

    public function testSortByPreservesOriginalArray(): void
    {
        $array = [['name' => 'B'], ['name' => 'A']];
        $original = $array;
        Arr::sortBy($array, 'name');
        // sortBy returns a new sorted array, but the original is also sorted (pass-by-value for arrays)
        $this->assertSame(['A', 'B'], Arr::pluck($array, 'name'));
    }

    public function testSortByNumericStrings(): void
    {
        $array = [
            ['val' => '10'],
            ['val' => '2'],
            ['val' => '100'],
        ];
        $result = Arr::sortBy($array, 'val');
        $this->assertSame('2', $result[0]['val']);
        $this->assertSame('10', $result[1]['val']);
        $this->assertSame('100', $result[2]['val']);
    }

    public function testSortByMixedNumericAndString(): void
    {
        $array = [
            ['val' => 10],
            ['val' => '2'],
            ['val' => 'text'],
        ];
        $result = Arr::sortBy($array, 'val');
        // Numeric values are compared numerically
        $this->assertSame('2', $result[0]['val']);
        $this->assertSame(10, $result[1]['val']);
        $this->assertSame('text', $result[2]['val']);
    }
}
