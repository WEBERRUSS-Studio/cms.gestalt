<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\password;

use PHPUnit\Framework\TestCase;
use PasswordGate\Gate;
use PasswordGate\GateState;
use PasswordGate\GateGuard;
use PasswordGate\GateView;

require_once __DIR__ . '/../../../extensions/password/lib/bootstrap.php';

/**
 * GODFILE-20 — the gate.php split's own net.
 *
 * gate.php (948 lines) moved its methods verbatim into three domain classes
 * (the house rule for lib/ is one class per file) and kept Gate as the public
 * facade: every method delegates, every constant stays, so all call sites —
 * and the whole mirrored suite — are unchanged. The mirrored suite is the
 * behaviour net; this test pins the split's structure: the domain classes
 * exist and carry the methods the facade delegates to, every file stays under
 * the ceiling, and the delegation actually runs through the facade.
 */
final class GateSplitTest extends TestCase
{
    /** The facade's delegating public methods and their domain class. */
    private const DELEGATIONS = [
        'boot' => 'GateState',
        'reset' => 'GateState',
        'useConfigForTests' => 'GateState',
        'config' => 'GateState',
        'fileConfig' => 'GateState',
        'runtimeConfig' => 'GateState',
        'saveConfig' => 'GateState',
        'updateConfig' => 'GateState',
        'isArmed' => 'GateGuard',
        'evaluate' => 'GateGuard',
        'sessionAuthed' => 'GateGuard',
        'entryPath' => 'GateGuard',
        'publicPaths' => 'GateGuard',
        'refusedPaths' => 'GateGuard',
        'isPublicPath' => 'GateGuard',
        'enforce' => 'GateGuard',
        'markAuthenticated' => 'GateGuard',
        'invalidate' => 'GateGuard',
        'status' => 'GateGuard',
        'basePath' => 'GateView',
        'loginAction' => 'GateView',
        'challengeHtml' => 'GateView',
    ];

    public function testEveryFileOfTheSplitIsUnderTheCeiling(): void
    {
        foreach (['gate', 'gate-state', 'gate-guard', 'gate-view'] as $file) {
            $path = dirname(__DIR__, 3) . '/extensions/password/lib/' . $file . '.php';
            $this->assertFileExists($path, $file . '.php is missing — the split lost a file');

            $lines = count(file($path, FILE_IGNORE_NEW_LINES));
            $this->assertLessThanOrEqual(
                600,
                $lines,
                $file . '.php measures ' . $lines . ' lines — the ceiling is 600'
            );
        }
    }

    public function testTheDomainClassesDeclareAndCarryTheDelegatedMethods(): void
    {
        foreach (self::DELEGATIONS as $method => $domain) {
            $class = 'PasswordGate\\' . $domain;
            $this->assertTrue(
                class_exists($class),
                $domain . ' is not declared — the facade delegates to a class that does not exist'
            );
            $this->assertTrue(
                method_exists($class, $method),
                $domain . '::' . $method . '() is missing — the facade would fatal on delegation'
            );
        }
    }

    public function testTheFacadeKeepsEveryConstantTheCallSitesUse(): void
    {
        foreach (
            ['SESSION_KEY', 'ERROR_FLAG', 'MIN_SESSION_MINUTES', 'MAX_SESSION_MINUTES',
             'MAX_PASSWORD_LENGTH', 'PUBLIC_PATHS_KEY', 'RUNTIME_CONFIG_FILE'] as $const
        ) {
            $this->assertTrue(
                defined(Gate::class . '::' . $const),
                'Gate::' . $const . ' is gone — a call site would fatal'
            );
        }
    }

    public function testTheDelegationActuallyRunsThroughTheFacade(): void
    {
        Gate::reset();
        Gate::useConfigForTests([
            'enabled' => true,
            'password_hash' => 'x',
            'public_paths' => ['rss/feed.php'],
        ]);

        // The pure decision runs through the facade into GateGuard.
        $this->assertSame('challenge', Gate::evaluate(Gate::config(), []));
        $this->assertTrue(Gate::isArmed(Gate::config()));
        $this->assertSame(
            ['rss/feed.php'],
            Gate::publicPaths(Gate::config())
        );
        $this->assertStringEndsWith(
            'extensions/password/login.php',
            Gate::loginAction(),
            'loginAction must stay a string through the facade'
        );

        Gate::reset();
        Gate::useConfigForTests(null);
        $this->assertIsArray(Gate::config(), 'the merged config stays an array after reset');
    }
}