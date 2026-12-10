<?php

declare(strict_types=1);

/**
 * password — settings vocabulary.
 *
 * Same shape as the other gestalt extensions: defaults, a schema the panel page
 * renders from, the form values handed back for display (the password hash
 * never round-trips through a form) and the sanitizer that decides what a
 * submission may actually change.
 */

/**
 * Extension defaults.
 *
 * enabled=true is the *intent*: as soon as a password is set, the gate arms
 * without a second toggle. Without a hash isArmed() stays false, so a fresh
 * install can never lock the owner out.
 *
 * @return array<string, mixed>
 */
function password_gate_defaults(): array
{
    return [
        'enabled' => true,
        'password_hash' => '',
        'session_minutes' => 720,
    ];
}

/**
 * Settings form schema — consumed by this extension's panel.php.
 *
 * @return array<string, mixed>
 */
function password_gate_settings_schema(): array
{
    return [
        'sections' => [
            [
                'id' => 'gate',
                'label' => 'Gate',
                'help' => 'One shared password in front of every public page. The panel and the API are not gated — they keep their own logins, which is also how you switch the gate off again.',
                'fields' => [
                    [
                        'key' => 'enabled',
                        'type' => 'toggle',
                        'label' => 'Protect the public pages',
                        'help' => 'Off: every page is public again. With no password set the gate stays off anyway.',
                    ],
                    [
                        'key' => 'password',
                        'type' => 'password',
                        'label' => 'Site password',
                        'help' => 'Leave empty to keep the current one. Changing it logs every visitor out immediately.',
                    ],
                    [
                        'key' => 'session_minutes',
                        'type' => 'text',
                        'label' => 'Unlock time (minutes)',
                        'help' => 'How long a correct password keeps a visitor in. '
                            . \PasswordGate\Gate::MIN_SESSION_MINUTES . ' to '
                            . \PasswordGate\Gate::MAX_SESSION_MINUTES
                            . ' (30 days). Default: 720 (12 hours).',
                    ],
                ],
            ],
        ],
        'advanced' => [],
    ];
}

/**
 * Settings values for the panel form.
 *
 * The hash is internal state — the form gets an empty "password" slot plus a
 * password_set flag so the page can say "current password will be kept".
 *
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function password_gate_form_values(array $config): array
{
    $values = array_merge(password_gate_defaults(), $config);
    $values['password'] = '';
    $values['password_set'] = (string) ($values['password_hash'] ?? '') !== '';

    return $values;
}

/**
 * Sanitize a form submission against the current config.
 *
 * Rules:
 *  - enabled: any truthy value that is not the string "0"
 *  - password: empty = keep current; otherwise re-hash with the core Argon2id
 *    settings (password_verify compatible, 200 characters max)
 *  - session_minutes: integer between 15 and 43200
 *
 * The hash is NEVER read from raw input — only freshly derived from the
 * plaintext form value.
 *
 * @param array<string, mixed> $raw
 * @param array<string, mixed> $current
 * @return array{0: array<string, mixed>, 1: string[]} [clean config, human errors]
 */
function password_gate_apply_form(array $raw, array $current): array
{
    $clean = $current;
    $errors = [];

    if (array_key_exists('enabled', $raw)) {
        // '0' is falsy in PHP, so !empty() already excludes it — the
        // `(string) … !== '0'` clause this used to carry could never flip the
        // result for any value (measured across the form-value space:
        // '', '0', null, false, 0, '1', 1, arrays) (ARCH-13 batch 6).
        $clean['enabled'] = !empty($raw['enabled']);
    }

    if (array_key_exists('password', $raw)) {
        $password = (string) $raw['password'];
        if ($password !== '') {
            if (strlen($password) > \PasswordGate\Gate::MAX_PASSWORD_LENGTH) {
                $errors[] = 'password is too long (max '
                    . \PasswordGate\Gate::MAX_PASSWORD_LENGTH . ' characters)';
            } else {
                $clean['password_hash'] = \gestalt\Auth::hash($password);
            }
        }
        // empty = keep the current hash
    }

    if (array_key_exists('session_minutes', $raw)) {
        $minutes = (int) $raw['session_minutes'];
        if ($minutes < \PasswordGate\Gate::MIN_SESSION_MINUTES
            || $minutes > \PasswordGate\Gate::MAX_SESSION_MINUTES
        ) {
            $errors[] = 'session_minutes must be between '
                . \PasswordGate\Gate::MIN_SESSION_MINUTES . ' and '
                . \PasswordGate\Gate::MAX_SESSION_MINUTES;
        } else {
            $clean['session_minutes'] = $minutes;
        }
    }

    /* `public_paths` is deploy-time config: it names what may answer outside
     * the gate, and that is a line the review path has to see (weberruss.studio
     * decision 0038 point 3). This form does not own it - and $clean starts from
     * the merged config, so keeping the key would freeze the tracked list into
     * machine-local state. runtime/config.json merges AFTER config.json, so that
     * freeze silences every later change to the list on that install (measured
     * 2026-10-31: a save carried the two telemetry entries into runtime). */
    unset($clean[\PasswordGate\Gate::PUBLIC_PATHS_KEY]);

    return [$clean, $errors];
}
