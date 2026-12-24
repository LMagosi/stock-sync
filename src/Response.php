<?php

declare(strict_types=1);

namespace StockSync;

final readonly class Response
{
    /** @param array<string, string> $headers */
    private function __construct(
        public int $status,
        public string $body,
        public array $headers,
    ) {
    }

    /** @param array<string, mixed> $data values for the template */
    public static function page(string $template, array $data = [], int $status = 200): self
    {
        $html = (static function () use ($template, $data): string {
            extract($data, EXTR_SKIP);
            // e() must be used for every value that is printed.
            $e = static fn (string|int $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            ob_start();
            require __DIR__ . "/../templates/{$template}.php";
            $content = (string) ob_get_clean();
            ob_start();
            require __DIR__ . '/../templates/layout.php';

            return (string) ob_get_clean();
        })();

        return new self($status, $html, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self($status, json_encode($data, JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json']);
    }

    public static function redirect(string $path): self
    {
        return new self(303, '', ['Location' => $path]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        echo $this->body;
    }
}
