# Plan Evaluation & Iteration — Collection Interface UI/UX (v1 → v2)

---

## Critical Assessment of v1 Plan

### Strengths ✅
- Clear prioritization framework (P0-P4)
- Bug fixes correctly identified as P0
- Good separation between quick wins and architectural changes
- Phased approach prevents scope creep in initial rollout

### Weaknesses ❌

#### 1. Missing Verification Criteria
None of the improvement items have testable acceptance criteria. Without these, there's no way to verify completion or quality. **Fix**: Add "How to Verify" section per item.

#### 2. Underestimated Dependencies
- **2.1 (Decouple entry/global locale)** depends on API changes — currently `api.getEntry()` uses the global `currentLocale` from store. The API endpoint itself may need a separate locale parameter for entry editing context vs UI language. This is not just frontend work; it requires backend audit of `/api/entries/<collection>/<id>` to ensure it accepts explicit locale parameters independently of session state.
- **3.2 (Progress on all tabs)** requires either: a) N+1 API calls per tab switch, or b) batch endpoint that returns all translations for an entry at once. The current `loadEntry()` only fetches one locale + default. This is more expensive than estimated.

#### 3. Risk Assessment Missing
- **2.1 (Decouple locales)**: High risk of breaking existing functionality. Many parts of app.js assume `currentLocale` means "the locale I'm editing". Changing this could silently break save/delete/duplicate operations if they use the wrong locale context.
- **1.2 (Fix data inconsistency)**: Risk that fixing one view's data source breaks the other. Need to ensure both endpoints are audited simultaneously.

#### 4. Prioritization Questions
- **Is P0 really the right priority?** The coverage bar bug (1.1) affects only the translation overview page, which is a secondary navigation target. Users primarily interact with entry list and editor. A more impactful P0 might be fixing the locale tab switching reliability (Scenario 5 issue).
- **2.3/2.4 are labeled P1 but could be P0** — they're trivial CSS changes that immediately improve discoverability for all translators.

#### 5. Missing Considerations
- **i18n of field labels**: The evaluation noted that field labels remain in German when editing English translations. This is a fundamental UX issue for non-German speakers but has no improvement item addressing it.
- **Error states**: No consideration of what happens when API calls fail during translation creation, locale switching, or saving. Error recovery paths are not planned.
- **Performance**: The plan doesn't address the N+1 query problem that will arise from showing progress on all tabs or source references for default locale.

#### 6. Scope Creep Risk
Phase 5 (Advanced Features) is listed as "future consideration" but items like Translation Memory and Smart Copy Suggestions are significant features, not minor improvements. These should be scoped to separate PRDs, not included in this plan.

---

## Iterated Plan v2 Changes

### Restructuring Principles
1. **Quick wins first** — trivial changes that immediately improve UX without risk
2. **Bug fixes next** — data integrity and consistency issues
3. **Architectural changes last** — decoupling entry/global locale is a major refactor, should have its own PRD
4. **Each item has verification criteria** — testable acceptance conditions

### New Priority Structure

| Tier | Focus | Items | Rationale |
|------|-------|-------|-----------|
| **Tier 0: Quick Wins** | Low-risk CSS/JS tweaks, immediate impact | 2.3, 2.4, 3.3, 4.1, 4.2 | Can be done in a single PR, no API changes needed |
| **Tier 1: Bug Fixes** | Data integrity issues | 1.1, 1.2 | Must fix before any feature work builds on broken data |
| **Tier 2: Core UX Improvements** | Workflow friction reduction | 3.1, 3.4, 2.2 | Requires moderate changes to rendering logic |
| **Tier 3: Architectural Changes** | Structural refactoring | 2.1 (decouple locales) | Should be a separate PRD with its own planning cycle |
| **Tier 4: Progressive Enhancement** | Nice-to-have polish | 3.2, 4.3, 4.4 | Can wait until core issues are resolved |

### New Items Added in v2
- **N1**: Field label i18n — labels should match target locale language
- **N2**: Error recovery for failed translation operations
- **N3**: Performance budget for N+1 queries (caching strategy)

---

## Full Iterated Plan v2

See `docs/ui-ux-improvement-plan-v2.md` for the complete iterated plan.
