<?php

namespace App\Modules\Checks\Support;

use App\Modules\Checks\Models\Check;

/**
 * Normalised HTTP check options, read the same way by the hub executor and the probe work payload.
 */
final readonly class HttpCheckOptions
{
    public const METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $method = 'GET',
        public array $headers = [],
        public ?string $body = null,
        public bool $followRedirects = false,
        public bool $verifyTls = true,
        public ?int $expectedStatus = null,
        public ?string $keyword = null,
        public bool $keywordMustBeAbsent = false,
        public ?string $jsonPath = null,
        public ?string $jsonExpected = null,
        public ?string $username = null,
        public ?string $password = null,
        public ?string $bearerToken = null,
    ) {}

    public static function fromCheck(Check $check): self
    {
        $config = $check->config ?? [];
        $credentials = $check->credentials ?? [];
        $method = strtoupper((string) ($config['method'] ?? 'GET'));
        $headers = [];

        foreach ((array) ($config['headers'] ?? []) as $name => $value) {
            if (is_string($name) && $name !== '' && is_scalar($value)) {
                $headers[$name] = (string) $value;
            }
        }

        return new self(
            method: in_array($method, self::METHODS, true) ? $method : 'GET',
            headers: $headers,
            body: self::stringOrNull($config['body'] ?? null),
            followRedirects: (bool) ($config['follow_redirects'] ?? false),
            verifyTls: (bool) ($config['verify_tls'] ?? true),
            expectedStatus: isset($config['expected_status']) ? (int) $config['expected_status'] : null,
            keyword: self::stringOrNull($config['keyword'] ?? null),
            keywordMustBeAbsent: ($config['keyword_mode'] ?? 'present') === 'absent',
            jsonPath: self::stringOrNull($config['json_path'] ?? null),
            jsonExpected: self::stringOrNull($config['json_expected'] ?? null),
            username: self::stringOrNull($credentials['username'] ?? null),
            password: self::stringOrNull($credentials['password'] ?? null),
            bearerToken: self::stringOrNull($credentials['bearer_token'] ?? null),
        );
    }

    public function needsBody(): bool
    {
        return $this->keyword !== null || $this->jsonPath !== null;
    }

    /**
     * Why the response fails the check, or null when it passes.
     */
    public function failureFor(int $status, ?string $body): ?string
    {
        $statusOk = $this->expectedStatus !== null ? $status === $this->expectedStatus : $status < 400;

        if (! $statusOk) {
            return "HTTP {$status}";
        }

        if ($this->keyword !== null) {
            $found = str_contains((string) $body, $this->keyword);

            if ($this->keywordMustBeAbsent && $found) {
                return 'Unwanted keyword found';
            }

            if (! $this->keywordMustBeAbsent && ! $found) {
                return 'Keyword not found';
            }
        }

        if ($this->jsonPath !== null) {
            return $this->jsonFailure((string) $body);
        }

        return null;
    }

    /**
     * Payload sent to probes (Go agent mirrors these keys in probe.CheckConfig).
     *
     * @return array<string, mixed>
     */
    public function toProbeConfig(): array
    {
        return array_filter([
            'method' => $this->method,
            'headers' => $this->headers === [] ? null : $this->headers,
            'body' => $this->body,
            'follow_redirects' => $this->followRedirects ?: null,
            'insecure_tls' => $this->verifyTls ? null : true,
            'expected_status' => $this->expectedStatus,
            'keyword' => $this->keyword,
            'keyword_absent' => $this->keywordMustBeAbsent ?: null,
            'json_path' => $this->jsonPath,
            'json_expected' => $this->jsonExpected,
            'basic_user' => $this->username,
            'basic_pass' => $this->password,
            'bearer_token' => $this->bearerToken,
        ], fn ($v) => $v !== null);
    }

    private function jsonFailure(string $body): ?string
    {
        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return 'Response is not JSON';
        }

        $missing = new \stdClass;
        $value = data_get($decoded, $this->jsonPath, $missing);

        if ($value === $missing) {
            return "JSON path {$this->jsonPath} not found";
        }

        if ($this->jsonExpected === null) {
            return null;
        }

        $actual = match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_scalar($value) => (string) $value,
            default => json_encode($value),
        };

        return $actual === $this->jsonExpected
            ? null
            : "JSON {$this->jsonPath} = {$actual}, expected {$this->jsonExpected}";
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
