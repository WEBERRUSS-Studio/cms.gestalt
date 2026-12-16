# cms.gestalt

## Decoupled core. Agentic extension.

**cms.gestalt** is a calculated response to the unnecessary complexity of modern content management. While the industry has trended toward heavy frameworks and massive database dependencies, this system returns to a foundation of simplicity, latency, and systemic clarity.

The vision is straightforward: a stable skeleton that handles the essentials of web orchestration and knows nothing about the domains it serves. The core's promise is a boundary, not a size — `tests/core/CoreBoundaryTest.php` refuses a reference from `core/` into a module, and the domains live in modules and extensions. Because the core stays decoupled, **cms.gestalt** is designed to be shaped and scaled through agentic engineering—allowing the implementation to evolve through precise, AI-assisted extensions that adhere to strictly defined human standards.

## The Philosophy: Architecture of Ownership

**cms.gestalt** is built on the principle of "Vanilla-First." This is not a rejection of progress, but a choice for longevity and clarity.

- **Framework Independence:** Avoiding external frameworks eliminates the cycle of breaking updates and the accumulation of third-party technical debt.
- **First-Party Building Blocks:** **cms.gestalt** intentionally avoids traditional "extensions" (off-the-shelf marketplace packages). Instead, it utilizes custom-written, architecturally clean, first-party components that are deeply integrated and high-fidelity.
- **Headless by Nature:** Content is stored in plain Markdown and YAML. This makes **cms.gestalt** inherently decoupled, portable, and capable of serving any frontend without friction.
- **Total Transparency:** The architecture is legible. A developer can trace a request from the URL to the final HTML without navigating through layers of abstraction.

## The Architecture: The Three Pillars

To maintain a zero-debt codebase and ensure maximum maintainability, **cms.gestalt** is organized into three distinct pillars. This structure enforces the **Open-Closed Principle**: the system is open for expansion through new modules and extensions, but closed to modification within the foundation.

### 1. Core (`/core`) — The Foundation
The Core is the bedrock of the system. It solely handles fundamental mechanics—file parsing, routing, auto-discovery, registry, and the event bus. It is not modified to add a feature: features live in Modules and Extensions, and a core change a feature forces is its own core PR — a boundary enforced by a test (`tests/core/CoreBoundaryTest.php`), not by prose.

### 2. Modules (`/modules`) — Feature Domains & Co-location
Modules are the primary way to expand the system's capabilities. Each module represents a discrete domain (e.g., Blog, Newsletter, Auth). Following a strict **co-location principle**, each module encapsulates its own data models, routes, content structures, and local helper functions in a single directory. This prevents "scope leakage"—ensuring that a change in one domain cannot inadvertently break another—and creates a safe "sandbox" for both human development and agentic expansion.

### 3. Extensions (`/extensions`) — Behavioral Hooks & IoC
Extensions provide lightweight, targeted enhancements that hook into existing system and agent workflows via events and hooks (Inversion of Control). They handle cross-cutting concerns—such as on-save SEO checks or automated alt-tagging—without defining standalone domains.

**Architectural Synergy: Agent Safety**

The synergy of these pillars ensures **Agent Safety**. By designing the system so that AI agents only ever interact with the `/modules` and `/extensions` layers, the blast radius of errors is drastically minimized. Combined with co-location, this keeps the required context window small, making the system highly maintainable and predictable for both humans and AI.

## The Design Layer: Templates & Stylesheets

Templates and stylesheets are the final manifestation of content, where data meets the user. They are treated as a first-class architectural component, decoupled from the functional logic of the Modules.
- **Component-Based Composition:** Layouts are built from reusable, semantic fragments. This ensures that the UI is modular and consistent, allowing for rapid iteration without duplicating code.
- **Data-Driven Rendering:** Templates are purely reactive to the Markdown and YAML data. The logic of how a feature works remains in the Modules; the logic of how it looks resides here.
- **Token-Driven Stylesheets:** Styling flows from design tokens—measured from the design source, never estimated. A single change to a token propagates through every stylesheet, keeping the visual language coherent.
- **Vanilla-First Fidelity:** By avoiding heavy template engines and CSS frameworks, the rendering path stays plain PHP with no framework dispatch — measured in [`docs/performance.md`](docs/performance.md) — and maintains the integrity of the Vanilla-First promise.

**Agentic Design Execution:** The design layer follows the same human-intent, agentic-execution model as the code. Designers hold decision authority over the visual language; agents translate that intent into templates and stylesheets faithfully. Design-to-code fidelity is achieved through a **Single Source of Truth (SSOT)**: strict rules and deterministic naming conventions map design tokens and component contracts 1:1 into the codebase, eliminating visual guesswork. This keeps the Design <-> Code loop continuous: boards inform the codebase, and codebase refinements feed back into the design system.

## The Agentic Workflow: Human Intent, Agentic Execution

**cms.gestalt** is engineered to be developed and maintained through a structured partnership between human designers and AI agents. This workflow replaces haphazard prompting with a rigorous, knowledge-driven system:

- **The Knowledge Layer:** Humans define the standards. Architecture, coding rules, project memory, specific features, and major decisions are codified in `AGENTS.md`, `.agents/rules/`, `.agents/decisions/`, `.agents/features/`, and `.agents/memory/`. This creates a deterministic boundary for AI operations, ensuring that the agent's actions are governed by committed project knowledge rather than transient context.
- **Agentic Orchestration:** Agents act as skilled executors. They do not guess; they reference the knowledge layer to implement features or resolve issues, ensuring that every line of code adheres to the project's core philosophy.
- **The Integrity Loop Verification:** No agentic change is accepted without proof. Every modification must pass the "Integrity Loop"—a strict TDD cycle where failing tests are written before implementation and verified through a comprehensive test suite.
- **Agent Safety:** New features are built exclusively by adding files to `/modules` or `/extensions`. A core change a feature forces is its own core PR, never inside the feature commit — keeping every feature change within the sandbox the architecture provides.
- **Continuous Learning:** The outcome of every task is fed back into the knowledge layer. Decisions are recorded, and lessons learned are memorialized, allowing **cms.gestalt** to evolve its own knowledge over time.

## Key Capabilities

Capabilities of a modern CMS, without the operational weight. Integrated into the foundation:

### Structured Content & The Creative Loop
Content is structured and typed. **cms.gestalt** synchronizes design intent and code:
*   **Blueprint System:** Complex data types are defined via `_config.yml`, enabling structured content and automatic form generation while maintaining the simplicity of plain text.
*   **Modular Block-based Authoring:** The blueprint system enables a block-like composition of content, allowing authors to build complex layouts from a library of predefined structural elements without leaving the flat-file ecosystem.
*   **Design <-> Code:** The system supports a continuous loop where visual intent transforms into structured code, and codebase refinements update design tokens.
*   **Native i18n:** Multi-language support is integrated into the core, treating localized content as a first-class citizen with seamless locale switching.

### Performance & Portability
*   **Host Anywhere:** Because **cms.gestalt** relies on the filesystem and standard PHP, it can be deployed on any standard web server (Apache, Nginx, etc.), offering maximum cost efficiency and platform freedom.
*   **Measured Latency & Caching:** By removing the heavy database abstraction layer and utilizing a targeted runtime caching system, content is served with minimal overhead: on the reference machine an anonymous page render completes in ~3 ms (median of 5, fresh install). The numbers, the method and the reproduction command are published in [`docs/performance.md`](docs/performance.md) — the claim carries its measurement.
*   **Universal Data Standard:** Using Markdown and YAML ensures that your content is never "trapped." It is easily portable, readable by any text editor, and can be migrated or exported with zero friction.
*   **Purpose-Built for Lean Projects:** **cms.gestalt** is optimized for small to mid-sized projects where flat-file simplicity excels. For data-heavy use cases, the architecture allows for the seamless attachment of a dedicated database layer (e.g., SQLite or external stores) as an extension hook without altering the core. The ceiling is measured, not assumed: `tests/core/ScaleTripwireTest.php` pins render, search and entry-list bounds at 300 entries, and a failing bound is the trigger to reopen the database-hook promise. The published numbers and the method behind them live in [`docs/performance.md`](docs/performance.md).

### The "Integrity Loop" of Robustness
Stability is ensured through a rigorous, predictable verification cycle that acts as the system's immune system:
*   **Strict TDD Workflow:** Every feature begins with a failing test. This "Integrity Loop" ensures the core remains stable and regression-free, transforming volatile AI output into verifiable software.
*   **Hardened Security:** A "Zero Trust" approach to data. Integrated protection against directory traversal and XSS. Every mutation is validated, and every path is strictly checked against a whitelist.
*   **Atomic IO:** Content writes are handled atomically to prevent corruption during concurrent access or system failure, ensuring that **cms.gestalt** is production-ready.
*   **Regression-Free Evolution:** Continuous verification ensures that the transition from one version to the next is seamless. The combination of a boundary-enforced core and a comprehensive test suite guarantees that new features never compromise existing stability.

### Modular Extensibility
The architecture is built for growth. Through the three-pillar model—self-contained Modules and hook-based Extensions—new functionality is added without modifying the Core. This ensures the system can scale from a simple site to a complex platform without losing its inherent simplicity.

**One install per site is the multisite answer.** A site is a directory: code is shared, content and site configuration live per install, and the update channel and `doctor` keep N installs honest — a staging install is the sibling answer for verifying before production. Multisite inside a single install (per-site panels and users over install-level content constants) is a redesign, not a feature, and it is not on the roadmap.

## Roadmap

The roadmap remains deliberately short: a capability earns its place only if it serves the core philosophy. One named companion is now **shipped**: a **Model Context Protocol (MCP)** editorial interface — draft writes and read-only analysis for editors, token per user bound to the panel role, publishing left to humans in the panel, templates and structure out of scope. It was scoped and normed before any endpoint — the decision is recorded ([0056](.agents/decisions/0056-mcp-is-an-editorial-interface.md)) and the tool catalog ([docs/mcp-tool-catalog.md](docs/mcp-tool-catalog.md)) mirrors the live registry under a drift test — because it widens the API surface the security rules bound to session, CSRF and tokens.

## Technical Stack

Technologies are selected for longevity and legibility:

*   **Engine:** PHP 8.3+ (Strict Types, PSR-12)
*   **Frontend:** Pure PHP / CSS
*   **Admin Panel:** Vanilla JavaScript (ES6+)
*   **Storage:** Flat Files (Markdown + YAML)
*   **Verification:** PHPUnit 10+ / TDD / E2E Testing
