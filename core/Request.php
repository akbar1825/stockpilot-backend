<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public array $params = [];
    public ?array $user = null;
    private ?array $decodedJson = null;

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly string $rawBody
    ) {}

    public static function capture(): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = preg_replace('#^/index\.php#', '', $uri);
        $uri = preg_replace('#^/api(?=/|$)#', '', $uri);
        $path = '/' . trim($uri, '/');
        if ($path === '') $path = '/';

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path,
            file_get_contents('php://input') ?: ''
        );
    }

    public function json(): array
    {
        if ($this->decodedJson !== null) return $this->decodedJson;
        if (trim($this->rawBody) === '') return $this->decodedJson = [];
        $data = json_decode($this->rawBody, true);
        if (!is_array($data)) throw new HttpException(400, 'invalid_json', 'Body harus berupa JSON yang valid.');
        return $this->decodedJson = $data;
    }

    public function bearerToken(): ?string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($header === '') {
            foreach ($headers as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0) { $header = $value; break; }
            }
        }
        return preg_match('/^Bearer\s+(.+)$/i', (string) $header, $matches) ? trim($matches[1]) : null;
    }
}
