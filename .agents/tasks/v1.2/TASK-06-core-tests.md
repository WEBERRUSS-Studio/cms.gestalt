# TASK-06: Core-Tests schreiben (Auth, Sanitizer, Csrf, Validator, Entry)

> **Priorität:** 🔴 Kritisch | **Status:** ✅ Completed | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-01 (PHPUnit-Infrastruktur) | **Vorgänger:** TASK-01
> **Geschätzt:** 5 Tage | **Impact:** Blockiert Release — keine Testabdeckung = kein Release-Gate

---

## Hintergrund

Die cms.gestalt-Codebase hat **keine Tests** für die kritischsten Module:

- **Auth** (~500 Zeilen) — Authentication, Session, Password-Management
- **Sanitizer** (~380 Zeilen) — XSS-Schutz, SVG-Sanitization
- **Csrf** (~120 Zeilen) — CSRF-Token-Generierung und -Validierung
- **Validator** (~270 Zeilen) — Input-Validierung
- **Entry** (~790 Zeilen) — Content-CRUD, File-Operationen, Cache

**Gesamtziel:** ~115 Tests

**Warnung:** Diese Aufgabe ist **extrem umfangreich**. Sie sollte in **5 Sub-Tasks** aufgeteilt werden, die parallel von verschiedenen Entwicklern bearbeitet werden können.

---

## Sub-Task 6.1: Auth-Tests (~30 Tests)

### Test-Klassennamen: `tests/core/AuthTest.php`

| # | Test | Methode | Beschreibung |
| --- | ------ | --------- | -------------- |
| 1 | `testAttemptReturnsTrueForValidCredentials` | `Auth::attempt()` | Korrekte Credentials → true |
| 2 | `testAttemptReturnsFalseForInvalidPassword` | `Auth::attempt()` | Falsches Passwort → false |
| 3 | `testAttemptReturnsFalseForNonExistentUser` | `Auth::attempt()` | Nicht-existenter User → false |
| 4 | `testAttemptStartsSession` | `Auth::attempt()` | Session wird nach Login gestartet |
| 5 | `testAttemptSetsSessionData` | `Auth::attempt()` | Session enthält username, role, logged_in |
| 6 | `testAttemptRegeneratesSessionId` | `Auth::attempt()` | Session-ID wird nach Login regeneriert |
| 7 | `testRegisterCreatesUserFile` | `Auth::register()` | Neue User-Datei wird erstellt |
| 8 | `testRegisterHashesPassword` | `Auth::register()` | Password wird gehasht, nicht im Klartext gespeichert |
| 9 | `testRegisterReturnsFalseForExistingUser` | `Auth::register()` | Duplizierter Username → false |
| 10 | `testChangePasswordUpdatesHash` | `Auth::changePassword()` | Password-Hash wird aktualisiert |
| 11 | `testChangePasswordReturnsFalseForNonExistentUser` | `Auth::changePassword()` | Nicht-existenter User → false |
| 12 | `testChangePasswordRegeneratesSession` | `Auth::changePassword()` | Session-ID wird nach Password-Change regeneriert |
| 13 | `testCheckReturnsTrueWhenLoggedIn` | `Auth::check()` | Eingeloggter User → true |
| 14 | `testCheckReturnsFalseWhenNotLoggedIn` | `Auth::check()` | Nicht eingeloggt → false |
| 15 | `testUserReturnsUserDataWhenLoggedIn` | `Auth::user()` | Session-Daten werden zurückgegeben |
| 16 | `testUserReturnsNullWhenNotLoggedIn` | `Auth::user()` | Keine Session → null |
| 17 | `testNeedsPasswordChangeReturnsFalseForModernHash` | `Auth::needsPasswordChange()` | ARGON2ID-Hash → false |
| 18 | `testNeedsPasswordChangeReturnsTrueForOldHash` | `Auth::needsPasswordChange()` | BCRYPT-Cost-10 → true |
| 19 | `testLogoutDestroysSession` | `Auth::logout()` | Session wird gelöscht |
| 20 | `testLogoutRedirectsToLogin` | `Auth::logout()` | Redirect-Header wird gesetzt |
| 21 | `testRequireAuthRedirectsWhenNotLoggedIn` | `Auth::requireAuth()` | Redirect zu Login wenn nicht eingeloggt |
| 22 | `testRequireAuthReturnsWhenLoggedIn` | `Auth::requireAuth()` | Kein Redirect wenn eingeloggt |
| 23 | `testRequireRoleAllowsAdmin` | `Auth::requireRole()` | Admin-Rolle → erlaubt |
| 24 | `testRequireRoleBlocksUser` | `Auth::requireRole()` | User-Rolle → blockiert |
| 25 | `testHashGeneratesArgon2Id` | `Auth::hash()` | Hash beginnt mit `$argon2id$v=19$` |
| 26 | `testPasswordVerifyWorks` | `Auth::hash()` + `password_verify()` | Gehashtes Passwort wird verifiziert |
| 27 | `testStartSessionSetsSecureCookies` | `Auth::startSession()` | secure, httponly, samesite Flags |
| 28 | `testLoadUsersLoadsYamlCorrectly` | `Auth::loadUsers()` | YAML-Datei wird korrekt geparsed |
| 29 | `testSaveUsersPersistsToDisk` | `Auth::saveUsers()` | User-Daten werden geschrieben |
| 30 | `testGetUsersFileReturnsCorrectPath` | `Auth::getUsersFile()` | Pfad ist korrekt |

---

## Sub-Task 6.2: Sanitizer-Tests (~25 Tests)

### Test-Klassennamen: `tests/core/SanitizerTest.php`

| # | Test | Methode | Beschreibung |
| --- | ------ | --------- | -------------- |
| 1 | `testHtmlEscapesSpecialChars` | `Sanitizer::html()` | `<script>` → `&lt;script&gt;` |
| 2 | `testHtmlPreservesAllowedTags` | `Sanitizer::html()` | `<b>`, `<i>` bleiben erhalten |
| 3 | `testHtmlEscapesAttributes` | `Sanitizer::html()` | `onerror` in img-Tag wird escaped |
| 4 | `testSanitizeSvgRemovesScriptTags` | `Sanitizer::sanitizeSvg()` | `<script>` wird entfernt |
| 5 | `testSanitizeSvgRemovesEventHandlers` | `Sanitizer::sanitizeSvg()` | `onload`, `onclick` werden entfernt |
| 6 | `testSanitizeSvgPreservesAllowedTags` | `Sanitizer::sanitizeSvg()` | `<svg>`, `<path>`, `<circle>` bleiben |
| 7 | `testSanitizeSvgRemovesJavaScriptUrls` | `Sanitizer::sanitizeSvg()` | `href="javascript:"` wird entfernt |
| 8 | `testSanitizeSvgPreservesSafeUrls` | `Sanitizer::sanitizeSvg()` | `href="data:image/svg+xml"` bleibt |
| 9 | `testSanitizeSvgRemovesExternalReferences` | `Sanitizer::sanitizeSvg()` | `<xmp>`, `<style>` mit External-Refs |
| 10 | `testSanitizeSvgHandlesMalformedSvg` | `Sanitizer::sanitizeSvg()` | Kein Crash bei ungültigem SVG |
| 11 | `testSanitizeSvgHandlesEmptyInput` | `Sanitizer::sanitizeSvg()` | Leere String → leeres SVG |
| 12 | `testMarkdownReturnsHtml` | `Str::markdown()` | Markdown → HTML |
| 13 | `testMarkdownEscapesXss` | `Str::markdown()` | `javascript:`-URLs werden blockiert |
| 14 | `testMarkdownPreservesHeadings` | `Str::markdown()` | `# Heading` → `<h1>` |
| 15 | `testMarkdownPreservesLists` | `Str::markdown()` | `- item` → `<li>` |
| 16 | `testMarkdownPreservesLinks` | `Str::markdown()` | `[text](url)` → `<a>` |
| 17 | `testMarkdownPreservesImages` | `Str::markdown()` | `![alt](src)` → `<img>` |
| 18 | `testMarkdownPreservesCodeBlocks` | `Str::markdown()` | \`\`\`code\`\`\` → `<pre><code>` |
| 19 | `testMarkdownHandlesEmptyInput` | `Str::markdown()` | Leere String → leerer String |
| 20 | `testMarkdownHandlesNullInput` | `Str::markdown()` | Null → leerer String |
| 21 | `testMarkdownPreservesBlockquotes` | `Str::markdown()` | `> quote` → `<blockquote>` |
| 22 | `testMarkdownPreservesHorizontalRules` | `Str::markdown()` | `---` → `<hr>` |
| 23 | `testMarkdownPreservesBold` | `Str::markdown()` | `**text**` → `<strong>` |
| 24 | `testMarkdownPreservesItalic` | `Str::markdown()` | `*text*` → `<em>` |
| 25 | `testMarkdownPreservesInlineCode` | `Str::markdown()` | `` `code` `` → `<code>` |

---

## Sub-Task 6.3: Csrf-Tests (~15 Tests)

### Test-Klassennamen: `tests/core/CsrfTest.php`

| # | Test | Methode | Beschreibung |
| --- | ------ | --------- | -------------- |
| 1 | `testTokenGeneratesNonEmptyString` | `Csrf::token()` | Token ist nicht leer |
| 2 | `testTokenGeneratesUniqueValues` | `Csrf::token()` | Jeder Aufruf erzeugt anderes Token |
| 3 | `testTokenStoresInSession` | `Csrf::token()` | Token wird in Session gespeichert |
| 4 | `testValidateReturnsTrueForValidToken` | `Csrf::validate()` | Korrektes Token → true |
| 5 | `testValidateReturnsFalseForInvalidToken` | `Csrf::validate()` | Falsches Token → false |
| 6 | `testValidateReturnsFalseForMissingToken` | `Csrf::validate()` | Kein Token → false |
| 7 | `testValidateUsesHashEquals` | `Csrf::validate()` | Timing-Safe-Vergleich |
| 8 | `testTokenRotatesAfterValidation` | `Csrf::token()` + `validate()` | Token wird nach Validierung rotiert |
| 9 | `testTokenSurvivesMultipleValidations` | `Csrf::token()` + `validate()` | Nur erste Validierung rotiert |
| 10 | `testTokenIsUrlSafe` | `Csrf::token()` | Token enthält keine gefährlichen Zeichen |
| 11 | `testTokenIsMinimumLength` | `Csrf::token()` | Mindestens 32 Zeichen |
| 12 | `testTokenIsBase64Encoded` | `Csrf::token()` | Base64-encodiert |
| 13 | `testTokenWorksAfterSessionRestart` | `Csrf::token()` | Token persistiert in Session |
| 14 | `testTokenIsNotPredictable` | `Csrf::token()` | Keine Muster im Token |
| 15 | `testTokenDoesNotStartSessionIfNotNeeded` | `Csrf::token()` | Session wird erst bei Bedarf gestartet |

---

## Sub-Task 6.4: Validator-Tests (~30 Tests)

### Test-Klassennamen: `tests/core/ValidatorTest.php`

| # | Test | Methode | Beschreibung |
| --- | ------ | --------- | -------------- |
| 1 | `testRequiredPassesForNonEmptyString` | `Validator::make()` | `required` + nicht-leerer String → valid |
| 2 | `testRequiredFailsForEmptyString` | `Validator::make()` | `required` + leerer String → invalid |
| 3 | `testRequiredFailsForNull` | `Validator::make()` | `required` + null → invalid |
| 4 | `testEmailPassesForValidEmail` | `Validator::make()` | `user@example.com` → valid |
| 5 | `testEmailFailsForInvalidEmail` | `Validator::make()` | `not-an-email` → invalid |
| 6 | `testEmailFailsForMissingAtSign` | `Validator::make()` | `userexample.com` → invalid |
| 7 | `testEmailFailsForMissingDomain` | `Validator::make()` | `user@` → invalid |
| 8 | `testUrlPassesForValidUrl` | `Validator::make()` | `https://example.com` → valid |
| 9 | `testUrlFailsForInvalidUrl` | `Validator::make()` | `not-a-url` → invalid |
| 10 | `testMinPassesForMinimumLength` | `Validator::make()` | `min:5` + "hello" → valid |
| 11 | `testMinFailsForBelowMinimum` | `Validator::make()` | `min:5` + "hell" → invalid |
| 12 | `testMaxPassesForBelowMaximum` | `Validator::make()` | `max:10` + "hello" → valid |
| 13 | `testMaxFailsForAboveMaximum` | `Validator::make()` | `max:10` + "hello world" → invalid |
| 14 | `testInPassesForIncludedValue` | `Validator::make()` | `in:foo,bar` + "foo" → valid |
| 15 | `testInFailsForExcludedValue` | `Validator::make()` | `in:foo,bar` + "baz" → invalid |
| 16 | `testAlphaPassesForAlphaString` | `Validator::make()` | `alpha` + "abc" → valid |
| 17 | `testAlphaFailsForAlphaNumeric` | `Validator::make()` | `alpha` + "abc123" → invalid |
| 18 | `testAlphaNumericPasses` | `Validator::make()` | `alpha_num` + "abc123" → valid |
| 19 | `testAlphaNumericFailsForSpecialChars` | `Validator::make()` | `alpha_num` + "abc@123" → invalid |
| 20 | `testNumericPasses` | `Validator::make()` | `numeric` + "123" → valid |
| 21 | `testNumericFailsForString` | `Validator::make()` | `numeric` + "abc" → invalid |
| 22 | `testIntegerPasses` | `Validator::make()` | `integer` + "123" → valid |
| 23 | `testIntegerFailsForFloat` | `Validator::make()` | `integer` + "123.45" → invalid |
| 24 | `testBetweenPasses` | `Validator::make()` | `between:3,6` + "hello" → valid |
| 25 | `testBetweenFailsForTooShort` | `Validator::make()` | `between:3,6` + "he" → invalid |
| 26 | `testBetweenFailsForTooLong` | `Validator::make()` | `between:3,6` + "hello world" → invalid |
| 27 | `testMultipleRulesAllMustPass` | `Validator::make()` | `required | min:5 | alpha` + "abc" → invalid (too short) |
| 28 | `testMultipleRulesWithCustomMessages` | `Validator::make()` | Custom error messages werden zurückgegeben |
| 29 | `testValidReturnsBoolean` | `Validator::make()` → `valid()` | `valid()` gibt true/false zurück |
| 30 | `testErrorsReturnsArray` | `Validator::make()` → `errors()` | `errors()` gibt Array mit Fehlermeldungen zurück |

---

## Sub-Task 6.5: Entry-CRUD-Tests (~20 Tests)

### Test-Klassennamen: `tests/core/EntryTest.php`

| # | Test | Methode | Beschreibung |
| --- | ------ | --------- | -------------- |
| 1 | `testSaveCreatesFile` | `Entry::save()` | Neue Entry-Datei wird erstellt |
| 2 | `testSaveWritesCorrectYaml` | `Entry::save()` | YAML-Inhalt ist korrekt |
| 3 | `testSaveUpdatesExistingFile` | `Entry::save()` | Bestehende Datei wird überschrieben |
| 4 | `testSaveReturnsTrueOnSuccess` | `Entry::save()` | true bei Erfolg |
| 5 | `testSaveReturnsFalseOnFailure` | `Entry::save()` | false bei Fehler (z.B. keine Schreibrechte) |
| 6 | `testDeleteRemovesFile` | `Entry::delete()` | Entry-Datei wird gelöscht |
| 7 | `testDeleteReturnsTrueOnSuccess` | `Entry::delete()` | true bei Erfolg |
| 8 | `testDeleteReturnsFalseIfFileNotExists` | `Entry::delete()` | false wenn Datei nicht existiert |
| 9 | `testGetFilePathReturnsCorrectPath` | `Entry::getFilePath()` | Pfad ist korrekt konstruiert |
| 10 | `testGetContentReturnsYamlContent` | `Entry::getContent()` | YAML-Inhalt wird gelesen |
| 11 | `testGetFieldsReturnsFieldsArray` | `Entry::getFields()` | Felder werden zurückgegeben |
| 12 | `testGetCollectionReturnsCollection` | `Entry::getCollection()` | Collection-Name wird zurückgegeben |
| 13 | `testGetSlugReturnsSlug` | `Entry::getSlug()` | Slug wird zurückgegeben |
| 14 | `testGetDateReturnsDate` | `Entry::getDate()` | Datum wird zurückgegeben |
| 15 | `testSetFieldUpdatesField` | `Entry::setField()` | Feld wird aktualisiert |
| 16 | `testSetFieldPersistsOnSave` | `Entry::setField()` + `save()` | Feld bleibt nach Save erhalten |
| 17 | `testGetFilePathGeneratesSlugFromTitle` | `Entry::getFilePath()` | Slug wird aus Titel generiert |
| 18 | `testGetFilePathUsesConfigSlug` | `Entry::getFilePath()` | Config-Slug wird verwendet wenn gesetzt |
| 19 | `testCacheInvalidationOnSave` | `Entry::save()` | Cache wird nach Save invalidiert |
| 20 | `testLoadEntryFromNonExistentFile` | `Entry::load()` | Exception oder null bei nicht-existenter Datei |

---

## Test-Struktur

### Dateistruktur

```
tests/
├── bootstrap.php
├── TestCase.php
├── Support/
│   └── TestEnvironment.php
├── core/
│   ├── AuthTest.php          # 30 Tests
│   ├── SanitizerTest.php     # 25 Tests
│   ├── CsrfTest.php          # 15 Tests
│   ├── ValidatorTest.php     # 30 Tests
│   └── EntryTest.php         # 20 Tests
└── README.md                 # Anleitung
```

### Test-Setup für Flat-File-Tests

```php
// tests/core/AuthTest.php
class AuthTest extends TestCase
{
    public function testAttemptReturnsTrueForValidCredentials(): void
    {
        // 1. Test-Content-Dir erstellen
        $contentDir = $this->createTestContentDir();
        
        // 2. User-Datei erstellen
        $usersFile = $contentDir . '/users/testuser.yml';
        file_put_contents($usersFile, "password_hash: " . password_hash('password', PASSWORD_ARGON2ID) . "\n");
        
        // 3. Auth mit Test-Dir konfigurieren
        // (Hier muss der Test die Content-Dir auf Auth einspielen)
        
        // 4. Login versuchen
        $result = Auth::attempt('testuser', 'password');
        
        // 5. Assertion
        $this->assertTrue($result);
    }
}
```

---

## Acceptance Criteria

- [ ] Alle 5 Test-Klassen existieren in `tests/core/`
- [ ] **Gesamt: ~120 Tests** (30 + 25 + 15 + 30 + 20)
- [ ] **Alle Tests bestehen** (keine roten Tests)
- [ ] Tests verwenden `TestEnvironment` für temporäre Files
- [ ] Tests sind **deterministisch** (keine Abhängigkeit von externem State)
- [ ] Tests laufen in **< 5 Sekunden** gesamt
- [ ] Tests sind **isoliert** (keine Seiteneffekte zwischen Tests)
- [ ] `phpunit --testsuite Core` führt alle Tests durch
- [ ] Coverage-Report zeigt Abdeckung für Auth, Sanitizer, Csrf, Validator, Entry

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| Auth-Tests benötigen Session-Setup | Hoch | `TestEnvironment` muss Session mocken oder CLI-Modus aktivieren |
| Entry-Tests benötigen Content-Dir-Struktur | Mittel | `TestEnvironment::createContentDir()` erstellt alle Unterverzeichnisse |
| Validator-Tests benötigen keine externen Dependencies | Niedrig | Einfache Unit-Tests, schnell zu schreiben |
| Csrf-Tests benötigen Session | Mittel | Session in Tests aktivieren (`session_start()` vor jedem Test) |
| Sanitizer-Tests mit HTMLPurifier langsam | Mittel | HTMLPurifier-Caching aktivieren; Tests auf essentielle Fälle beschränken |

---

## Definition of Done

- [ ] 5 Test-Klassen mit ~120 Tests erstellt
- [ ] Alle Tests bestehen
- [ ] Tests laufen in < 5 Sekunden
- [ ] Coverage-Report wird generiert
- [ ] Tests sind dokumentiert
- [ ] CI-Pipeline führt Core-Tests aus

---

## Nächste Schritte nach Done

- TASK-07: Frontend JS-Tests (unabhängig)
- TASK-08: Integration-Tests (abhängig von Core-Tests)
- TASK-09: Updater-Tests (abhängig von TASK-01)
