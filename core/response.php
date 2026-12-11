<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - HTTP response
 *
 * Handles HTTP response generation.
 */

class Response
{
    protected int $status = 200;

    /**
     * Get the HTTP status code.
     *
     * @return int The status code.
     */
    public function getStatusCode(): int
    {
        return $this->status;
    }
    protected array $headers = [];
    protected string|false $body = '';
    protected bool $sent = false;

    /**
     * Create a new Response instance
     */
    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->body = $body;
        $this->status = $status;
        $this->headers = $headers;
    }

    /**
     * Create a JSON response
     */
    public static function json(mixed $data, int $status = 200): self
    {
        $response = new self();
        $response->status = $status;
        $response->headers['content-Type'] = 'application/json; charset=utf-8';
        $flags = defined('DEBUG') && DEBUG ? JSON_PRETTY_PRINT : JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $response->body = json_encode($data, $flags);
        
        return $response;
    }

    /**
     * Create an HTML response
     *
     * The body passes the generic `page.html` filter, the extension point for
     * extensions that rewrite rendered markup. Without listeners this is a no-op.
     */
    public static function html(string $html, int $status = 200): self
    {
        $response = new self();
        $response->status = $status;
        $response->headers['content-Type'] = 'text/html; charset=UTF-8';
        $response->body = (string) ExtensionManager::instance()->filterEvent(
            HookNames::PAGE_HTML,
            $html,
            ['status' => $status]
        );

        return $response;
    }

    /**
     * Create a redirect response
     */
    public static function redirect(string $url, int $status = 302): self
    {
        $response = new self();
        $response->status = $status;
        $response->headers['Location'] = $url;
        $response->body = '';
        
        return $response;
    }

    /**
     * Create an empty response with status code
     */
    public static function make(int $status = 200): self
    {
        return new self('', $status);
    }

    /**
     * Send the response
     */
    public function send(): void
    {
        if ($this->sent) {
            return;
        }
        
        // Set status code
        if (!headers_sent($file, $line)) {
            http_response_code($this->status);
            foreach ($this->headers as $header => $value) {
                header("{$header}: {$value}");
            }
        }
        
        // Output body
        if ($this->body !== false && $this->body !== '') {
            echo $this->body;
        }
        
        $this->sent = true;
    }

    /**
     * Get the status code
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Get the body content
     */
    public function body(): string
    {
        return (string)$this->body;
    }

    /**
     * Add a header to the response
     */
    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    /**
     * Check if the response has a header
     */
    public function hasHeader(string $name): bool
    {
        return isset($this->headers[$name]);
    }

    /**
     * Get all response headers.
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Add an ETag to the response and return 304 if the client's cache is fresh.
     *
     * Generates a weak ETag from the response data, sets the ETag header,
     * and checks against the If-None-Match header. If the client already
     * has the current version, returns a 304 Not Modified response.
     *
     * @param mixed $data The data to generate an ETag from.
     * @return self|null A 304 response if the client's cache is fresh, or the original response with ETag header.
     */
    public function withEtag(mixed $data): ?self
    {
        $serverEtag = Etag::generate($data);

        if (Etag::validate(Etag::getClientEtag(), $serverEtag)) {
            // Client already has the current version
            return self::make(304);
        }

        $this->headers['ETag'] = $serverEtag;
        return $this;
    }
}
