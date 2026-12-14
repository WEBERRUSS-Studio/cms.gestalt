<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\Auth;
use gestalt\tests\Support\SiteConfigFixture;
use gestalt\tests\TestCase;

/**
 * Resource permissions — the restriction layered on top of a role.
 *
 * The role map (core/security/auth-permissions.php — the permissions seam of
 * the Auth facade since GODFILE-12) decides *what* a role may do
 * (`entry.edit`, `page.edit`, …). `resource_permissions` in site/config.php
 * decides *on which* collections/pages it may do it. Two halves of finding 5
 * from the 2026-11-28 audit, both pinned here:
 *
 * 1. With no `resource_permissions` block configured — the state of every real
 *    install, measured 2026-11-28 — hasResourcePermission() returned false for
 *    everyone but an admin. So `redakteur`/`autor` were denied every entry
 *    write (403) even though the docs and the panel promise they can write,
 *    while the endpoints that never called the guard let them write anything.
 * 2. Once a block IS configured it must be strict, so arming it cannot leave a
 *    cross-collection IDOR behind at the endpoints that never checked it.
 */
class AuthResourcePermissionTest extends TestCase
{
    use \gestalt\tests\SiteConfigHygiene;

    private const PASSWORD = 'resource-permission-test-password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->protectSiteConfig();
        // Auth::$user is a per-process cache; without this the previous test's
        // user answers the next test's permission question.
        Auth::logout();
        $this->clearSession();
    }

    protected function tearDown(): void
    {
        Auth::logout();
        $this->clearSession();
        // QUALITY-69: the config bytes go back before anything else reads them.
        $this->restoreSiteConfig();
        parent::tearDown();
    }

    /**
     * @param array<int,array<string,mixed>> $users
     * @param array<string,mixed>            $extra
     */
    private function configure(array $users, array $extra = []): void
    {
        SiteConfigFixture::write(SITE_CONFIG_FILE, $users, $extra);
    }

    /**
     * @return array<string,mixed> a config user row with a real (cheap) hash
     */
    private function userRow(string $username, string $role): array
    {
        return [
            'username' => $username,
            'password' => Auth::hash(self::PASSWORD),
            'role' => $role,
            'password_changed_at' => time(),
        ];
    }

    /**
     * Log in through Auth::attempt() rather than writing $_SESSION by hand:
     * Auth::user() starts the session itself, so a hand-written session array is
     * replaced before it is read, and attempt() is also what fills the user cache
     * the permission layer reads. The suite runs Argon2 cheap (tests/bootstrap).
     */
    private function login(string $username): void
    {
        $this->startTestSession();
        $this->assertTrue(
            Auth::attempt($username, self::PASSWORD),
            "fixture user {$username} must be able to log in"
        );
    }

    /**
     * @param array<string,array<string,array<string>>> $usersBlocks
     */
    private function restrict(array $usersBlocks): void
    {
        $this->configure(
            [$this->userRow('redakteur', 'redakteur')],
            ['resource_permissions' => ['users' => $usersBlocks]]
        );
        $this->login('redakteur');
    }

    public function testWithoutAResourceBlockTheRolePermissionDecides(): void
    {
        $this->configure([$this->userRow('redakteur', 'redakteur')]);
        $this->login('redakteur');

        $this->assertTrue(
            Auth::hasResourcePermission('collection', 'news'),
            'no block configured means no resource restriction — the role already decided entry.edit'
        );
        $this->assertTrue(Auth::hasResourcePermission('page', 'about'));
        $this->assertSame(
            ['news', 'legal'],
            Auth::filterAccessibleResources('collection', ['news', 'legal']),
            'an unconfigured user sees every collection, as the role ladder promises'
        );
    }

    public function testAConfiguredBlockIsStrictForTheTypeItNames(): void
    {
        $this->restrict(['redakteur' => ['collection' => ['news']]]);

        $this->assertTrue(Auth::hasResourcePermission('collection', 'news'));
        $this->assertFalse(
            Auth::hasResourcePermission('collection', 'legal'),
            'a named type restricts to its members'
        );
        $this->assertFalse(
            Auth::hasResourcePermission('page', 'about'),
            'once a block exists, a type it does not name stays closed'
        );
        $this->assertSame(['news'], Auth::filterAccessibleResources('collection', ['news', 'legal']));
    }

    public function testAWildcardInsideABlockOpensTheWholeType(): void
    {
        $this->restrict(['redakteur' => ['collection' => ['*']]]);

        $this->assertTrue(Auth::hasResourcePermission('collection', 'news'));
        $this->assertTrue(Auth::hasResourcePermission('collection', 'legal'));
        $this->assertFalse(Auth::hasResourcePermission('page', 'about'));
    }

    public function testAnExplicitlyEmptyBlockClosesEverythingForThatUser(): void
    {
        $this->restrict(['redakteur' => []]);

        $this->assertFalse(Auth::hasResourcePermission('collection', 'news'));
        $this->assertSame([], Auth::filterAccessibleResources('collection', ['news', 'legal']));
    }

    public function testAUserWithoutABlockIsStillOpenWhileAnotherUserIsRestricted(): void
    {
        $this->configure(
            [
                $this->userRow('redakteur', 'redakteur'),
                $this->userRow('autor', 'autor'),
            ],
            ['resource_permissions' => ['users' => ['autor' => ['collection' => ['news']]]]]
        );
        $this->login('redakteur');

        $this->assertTrue(
            Auth::hasResourcePermission('collection', 'legal'),
            'restricting one user must not silently restrict the others'
        );
    }

    public function testAnAdminIsNeverBlockedByAResourceBlock(): void
    {
        $this->configure(
            [$this->userRow('admin', 'admin')],
            ['resource_permissions' => ['users' => ['admin' => ['collection' => ['news']]]]]
        );
        $this->login('admin');

        $this->assertTrue(Auth::hasResourcePermission('collection', 'legal'));
        $this->assertSame(['news', 'legal'], Auth::filterAccessibleResources('collection', ['news', 'legal']));
    }

    /**
     * A hand-corrupted block: one well-formed type, one entry that is not an
     * array. effectiveResourceBlock() drops the malformed record at the
     * boundary, so the type reads as "not configured" — closed, exactly what
     * the callers' is_array guards used to decide themselves (ARCH-13 batch 3).
     */
    public function testAMalformedBlockEntryIsDroppedAndStaysClosed(): void
    {
        $this->configure(
            [$this->userRow('redakteur', 'redakteur')],
            ['resource_permissions' => ['users' => ['redakteur' => [
                'collection' => ['news'],
                'page' => 'not-an-array',
            ]]]]
        );
        $this->login('redakteur');

        $this->assertTrue(Auth::hasResourcePermission('collection', 'news'));
        $this->assertFalse(
            Auth::hasResourcePermission('page', 'about'),
            'a malformed entry stays closed, not fatal'
        );
        $this->assertSame(
            ['collection' => ['news']],
            Auth::getResourcePermissions('redakteur'),
            'the malformed type does not surface to the panel'
        );
    }
}
