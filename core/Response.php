<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    private function __construct(private int $status, private array $body) {}

    public static function ok(mixed $data = null, int $status = 200): self
    {
        return new self($status, ['success' => true, 'data' => $data]);
    }

    public static function created(mixed $data = null): self
    {
        return self::ok($data, 201);
    }

    public static function error(int $status, string $code, string $message, array $details = []): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) $error['details'] = $details;
        return new self($status, ['success' => false, 'error' => $error]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
