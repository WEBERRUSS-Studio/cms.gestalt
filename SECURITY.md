# Security Policy

## Reporting a vulnerability

Please report security vulnerabilities privately — do not open a public issue.

- **Preferred:** GitHub private vulnerability reporting on this repository
  (the **Security** tab → *Report a vulnerability*).
- **Alternative:** e-mail `mail@weberruss.com`.

Include the version or commit, a reproduction, and the impact you reached. We aim
to respond within a few days and to credit reporters unless they prefer otherwise.

## Scope

**In scope:** the cms.gestalt core (`core/`), the admin panel (`panel/`), the REST
API (`api/`), the shipped server configs (`.htaccess`, `nginx.conf`), and the
update / signing mechanism.

**Out of scope:** third-party extensions and modules you install (report those to
their authors), the demo content, and scanner reports without a reproduction.

## What the product does

cms.gestalt is a flat-file CMS: content lives as Markdown + YAML frontmatter, there
is no database. The security model is session-based auth, a CSRF token on every
mutation, rate limiting on the API, path validation, output encoding and security
headers. There is no self-service password reset — an administrator changes a
password in the panel under **Users**, with `create-admin`, or in the site's
configuration file — and no two-factor authentication in v1: accounts live in the
site's configuration and there is no per-user secret storage yet, so 2FA waits for
that design. The binding rules live in `.agents/rules/security.md` and the layer
summary in `AGENTS.md` § Security Layers.

## Supported versions

`0.1.0` is the first public release and is not published yet. Until the first
release there is no supported version to patch; the `main` branch is the
development line, and the install ZIP is cut from what git tracks.