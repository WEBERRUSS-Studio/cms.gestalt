<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\extensions\ExtensionGenerator;

/**
 * make:extension — the shell door onto the one scaffold generator.
 *
 * The package shape lives in core/extensions/ExtensionGenerator (TASK-11
 * moved it there so the panel endpoint and this command share one
 * template — ExtensionGeneratorTest pins the two doors byte-wise). What
 * stays here is the door: flags, asking, and the console wording.
 *
 * The row's "make:field" is decided against as its own command: custom
 * field types join the FieldRegistry through a package (the seam is pinned
 * by FieldRegistryPackageSeamTest) — scaffolding a loose PHP file outside a
 * package would produce dead code, so it is a README note instead.
 */
class MakeExtensionCommand extends Command
{
    public function getName(): string
    {
        return 'make:extension';
    }

    public function getDescription(): string
    {
        return 'Scaffold an extension package (--name= [--title=] [--description=] [--target=])';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);

        $slug = self::flag($flags, 'name');
        if ($slug === '') {
            $slug = (string) $console->ask('Extension slug:');
        }

        $target = self::flag($flags, 'target') ?: BASE_PATH . '/extensions';

        try {
            $dir = ExtensionGenerator::generate(
                $slug,
                self::flag($flags, 'title'),
                self::flag($flags, 'description'),
                $target
            );
        } catch (\InvalidArgumentException $error) {
            $console->error('Invalid --name: the slug is kebab-case (make:extension --name=acme-tools).');
            return 1;
        } catch (\RuntimeException $error) {
            $console->error($error->getMessage());
            return 1;
        }

        $console->info("Extension scaffold '$slug' created at $dir.");
        $console->info('Next: add behavior through hooks/ (see the README), then upload or copy into extensions/ and activate.');
        return 0;
    }
}
