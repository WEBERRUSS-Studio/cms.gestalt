# TASK-03: CLI Tool

> **Priorität:** 🔴 Kritisch | **Status:** Open | **Erstellt:** 2026-07-10
> **Abhängigkeiten:** TASK-01 (Field Type Registry) | **Vorgänger:** Keine
> **Geschätzt:** 5 Tage | **Impact:** Developer Experience — Scaffolding ohne Panel

---

## Hintergrund

Aktuell gibt es **kein CLI Tool** für cms.gestalt. Alle Operationen müssen über das Panel oder manuell durchgeführt werden.

**Problem:**

1. Keine Scaffolding für Collections, Entries, Plugins
2. Keine Migration-Tools
3. Keine Admin-User-Creation aus CLI
4. Keine Backup/Restore-Funktionen

---

## Anforderungen

### 3.1 CLI-Entry-Point

```php
#!/usr/bin/env php
<?php

// cli/gestalt

declare(strict_types=1);

use gestalt\CLI\Console;
use gestalt\CLI\Commands;

require_once __DIR__ . '/../core/autoloader.php';
require_once __DIR__ . '/../core/helpers.php';

// Load commands
$commands = new Commands();

// Create console and run
$console = new Console($commands);
$console->run();
```

### 3.2 Console-Klasse

```php
// core/cli/console.php
namespace gestalt\CLI;

class Console
{
    private Commands $commands;
    private array $input;
    private int $position;
    
    public function __construct(Commands $commands)
    {
        $this->commands = $commands;
        $this->input = explode(' ', implode(' ', array_slice($_SERVER['argv'], 1)));
        $this->position = 0;
    }
    
    public function run(): void
    {
        // Check for --help
        if (in_array('--help', $this->input) || in_array('-h', $this->input)) {
            $this->showHelp();
            return;
        }
        
        // Check for --version
        if (in_array('--version', $this->input) || in_array('-v', $this->input)) {
            echo "cms.gestalt v" . VERSION . "\n";
            return;
        }
        
        // Get command
        $commandName = $this->input[$this->position] ?? '';
        
        if (empty($commandName)) {
            $this->showHelp();
            return;
        }
        
        // Find and execute command
        $command = $this->commands->get($commandName);
        
        if (!$command) {
            $this->error("Command '{$commandName}' not found.");
            $this->showHelp();
            return;
        }
        
        // Execute command
        try {
            $command->execute($this->input, $this);
        } catch (\Throwable $e) {
            $this->error("Error: " . $e->getMessage());
            exit(1);
        }
    }
    
    private function showHelp(): void
    {
        echo "cms.gestalt - A flat-file CMS\n";
        echo "Usage: cms.gestalt <command> [options]\n\n";
        echo "Commands:\n";
        
        foreach ($this->commands->getAll() as $name => $command) {
            echo "  {$name}\n";
            echo "    {$command->getDescription()}\n";
        }
        
        echo "\nOptions:\n";
        echo "  --help, -h    Show this help message\n";
        echo "  --version, -v Show version\n";
    }
    
    public function ask(string $question): string
    {
        echo $question . ' ';
        return trim(fgets(STDIN) ?: '');
    }
    
    public function askChoice(string $question, array $choices, string $default = ''): string
    {
        echo $question . "\n";
        
        foreach ($choices as $i => $choice) {
            $prefix = $choice === $default ? '>' . str_repeat(' ', strlen($choice)) . '<' : ' ' . str_repeat(' ', strlen($choice)) . ' ';
            echo "  {$prefix} {$choice}\n";
        }
        
        echo 'Enter choice: ';
        $answer = trim(fgets(STDIN) ?: '');
        
        return $answer ?: $default;
    }
    
    public function info(string $message): void
    {
        echo "\033[32m[INFO]\033[0m {$message}\n";
    }
    
    public function warn(string $message): void
    {
        echo "\033[33m[WARN]\033[0m {$message}\n";
    }
    
    public function error(string $message): void
    {
        echo "\033[31m[ERROR]\033[0m {$message}\n";
    }
}
```

### 3.3 Commands-Klasse

```php
// core/cli/commands.php
namespace gestalt\CLI;

class Commands
{
    private array $commands = [];
    
    public function __construct()
    {
        // Register default commands
        $this->register(new InitCommand());
        $this->register(new MakeCollectionCommand());
        $this->register(new MakeEntryCommand());
        $this->register(new MakePluginCommand());
        $this->register(new MakeFieldCommand());
        $this->register(new CreateAdminCommand());
        $this->register(new BackupCommand());
        $this->register(new RestoreCommand());
        $this->register(new ClearCacheCommand());
    }
    
    public function register(Command $command): void
    {
        $this->commands[$command->getName()] = $command;
    }
    
    public function get(string $name): ?Command
    {
        return $this->commands[$name] ?? null;
    }
    
    public function getAll(): array
    {
        return $this->commands;
    }
}
```

### 3.4 Beispiel: InitCommand

```php
// core/cli/commands/init-command.php
namespace gestalt\CLI\Commands;

use gestalt\CLI\Command;
use gestalt\CLI\Console;

class InitCommand extends Command
{
    public function getName(): string
    {
        return 'init';
    }
    
    public function getDescription(): string
    {
        return 'Initialize a new cms.gestalt project';
    }
    
    public function execute(array $input, Console $console): void
    {
        $targetDir = $input[1] ?? '.';
        
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        
        // Create directory structure
        $dirs = [
            'content',
            'content/collections',
            'content/pages',
            'content/trash',
            'content/revisions',
            'site',
            'site/templates',
            'site/snippets',
            'site/config',
            'uploads',
            'media',
            'plugins',
        ];
        
        foreach ($dirs as $dir) {
            $path = $targetDir . '/' . $dir;
            if (!is_dir($path)) {
                mkdir($path, 0755, true);
                $console->info("Created directory: {$dir}");
            }
        }
        
        // Create default config
        $configFile = $targetDir . '/site/config.php';
        if (!is_file($configFile)) {
            file_put_contents($configFile, "<?php\n\nreturn [\n    'site' => [\n        'name' => 'My Site',\n        'debug' => false,\n        'locale' => 'en',\n    ],\n];\n");
            $console->info("Created config: config.php");
        }
        
        // Create default page
        $pageDir = $targetDir . '/content/pages';
        $aboutFile = $pageDir . '/about.yml';
        if (!is_file($aboutFile)) {
            file_put_contents($aboutFile, "title: About\nstatus: published\n---\nWelcome to cms.gestalt!");
            $console->info("Created page: about.yml");
        }
        
        $console->info("Project initialized in: {$targetDir}");
    }
}
```

### 3.5 Beispiel: MakeCollectionCommand

```php
// core/cli/commands/make-collection-command.php
namespace gestalt\CLI\Commands;

use gestalt\CLI\Command;
use gestalt\CLI\Console;

class MakeCollectionCommand extends Command
{
    public function getName(): string
    {
        return 'make:collection';
    }
    
    public function getDescription(): string
    {
        return 'Create a new collection';
    }
    
    public function execute(array $input, Console $console): void
    {
        $name = $input[1] ?? '';
        
        if (empty($name)) {
            $name = $console->ask('Collection name (e.g., blog, news):');
        }
        
        $name = strtolower(str_replace([' ', '-'], '_', $name));
        
        $configFile = CONTENT_DIR . '/collections/' . $name . '.yml';
        
        if (is_file($configFile)) {
            $console->error("Collection '{$name}' already exists.");
            return;
        }
        
        $fields = [];
        $fields[] = 'title:text:Required';
        
        $fieldsInput = $console->ask('Add fields (comma-separated, e.g., author:date, content:markdown):');
        
        if (!empty($fieldsInput)) {
            foreach (explode(',', $fieldsInput) as $fieldInput) {
                $fieldInput = trim($fieldInput);
                if (!empty($fieldInput)) {
                    $fields[] = $fieldInput;
                }
            }
        }
        
        $config = "---\nname: {$name}\nfields:\n";
        
        foreach ($fields as $field) {
            $parts = explode(':', $field);
            $fieldName = $parts[0] ?? '';
            $fieldType = $parts[1] ?? 'text';
            $fieldRequired = isset($parts[2]) && $parts[2] === 'Required';
            
            $config .= "  - name: {$fieldName}\n";
            $config .= "    type: {$fieldType}\n";
            $config .= "    required: " . ($fieldRequired ? 'true' : 'false') . "\n";
        }
        
        file_put_contents($configFile, $config);
        
        $console->info("Collection '{$name}' created.");
        $console->info("Config file: {$configFile}");
    }
}
```

---

## Acceptance Criteria

- [ ] CLI-Entry-Point (`cli/gestalt`) erstellt
- [ ] `Console`-Klasse mit Help/Version
- [ ] `Commands`-Klasse mit Command-Registry
- [ ] `init`-Command: Erstellt Projekt-Struktur
- [ ] `make:collection`-Command: Erstellt Collection mit Feldern
- [ ] `make:entry`-Command: Erstellt Entry
- [ ] `make:plugin`-Command: Erstellt Plugin-Struktur
- [ ] `make:field`-Command: Erstellt Feldtyp
- [ ] `create:admin`-Command: Erstellt Admin-User
- [ ] `backup`-Command: Erstellt Backup
- [ ] `restore`-Command: Stellt Backup wieder her
- [ ] `clear:cache`-Command: Löscht Cache
- [ ] Tests: CLI-Commands funktionieren

---

## Risiken & Fallstricke

| Risiko | Severity | Mitigation |
| -------- | ---------- | ------------ |
| CLI benötigt Panel-Abhängigkeiten | Mittel | CLI-Bootstrap nur Core laden |
| Interaktive Fragen in CI-Umgebung | Niedrig | Non-Interactive-Mode für CI |
| Error-Handling in CLI unvollständig | Hoch | Try-catch um alle Commands |

---

## Definition of Done

- [ ] CLI-Tool erstellt
- [ ] Alle Grund-Commands implementiert
- [ ] Tests vorhanden
- [ ] Dokumentation: CLI-Usage

---

## Nächste Schritte nach Done

- TASK-04: API-Tokens (unabhängig)
- TASK-16: Content-Migration Import (abhängig von CLI-03)
