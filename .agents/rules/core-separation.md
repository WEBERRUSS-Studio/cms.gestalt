# Core vs. Plugins

- **Core** (`core/`, `panel/`, `api/`, `site/`): alles, was mit dem CMS ausgeliefert wird. Stabile API-Fläche, Backward Compatibility innerhalb einer Major-Version.
- **Plugins** (`plugins/`): Erweiterungen, per ZIP-Upload installiert (Decision 0006: kein Marketplace). Können sich in Core hängen (Hooks, Ressourcen), **nie umgekehrt** — Core referenziert nie ein bestimmtes Plugin.
- **Neue generische Funktionalität → Core**, wenn mehr als ein Use-Case plausibel ist. Plugin-spezifisch → Plugin.
- **Systemcode** des Plugin-Systems selbst liegt in `core/plugins/` (`PluginManager`, `Plugin`, `ManifestValidator`, …) — das ist Core, kein Plugin.
- Plugins laufen als beliebiges PHP mit vollem Server-Zugriff → Sicherheit: `security.md` + `../docs/plugin-security.md`.
- Abgrenzungsfall (gehört das Feature in Core?) → Decision Record in `../decisions/`.

**Ehemals:** `.pi/rules/50-core-separation.md`
