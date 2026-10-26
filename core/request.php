<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - HTTP request
 *
 * Handles HTTP request parsing and input access.
 */

class Request
{
    protected static ?self $instance = null;
    
    protected string $method;
    protected string $uri;
    protected string $pathInfo;
    protected string $queryString = '';
    protected array $params = [];
    protected array $get;
    protected array $post;
    protected array $headers = [];
    protected array $cookies = [];
    protected array $files = [];
    protected ?array $jsonBody = null;

    protected function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        
        // Handle method spoofing
        if ($this->method === 'POST' && isset($_POST['_method'])) {
            $this->method = strtoupper($_POST['_method']);
        }
        
        $this->uri = $_SERVER['REQUEST_URI'] ?? '/';
        
        // Parse path info and query string
        $parts = parse_url($this->uri);
        $this->pathInfo = $parts['path'] ?? '/';
        $this->queryString = $parts['query'] ?? '';

        // Consecutive slashes collapse to one (e.g. "/cms.gestalt//index.php").
        // REQUEST_URI can carry them verbatim while PHP_SELF is already
        // normalized, which would leave an empty segment in the path.
        $this->pathInfo = preg_replace('#/+#', '/', $this->pathInfo);
        
        // Strip the base path (subdirectory) from the URI
        // When running in a subdirectory like /00_essay/, we need to detect and remove it
        // Use PHP_SELF for reliable base path detection (mod_rewrite may strip prefix from SCRIPT_NAME)
        // Strip /index.php prefix to handle clean URLs like /gestalt-dev/index.php/portfolio
        if (isset($_SERVER['PHP_SELF'])) {
            $phpSelf = $_SERVER['PHP_SELF'];
            // Remove /index.php and everything after it to get the base path
            $phpSelf = preg_replace('#/index\.php.*$#', '', $phpSelf);
            $basePath = $phpSelf === '' || $phpSelf === '/' ? '' : $phpSelf;
            if ($basePath !== '.' && $basePath !== '/' && strlen($basePath) > 0) {
                if (strpos($this->pathInfo, $basePath) === 0) {
                    $this->pathInfo = substr($this->pathInfo, strlen($basePath)) ?: '/';
                }
            }
        }
        
        // Fallback: try SCRIPT_NAME if PHP_SELF didn't work
        if ($this->pathInfo !== ($_SERVER['REQUEST_URI'] ?? '/') && isset($_SERVER['SCRIPT_NAME'])) {
            $scriptName = parse_url($_SERVER['SCRIPT_NAME'], PHP_URL_PATH);
            if ($scriptName && $scriptName !== '/' && strpos($this->pathInfo, $scriptName) === 0) {
                $basePath = dirname($scriptName);
                if ($basePath !== '.' && strlen($basePath) > 0) {
                    $this->pathInfo = substr($this->pathInfo, strlen($basePath)) ?: '/';
                } else {
                    $this->pathInfo = str_replace($scriptName, '', $this->pathInfo) ?: '/';
                }
            } elseif (isset($_SERVER['SCRIPT_FILENAME'])) {
                $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
                $scriptFile = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']);
                $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
                
                if ($docRoot && strpos($scriptFile, $docRoot) === 0) {
                    $relative = ltrim(substr($scriptFile, strlen($docRoot)), '/\\');
                    $baseDir = dirname($relative);
                    
                    if ($baseDir && $baseDir !== '.') {
                        $basePath = '/' . str_replace('\\', '/', $baseDir);
                        if (strpos('/' . ltrim($this->pathInfo, '/'), ltrim($basePath, '/')) === 0 || strpos($this->pathInfo, $basePath) === 0) {
                            $this->pathInfo = preg_replace('/^' . preg_quote($basePath, '/') . '?/', '', $this->pathInfo) ?: '/';
                        }
                    }
                }
            }
        }

        // Strip /index.php prefix for nginx compatibility
        // When URLs include index.php/ (e.g. /index.php/about), strip it so routing sees /about
        if (strpos($this->pathInfo, '/index.php/') === 0) {
            $this->pathInfo = '/' . substr($this->pathInfo, strlen('/index.php/'));
        } elseif ($this->pathInfo === '/index.php') {
            $this->pathInfo = !empty($_GET['route'])
                ? '/' . ltrim($_GET['route'], '/')
                : '/';
        }

        $this->get = $_GET;
        $this->post = $_POST;
        $this->cookies = $_COOKIE;
        $this->files = $_FILES;
        
        // Parse additional headers
        if (function_exists('getallheaders')) {
            $this->headers = getallheaders();
        } else {
            foreach ($_SERVER as $key => $value) {
                if (strpos($key, 'HTTP_') === 0) {
                    $key = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                    $this->headers[$key] = $value;
                }
            }
        }
        
        // Parse body for POST requests with JSON content type
        if ($this->method === 'POST') {
            $contentType = $this->header('content-type', '');
            if (strpos($contentType, 'application/json') !== false) {
                $rawBody = file_get_contents('php://input');
                $this->jsonBody = json_decode($rawBody, true) ?? [];
            }
        }
        
        // Handle method spoofing for PUT, PATCH, DELETE
        $putPath = preg_replace('/\?.*/', '', $this->uri);
        if (in_array($this->method, ['PUT', 'PATCH', 'DELETE']) && strpos($putPath, '/api/') === 0) {
            // Parse body for PUT/PATCH/DELETE requests
            $rawBody = file_get_contents('php://input');
            
            $contentType = $this->header('content-type', '');
            
            if (strpos($contentType, 'application/json') !== false) {
                $this->jsonBody = json_decode($rawBody, true) ?? [];
            } else {
                parse_str($rawBody, $parsed);
                $this->post = array_merge($this->post, $parsed);
            }
        }
    }

    /**
     * Get the current request instance
     */
    public static function create(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        
        return self::$instance;
    }

    /**
     * Get the request method
     */
    public function method(): string
    {
        return $this->method;
    }

    /**
     * Check if the request method is of given type
     */
    public function isMethod(string $method): bool
    {
        return strtoupper($this->method) === strtoupper($method);
    }

    /**
     * Get the request URI
     */
    public function uri(): string
    {
        return $this->uri;
    }

    /**
     * Get the path info
     */
    public function path(): string
    {
        return $this->pathInfo;
    }

    /**
     * Get the query string
     */
    public function queryString(): string
    {
        return $this->queryString;
    }

    /**
     * Get all GET parameters
     */
    public function all(): array
    {
        return array_merge($this->get, $this->post);
    }

    /**
     * Get an input parameter
     */
    public function get(string $key, mixed $default = null): mixed
    {
        // Check POST first, then GET
        $value = $this->post[$key] ?? null;
        if ($value !== null) {
            return $value;
        }
        
        return $this->get[$key] ?? $default;
    }

    /**
     * Get an input parameter from POST, falling back to JSON body.
     * This supports both form-encoded and JSON POST requests.
     */
    public function post(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            return $this->post[$key];
        }
        if (isset($this->jsonBody[$key])) {
            return $this->jsonBody[$key];
        }
        return $default;
    }

    /**
     * Get an input parameter from GET only
     */
    public function query(string $key, mixed $default = null): mixed
    {
        return $this->get[$key] ?? $default;
    }

    /**
     * Get JSON body input
     */
    public function json(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->jsonBody ?? [];
        }
        
        $json = $this->jsonBody ?? [];
        return Arr::get($json, $key, $default);
    }

    /**
     * Get a cookie value
     */
    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    /**
     * Get all uploaded files
     */
    public function file(string $key): array
    {
        return $this->files[$key] ?? [];
    }

    /**
     * Get a header value
     */
    public function header(string $key, mixed $default = null): mixed
    {
        $headers = array_change_key_case($this->headers, CASE_LOWER);
        // Also replace hyphens with underscores in keys (e.g. 'content-type' -> 'content_type')
        $normalized = [];
        foreach ($headers as $k => $v) {
            $normalized[str_replace('-', '_', $k)] = $v;
        }
        return $normalized[str_replace('-', '_', $key)] ?? $default;
    }

    /**
     * Check if the request is an AJAX request
     */
    public function isAjax(): bool
    {
        return strtolower($this->header('x-requested-header', '')) === 'xmlhttprequest'
            || strtolower($this->header('x-requested-with', '')) === 'xmlhttprequest';
    }

    /**
     * Check if the request is a JSON request
     */
    public function isWantsJson(): bool
    {
        $accept = strtolower($this->header('accept', ''));
        
        return strpos($accept, 'application/json') !== false
            || ($accept === '' && $this->isAjax());
    }

    /**
     * Get the full URL
     */
    public function url(): string
    {
        $scheme = $this->scheme();
        $host = $this->header('host', 'localhost');
        
        return $scheme . '://' . $host . $this->uri;
    }

    /**
     * Get the request scheme
     */
    public function scheme(): string
    {
        if ($this->header('x-forwarded-proto') === 'https') {
            return 'https';
        }
        
        return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    }

    /**
     * Get the client IP address
     */
    public function ip(): ?string
    {
        // C37: one answer to "which client is this" in the product — the rate
        // limiter's, so a log line and a rate-limit bucket can never name two
        // different addresses for the same request. The null for a context
        // without a peer (CLI, tests) stays: "no peer" is not "a peer".
        return isset($_SERVER['REMOTE_ADDR']) ? RateLimiter::clientIp() : null;
    }

    /**
     * Get a sanitized input parameter.
     *
     * @param string $key The input key.
     * @param string $type The sanitization type: 'string', 'email', 'url', 'int', 'float', or 'html'.
     * @return mixed The sanitized value, or null if not found.
     */
    public function sanitize(string $key, string $type = 'string'): mixed
    {
        $value = $this->get($key);
        if ($value === null) {
            return null;
        }
        return match (strtolower($type)) {
            'email' => Sanitizer::email($value),
            'url' => Sanitizer::url($value),
            'int' => Sanitizer::int($value),
            'float' => Sanitizer::float($value),
            'html' => Sanitizer::html($value),
            default => Sanitizer::string($value),
        };
    }

    /**
     * Get an array of sanitized values based on rules.
     *
     * @param array $rules Map of key => type (e.g. ['name' => 'string', 'email' => 'email', 'age' => 'int']).
     * @return array The sanitized values.
     */
    public function validated(array $rules): array
    {
        $result = [];
        foreach ($rules as $key => $type) {
            $result[$key] = $this->sanitize($key, $type);
        }
        return $result;
    }

    /**
     * Validate and get an entry ID from input.
     *
     * @param string $key The input key to read from.
     * @return string The validated entry ID.
     * @throws \InvalidArgumentException If the entry ID is invalid.
     */
    public function validateEntryId(string $key = 'entryId'): string
    {
        $value = $this->get($key);
        $validated = validateEntryId($value ?? '');

        if ($validated === null) {
            throw new \InvalidArgumentException("Invalid entry ID: " . ($value ?? '(empty)'));
        }

        return $validated;
    }

    /**
     * Validate and get a filename from input.
     *
     * @param string $key The input key to read from.
     * @return string The validated filename.
     * @throws \InvalidArgumentException If the filename is invalid.
     */
    public function validateFilename(string $key = 'file'): string
    {
        $value = $this->get($key);
        $validated = validateFilename($value ?? '');

        if ($validated === null) {
            throw new \InvalidArgumentException("Invalid filename: " . ($value ?? '(empty)'));
        }

        return $validated;
    }
}
