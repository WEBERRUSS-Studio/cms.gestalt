# cms.gestalt

## Lean core. Agentic extension.

**cms.gestalt** is a calculated response to the unnecessary complexity of modern content management. While the industry has trended toward heavy frameworks and massive database dependencies, this system returns to a foundation of simplicity, latency, and systemic clarity.

The vision is straightforward: a stable, lightweight skeleton that handles the essentials of web orchestration. By keeping the core lean, **cms.gestalt** is designed to be shaped and scaled through agentic engineering—allowing the implementation to evolve through precise, AI-assisted extensions that adhere to strictly defined human standards.

## The Philosophy: Architecture of Ownership

**cms.gestalt** is built on the principle of "Vanilla-First." This is not a rejection of progress, but a choice for longevity and clarity.

- **Framework Independence:** Avoiding external frameworks eliminates the cycle of breaking updates and the accumulation of third-party technical debt.
- **Headless by Nature:** Content is stored in plain Markdown and YAML. This makes **cms.gestalt** inherently decoupled, portable, and capable of serving any frontend without friction.
- **Total Transparency:** The architecture is legible. A developer can trace a request from the URL to the final HTML without navigating through layers of abstraction.

## The Architecture: Deliberate Separation

To maintain a zero-debt codebase, **cms.gestalt** is organized into three independent layers:

### 1. The Pure-PHP Frontend
A lean rendering engine designed for minimal delivery latency. It transforms Markdown and YAML into HTML with minimal overhead, treating the filesystem as the single source of truth.

### 2. The Stateless REST API
A focused, secure bridge for editorial orchestration. It provides necessary CRUD operations while enforcing professional security standards: Argon2id hashing, CSRF protection, and strict rate-limiting.

### 3. The Vanilla JS Admin Panel
A modern Single-Page Application (SPA) built with pure JavaScript. It provides a focused, high-performance interface for content owners, removing technical overhead and ensuring clarity.

## The Agentic Workflow: Human Intent, Agentic Execution

**cms.gestalt** is engineered to be developed and maintained through a structured partnership between human designers and AI agents. This workflow replaces haphazard prompting with a rigorous, knowledge-driven system:

- **The Knowledge Layer:** Humans define the standards. Architecture, coding rules, project memory, specific features, and major decisions are codified in `AGENTS.md`, `.agents/rules/`, `.agents/decisions/`, `.agents/features/`, and `.agents/memory/`. This creates a deterministic boundary for AI operations, ensuring that the agent's actions are governed by committed project intelligence rather than transient context.
- **Agentic Orchestration:** Agents act as skilled executors. They do not guess; they reference the knowledge layer to implement features or resolve issues, ensuring that every line of code adheres to the project's core philosophy.
- **The Integrity Loop Verification:** No agentic change is accepted without proof. Every modification must pass the "Integrity Loop"—a strict TDD cycle where failing tests are written before implementation and verified through a comprehensive test suite.
- **Continuous Learning:** The outcome of every task is fed back into the knowledge layer. Decisions are recorded, and lessons learned are memorialized, allowing **cms.gestalt** to evolve its own intelligence over time.

## Key Capabilities

Capabilities of a modern CMS, without the operational weight. Integrated into the foundation:

### Structured Content & The Creative Loop
Content is structured and typed. **cms.gestalt** synchronizes design intent and code:
*   **Blueprint System:** Complex data types are defined via `_config.yml`, enabling structured content and automatic form generation while maintaining the simplicity of plain text.
*   **Design $\leftrightarrow$ Code:** The system supports a continuous loop where visual intent transforms into structured code, and codebase refinements update design tokens.
*   **Native i18n:** Multi-language support is integrated into the core, treating localized content as a first-class citizen.

### Performance & Portability
*   **Host Anywhere:** Because **cms.gestalt** relies on the filesystem and standard PHP, it can be deployed on any standard web server (Apache, Nginx, etc.), offering maximum cost efficiency and platform freedom.
*   **Near-Zero Latency:** By removing the heavy database abstraction layer, content is served with minimal overhead, ensuring lightning-fast page loads.
*   **Universal Data Standard:** Using Markdown and YAML ensures that your content is never "trapped." It is easily portable, readable by any text editor, and can be migrated or exported with zero friction.

### The "Integrity Loop" of Robustness
Stability is ensured through a rigorous, predictable verification cycle:
*   **Strict TDD Workflow:** Every feature begins with a failing test. This "Integrity Loop" ensures the core remains stable and regression-free.
*   **Hardened Security:** Integrated protection against directory traversal and XSS. Every mutation is validated, and every path is strictly checked.
*   **Atomic IO:** Content writes are handled atomically to prevent corruption, ensuring **cms.gestalt** is production-ready.

### Modular Extensibility
The architecture is built for growth. Through a decoupled plugin system and a hook-based lifecycle, new functionality is added without modifying the core. This ensures the system can scale from a simple site to a complex platform without losing its inherent simplicity.

## Roadmap

The roadmap remains deliberately short. A capability earns its place only if it serves the core philosophy:

*   **Model Context Protocol (MCP):** Planned as a companion to the REST API, MCP will be implemented to enable direct, high-fidelity agentic integration for editorial tasks.

## Technical Stack

Technologies are selected for longevity and legibility:

*   **Engine:** PHP 8.2+ (Strict Types, PSR-12)
*   **Frontend:** Pure PHP / CSS
*   **Admin Panel:** Vanilla JavaScript (ES6+)
*   **Storage:** Flat Files (Markdown + YAML)
*   **Verification:** PHPUnit 10+ / TDD / E2E Testing
