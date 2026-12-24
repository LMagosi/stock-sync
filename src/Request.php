<?php

declare(strict_types=1);

namespace StockSync;

final readonly class Request
{
    /**
     * @param array<mixed> $query
     * @param array<mixed> $form
     */
    public function __construct(
        public string $method,
        public string $path,
        private array $query = [],
        private array $form = [],
        public string $body = '',
        public string $authorization = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        // Apache does not put this header in $_SERVER, so read it from the full list.
        $headers = array_change_key_case(getallheaders());

        return new self(
            $_SERVER['REQUEST_METHOD'],
            (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
            $_GET,
            $_POST,
            (string) file_get_contents('php://input'),
            $headers['authorization'] ?? '',
        );
    }

    public function query(string $name): string
    {
        return self::text($this->query[$name] ?? '');
    }

    public function form(string $name): string
    {
        return self::text($this->form[$name] ?? '');
    }

    /** Someone can send a list (?q[]=x) or broken characters. Both become an empty text. */
    private static function text(mixed $value): string
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }
}
