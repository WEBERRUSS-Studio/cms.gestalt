=== title
über gestalt

=== template
default

=== content
## Was ist gestalt?

gestalt ist ein dateibasiertes Content Management System — entwickelt für Designerinnen, Designer, Agenturen und kreative Studios, die ihre Inhalte klar strukturieren und einfach pflegen wollen.

Statt einer Datenbank arbeitet gestalt mit Markdown-Dateien und YAML-Feldern im Dateisystem. Das macht es leicht einzurichten, einfach zu versionieren und transparent in seiner Funktionsweise.

## Warum kein Datenbankserver?

Datenbanken sind mächtig — aber oft unnötig. Für redaktionelle Websites, Portfolios, Agenturen und Studios reicht ein gut strukturiertes Dateisystem vollständig aus. Kein Datenbankserver bedeutet:

- **Weniger Setup-Aufwand** — kein MySQL, kein Postgres einrichten
- **Einfaches Backup** — Inhalte sind schlicht Dateien
- **Git-freundlich** — der gesamte Content lässt sich versionieren
- **Portabel** — Migration ist ein Datei-Copy

## Das Panel

Das Admin-Panel ist das Herzstück von gestalt. Es bietet eine saubere, durchdachte Oberfläche für:

- Seiten anlegen, bearbeiten, löschen
- Collections mit beliebigen Feldern definieren
- Bilder und Dateien hochladen und verwalten
- Benutzerrollen und Zugriffsrechte konfigurieren
- Mehrsprachige Inhalte pflegen
- Revisionen einsehen und wiederherstellen

## Architektur

gestalt besteht aus drei Schichten:

- **Core** — PHP-Klassen für Routing, Inhalte, Authentifizierung, API
- **API** — RESTful JSON-Endpunkte für alle CMS-Operationen
- **Panel** — Vue.js-Frontend für die redaktionelle Arbeit
- **Site** — PHP-Templates und Snippets für das Frontend

Das Frontend ist vollständig frei gestaltbar. Diese Demo-Website nutzt eigene Templates und ein eigenes Stylesheet — gebaut mit dem, was gestalt bereitstellt.

## Für Entwicklerinnen und Entwickler

gestalt ist Open Source. Wer das CMS für eigene Projekte nutzen, erweitern oder verbessern möchte, ist willkommen.

Fragen, Fehler und Vorschläge gerne an:
[hello@gestalt.design](mailto:hello@gestalt.design)
