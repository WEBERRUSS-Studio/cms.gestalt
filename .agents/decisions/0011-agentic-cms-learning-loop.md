# 0011 — cms.gestalt als agentic CMS: `.agents/` ist der Lernschleife-Punkt

- **Status:** Accepted
- **Date:** 2026-09-29
- **Deciders:** user (Mandat) + agent

## Context

Mandat des Nutzers: cms.gestalt soll ein **agentic CMS** werden — es lernt aus
der Arbeit an sich selbst, hält Erkenntnisse fest und ist dadurch von anderen
(via LLMs) weiterentwickelbar. Heute lebt Wissen an drei Orten mit sehr
unterschiedlicher Haltbarkeit: Chat-Session (vergeht), `.agents/` (persistiert,
partially unstrukturiert), Code (nicht selbstverständlich lesbar). Ohne
Regeln, *wann* in *welche* Schicht gelernt wird, verpufft jede Session im
Chat — und jeder andere LLM, der ins Repo kommt, startet bei null.

## Decision

1. **Der Lernschleife ist Teil des Produkts, nicht ein Nebenprodukt.**
   Arbeit → Erkenntnis → `.agents/`, in vier Schichten, je nach Haltbarkeit:
   | Erkenntnis | Schicht |
   | --- | --- |
   | Tatsache/Beobachtung (Messung, Vorfall, Umgebung) | `.agents/memory/` |
   | Arbeitsnotiz, Plan, Offener Faden | `.agents/notes/` |
   | Bindende Entscheidung / andauernde Regel | `.agents/decisions/` + `.agents/rules/` |
   | Wiederkehrender Workflow (mehr als 2× gefahren) | **Skill** in `.agents/skills/` |
2. **Alles wird für LLMs geschrieben.** Die `.agents/`-Schichten sind die
   Eingabe für jede LLM-Implementierung (Pi, Claude Code, KiloCode, …):
   deutsch, umlautfähig, ohne Chat-Vorauswissen, mit Links statt Kopien.
   Ein LLM, das nur `AGENTS.md` + `.agents/` + `.agents/skills/` liest, muss
   den nächsten sinnvollen Schritt ableiten können — das ist der
   Akzeptanztest für jede Wissens-Einlage.
3. **Skills sind die Verteilungseinheit von Workflows.** Ein Workflow, der
   sich wiederholt, wird als Skill fixiert (Vorgabe:
   `penpot-to-gestalt`): SKILL.md mit Routing-Description, Rollen pro Phase,
   Architektur-Mapping, DoD. So übernimmt ein fremder LLM den Workflow
   *ohne* die Repo-Historie nachvollziehen zu müssen.
4. **Keine Erkenntnis endet im Chat.** Jede nicht-triviale Erkenntnis
   (gemessene Werte, Root Causes, Abwägungen, Mandate) wird im selben
   Task in die passende Schicht geschrieben — Commit gehört dazu,
   wie Screenshot oder Test. "In der Session besprochen" ist kein Zustand.
5. **Tests sind Tripwires für Wissen.** Regeln, die nicht verletzt werden
   dürfen, bekommen einen Test, der die Verletzung hörbar macht
   (Vorgabe: Decision 0008, Penpot-Sync-Tripwire). Wissen ohne Tripwire
   ist Erinnerung, kein Wissen.

## Consequences

- Das Repo wird das Gedächtnis: Wer (menschlich oder LLM) neu reinkommt,
  liest `AGENTS.md` → `.agents/rules/` → relevante `.agents/decisions/` →
  passenden Skill — und arbeitet auf Stand, ohne je mit einem
  Vorgänger geredet zu haben.
- Weiterentwicklung "von anderen via LLMs" ist kein Sonderfall mehr,
  sondern der Normalfall: Jede Session hinterlässt mehr Struktur als sie
  verbraucht.
- Pflegeaufwand entsteht: `.agents/` wächst, Notizen altern, Skills veralten
  mit dem Code. Die `memory/`- und `notes/`-Schichten werden bei
  Relevanzwechsel umgeschichtet (Notiz → Decision, Decision → superseded).
- Die Plugin-Entwicklung ist das erste Anwendungsfeld: Decision 0010
  (Zero Template Code) wird mit dem Skill `gestalt-plugin` operationalisiert.

## Alternatives (briefly)

- **Wissen nur im Code** — verworfen: Design-Motive, Mandate und
  Abwägungen sind im Code nicht darstellbar; jeder LLM müsst sie neu
  erfragen.
- **Zentraler Chat-Export / Log** — verworfen: unstrukturierte Dumps sind
  nicht navigierbar und skalieren nicht; die Schichtung (Fakt/Notiz/
  Regel/Workflow) macht Wissen adressierbar.
- **Produktfeature "Lern-Modul" im CMS selbst** — zurückgestellt: Das
  Mandat zielt auf die Entwicklung von cms.gestalt (Repo als lernendes
  System). Ob das Muster später auch als Runtime-Feature des CMS Sinn
  ergibt, ist eine eigene Concept-Evaluation.
