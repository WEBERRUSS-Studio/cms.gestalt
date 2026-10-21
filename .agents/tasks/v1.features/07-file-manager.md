# Long Task: 07 — File Manager

## Ziel

File-Klasse testen, Dateiname-Konflikt-Handling, Thumbnail-Fallback,
Upload-Validierung absichern.

## Ausgangslage

- **Feature-Doc:** `.agents/features/file-manager.md`
- **Key Files:** `core/files/file.php`, `api/files/*.php`
- **Getestet:** Keine Tests
- **Offen:** File-Klasse Tests, Thumbnail-Fallback, Dateiname-Konflikte, SVG-Sanitization

## Subtasks

- [ ] **1. File-Klasse Unit-Tests**
  - Metadaten (Name, Größe, Typ, MIME, Dimensionen)
  - Thumbnail-Generierung (Bild vorhanden / nicht vorhanden)
  - Pfad-Validierung
- [ ] **2. Upload-Tests**
  - Dateityp-Whitelist (erlaubte/verbotene Typen)
  - Dateigrößen-Limit
  - SVG-Sanitization (XSS-Payload in SVG)
  - Fehlerfälle (keine Datei, falscher Typ)
- [ ] **3. Dateiname-Konflikt lösen**
  - Auto-Rename mit Zähler (file.jpg → file-1.jpg → file-2.jpg)
  - API gibt neuen Dateinamen zurück
- [ ] **4. Thumbnail-Fallback**
  - Für Nicht-Bilder (PDF, DOC): generisches Icon
  - Ohne GD/Imagick: Fallback-Bild
- [ ] **5. File-API Integration-Tests**
  - Upload → Auflisten → Umbenennen → Löschen
  - Ordner erstellen → löschen
  - Auth/CSRF-Prüfung

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] File-Klasse: 15+ Tests
- [ ] Dateiname-Konflikt löst Auto-Rename aus
- [ ] Thumbnails funktionieren auch ohne GD
- [ ] Feature-Doc `file-manager.md` aktualisiert
