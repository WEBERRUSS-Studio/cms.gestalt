# cms.gestalt

**cms.gestalt** is a database-less content management system written in PHP. It manages site content through Markdown files, providing a full administration interface without the complexity of a database.

## Core Capabilities

### Content Management
- **Flat-File Storage**: Content is stored in plain Markdown files, simplifying backups and version control.
- **Blueprint System**: Structured content types (Collections) are defined via blueprints, enabling custom fields and automatic form generation.
- **Entry Lifecycle**: Full management of entries including publishing states, tagging, and revision history.
- **Page Hierarchy**: Support for static page structures with a configurable homepage.

### Administration
- **SPA Interface**: A responsive Vanilla JS administration panel with client-side routing and dark mode.
- **Blueprint Editor**: Visual tools for designing content structures and reordering fields.
- **Media Management**: Integrated file browser with thumbnail generation and drag-and-drop uploads.
- **Internationalization**: Multi-locale support with translation files and locale-aware formatting.

### Technical Foundation
- **Zero Dependencies**: Built on pure PHP. No external frameworks are required.
- **Security**: Integrated CSRF protection, rate limiting, security headers, and path traversal prevention.
- **Performance**: File-based caching with automatic invalidation.
- **Extensibility**: Plugin system supporting functionality extensions via ZIP uploads.

## Tech Stack

| Component | Technology |
| ----------- | ------------ |
| **Backend** | PHP 8.2+ |
| **Storage** | Markdown + YAML |
| **Frontend** | Pure PHP |
| **Admin Panel** | Vanilla JS SPA |
| **API** | REST (Session or Token based) |

## Requirements

- **PHP 8.2+**
- **Web Server**: Apache, nginx, Caddy, or PHP built-in server.
- **Extensions**: `mbstring`, `gd`.

## Installation

1. **Deploy the files** to your web server directory:
   ```bash
   git clone <repo-url> <your-web-root>/your-site
   ```

2. **Set permissions** for the following directories:
   - `content/`
   - `uploads/`
   - `.backups/`

3. **Configure the site**:
   Create `site/config.php` (refer to `site/config.example.php`) and define your admin credentials and site settings.

4. **Access the panel**:
   Login at `/panel/` using your configured credentials.

## Server Configuration

cms.gestalt is designed for minimal configuration.

- **Apache**: Works out of the box via the provided `.htaccess`.
- **nginx**: Requires the provided `nginx.conf` to ensure security and correct routing.
- **Subdirectories**: Fully supported; the system automatically detects the base path.

## Content Structure

Content is organized into **Collections**. Each collection consists of a directory containing a blueprint (`_config.yml`) and individual entries as `.md` files.

Example entry:
```markdown
=== title
My First Post

=== content
This content is written in **Markdown**.

=== status
published
```

Detailed documentation is available in the `docs/` directory.
