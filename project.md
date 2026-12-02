# Project: cms.gestalt

## Lean core. Agentic extension.

**cms.gestalt** is a calculated response to the unnecessary complexity of modern content management. While the industry has trended toward heavy frameworks and massive database dependencies, this system returns to a foundation of simplicity, speed, and total control.

The vision is straightforward: a stable, lightweight skeleton that handles the essentials of web orchestration. By keeping the core lean, the system is designed to be shaped and scaled through agentic engineering—allowing the implementation to evolve through precise, AI-assisted extensions that adhere to strictly defined human standards.

## The Philosophy: Digital Sovereignty

The system is built on the principle of "Vanilla-First." This is not a rejection of progress, but a choice for longevity.

- **Zero Framework Rot:** By avoiding external frameworks, we eliminate the cycle of breaking updates and the accumulation of third-party technical debt.
- **Headless by Nature:** Content is stored in plain Markdown and YAML. This makes the system inherently decoupled, portable, and capable of serving any frontend without friction.
- **Total Transparency:** The architecture is legible. A developer can trace a request from the URL to the final HTML without navigating through layers of abstraction.

## The Architecture: Deliberate Separation

To maintain a zero-debt codebase, the system is organized into three independent layers:

### 1. The Pure-PHP Frontend
A lean rendering engine designed for minimal delivery latency. It transforms Markdown and YAML into HTML with minimal overhead, treating the filesystem as the single source of truth.

### 2. The Stateless REST API
A focused, secure bridge for editorial orchestration. It provides necessary CRUD operations while enforcing professional security standards: Argon2id hashing, CSRF protection, and strict rate-limiting.

### 3. The Vanilla JS Admin Panel
A modern Single-Page Application (SPA) built with pure JavaScript. It provides a focused, high-performance interface for content owners, removing technical overhead and ensuring clarity.

## The Agentic Workflow: Human Intent, Agentic Execution

**cms.gestalt** is engineered to be developed and maintained through a structured partnership between human designers and AI agents. This workflow replaces haphazard prompting with a rigorous, knowledge-driven system:

- **The Knowledge Layer:** Humans define the standards. Architecture, coding rules, and project memory are codified in `.agents/rules`, `.agents/decisions`, and `.agents/memory`. This creates a deterministic boundary for AI operations.
- **Agentic Orchestration:** Agents act as skilled executors. They do not guess; they reference the knowledge layer to implement features or resolve issues, ensuring that every line of code adheres to the project's core philosophy.
- **The Iron Loop Verification:** No agentic change is accepted without proof. Every modification must pass the "Iron Loop"—a strict TDD cycle where failing tests are written before implementation and verified through a comprehensive test suite.
- **Continuous Learning:** The outcome of every task is fed back into the knowledge layer. Decisions are recorded, and lessons learned are memorialized, allowing the system to evolve its own intelligence over time.

## Key Capabilities

### Structured Content & The Creative Loop
*   **Blueprint System:** Complex data types are defined via `_config.yml`, enabling structured content and automatic form generation while maintaining the simplicity of plain text.
*   **Design $\leftrightarrow$ Code:** The system supports a continuous loop where visual intent transforms into structured code, and codebase refinements update design tokens.
*   **Native i18n:** Multi-language support is integrated into the core, treating localized content as a first-class citizen.

### The "Iron Loop" of Robustness
Stability is ensured through a rigorous, predictable verification cycle:
*   **Strict TDD Workflow:** Every feature begins with a failing test. This "Iron Loop" ensures the core remains stable and regression-free.
*   **Hardened Security:** Integrated protection against directory traversal and XSS. Every mutation is validated, and every path is strictly checked.
*   **Atomic IO:** Content writes are handled atomically to prevent corruption, ensuring the system is production-ready.

### Modular Extensibility
The architecture is built for growth. Through a decoupled plugin system and a hook-based lifecycle, new functionality is added without modifying the core. This ensures the system can scale from a simple site to a complex platform without losing its inherent simplicity.

## Roadmap
*   **Model Context Protocol (MCP):** Planned as a companion to the REST API, MCP will be implemented to enable direct, high-fidelity agentic integration for editorial tasks.
*   **Harness/CLI Orchestration:** While editorial tasks flow through the API and MCP, design implementations and codebase refinements will be managed via a dedicated harness/CLI to ensure a precise transition from visual intent to code.

## Technical Stack
*   **Engine:** PHP 8.2+ (Strict Types, PSR-12)
*   **Frontend:** Pure PHP / CSS
*   **Admin Panel:** Vanilla JavaScript (ES6+)
*   **Storage:** Flat Files (Markdown + YAML)
*   **Verification:** PHPUnit 10+ / TDD / E2E Testing
