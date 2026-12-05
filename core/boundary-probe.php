<?php

declare(strict_types=1);

namespace gestalt;

/**
 * PILLAR-05 red-first proof (board DoD): "one deliberately-added forbidden
 * reference is shown failing in the branch, then removed."
 *
 * This reference is forbidden — decision 0031 § 2: Core knows the shape of a
 * package, never a package by name. `CoreBoundaryTest` must fail with this
 * file present; the very next commit removes it and the suite returns to its
 * measured state (red on the hello-world hook violation only, which that
 * task's own commit then fixes).
 *
 * The board's "How to check" cites a function call (password_gate_api_run());
 * the rule is enforced at class-reference level, which is what the token scan
 * resolves — `PasswordGate\Gate` is the class the password extension's API
 * endpoint builds on (extensions/password/lib/gate.php).
 */
final class BoundaryProbe
{
    public const GATE = \PasswordGate\Gate::class;
}