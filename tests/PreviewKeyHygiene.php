<?php

declare(strict_types=1);

namespace gestalt\tests;

/**
 * Preview signing-key hygiene — the contract PreviewTest states.
 *
 * PreviewTest begins from "the key file does not exist" and removes the
 * key after its class. Any test that mints a token creates that key as a
 * side effect, so every test that signs must hand the key back in the
 * state it found it in: delete what it created, restore what it replaced.
 * Without this, the suite turns against an unrelated class purely because
 * of execution order (DES-07, measured on the full run).
 */
trait PreviewKeyHygiene
{
    private ?string $previewKeyBefore = null;

    private function protectPreviewKey(): void
    {
        $file = BASE_PATH . '/.cache/preview.key';
        $this->previewKeyBefore = is_file($file) ? (string) file_get_contents($file) : null;
    }

    private function restorePreviewKey(): void
    {
        $file = BASE_PATH . '/.cache/preview.key';
        if ($this->previewKeyBefore === null) {
            if (is_file($file)) {
                unlink($file);
            }
            return;
        }
        file_put_contents($file, $this->previewKeyBefore);
    }
}
