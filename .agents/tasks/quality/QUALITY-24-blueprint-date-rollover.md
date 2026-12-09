# QUALITY-24: A `date` field accepts a day that does not exist

> **Priority:** 🟡 P2 | **Status:** 🔴 Open
> **Created:** 2026-12-09 | **Evidence base:** measured 2026-12-09 on `main` @ `032efe71` —
> `modules/content/src/entries/blueprint.php`, `validateDateType()`; re-read after the
> QUALITY-08 split 3 move, which is where the method lives now
> (`modules/content/src/entries/blueprint-validator.php:147`)
> **Source:** found while writing the characterization test for QUALITY-08 split 3 — the
> test was supposed to pin "an impossible date is rejected" and did not pass

The calendar half of the date rule does not check the calendar. It checks that
`strtotime()` did not return `false`, and `strtotime()` does not reject a day that
does not exist — it rolls it over.

## Measured

`validateDateType()` (`blueprint-validator.php:147`) is two steps:

```php
if (!preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2})?)?$/', $value)) {
    $errors[] = "{$label} must be a valid date in YYYY-MM-DD format.";
} elseif (@strtotime($value) === false) {
    $errors[] = "{$label} is not a valid calendar date.";
}
```

| input | shape check | `strtotime() === false` | verdict |
| --- | --- | --- | --- |
| `15.03.2024` | fails | — | rejected (correct) |
| `2024-13-01` | passes | true | rejected (correct) |
| `0000-00-00` | passes | true | rejected (correct) |
| **`2024-02-31`** | passes | **false** | **accepted** (wrong — no such day) |
| **`2024-04-31`** | passes | **false** | **accepted** (wrong) |
| `2024-03-15` | passes | false | accepted (correct) |

PHP 8.2 measures (`php -r 'var_dump(strtotime("2024-02-31") !== false);'` → `bool(true)`);
`checkdate(2, 31, 2024)` → `false`. The gap is day-of-month overflow in short months,
which is exactly the case a human mistypes and a form field does not stop: the panel
uses `<input type="date">`, but the API takes the value straight from the request.

**Why it matters:** the prime directive is never trust input, and this is the field
type whose whole contract is "a real date". A saved `2024-02-31` reaches a collection
entry, survives every later read, and becomes whatever the frontend does with a date
that does not exist (`strtotime()` again, on the way out). It is small, it is cheap to
close, and it is a real hole, not a style point.

**Why it is a row and not a drive-by:** QUALITY-08 split 3 is a pure move and stayed
one. Moving code and changing behaviour in the same PR makes both unreviewable, so the
move pinned the current behaviour instead (the test
`BlueprintValidatorTest::testDateRulesRejectBothShapeAndCalendar` asserts the rollover
is accepted, with a comment naming this row) and the fix belongs here.

## Subtasks

- [ ] 1. Fix the calendar half with the primitive that was meant for it: capture the
      three components from the regex and call `checkdate((int) $m, (int) $d, (int) $y)`.
      Keep the message (`{label} is not a valid calendar date.`) — it is already right,
      it just was not reachable for this case.
- [ ] 2. Test first: the pinned rollover case flips to rejected (`2024-02-31`,
      `2024-04-31`, `2026-02-29` — 2026 is not a leap year), the correct cases stay
      accepted (`2024-02-29`, `2024-12-31`), and the ISO-with-time forms
      (`2024-03-15T09:30`) keep passing. `BlueprintValidatorTest` is the home; delete the
      "measured as-is" comment when the assertion it explains is replaced.
- [ ] 3. Check whether a stored rollover date already exists in content:
      `grep -rn "02-3[01]\|04-31\|06-31\|09-31\|11-31" content/` — report, do not
      silently rewrite content.

## Definition of Done

- [ ] The four rollover inputs are rejected, named in a test, and the mutation
      (replacing `checkdate` with `strtotime`) makes that test red.
- [ ] No other date behaviour changes: shape errors and the existing messages keep their
      wording, the flat/`fieldErrors` shapes are untouched (E34).
- [ ] Content scan reported, existing entries left alone unless the report says otherwise.

## Notes

- `core/utils/validator.php` has no date rule of its own (measured: no `checkdate` and
  no date filter anywhere in `core/`, `modules/`, `api/` — the grep is in the evidence
  base above), so there is one place to fix and no shared helper to introduce for one
  call site.
