<?php

namespace App\Http\Api;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * API klaida pagal docs/api.md: {"error": kodas, "message": tekstas žmogui}. Kodas – raktas faile api.php (lang).
 * Tai laukiamas atsisakymas, todėl į žurnalą nerašomas.
 */
final class ApiError extends RuntimeException implements ShouldntReport
{
    /**
     * @param  array<string, string>  $replace
     */
    public function __construct(
        public readonly string $error,
        public readonly int $status,
        private readonly array $replace = [],
    ) {
        parent::__construct($error);
    }

    public function render(): JsonResponse
    {
        return self::json($this->error, $this->status, $this->replace);
    }

    /**
     * @param  array<string, string>  $replace
     * @param  array<string, mixed>  $headers
     */
    public static function json(string $error, int $status, array $replace = [], array $headers = []): JsonResponse
    {
        return new JsonResponse(['error' => $error, 'message' => __('api.errors.'.$error, $replace)], $status, $headers);
    }
}
