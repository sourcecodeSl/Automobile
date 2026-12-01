<?php
declare(strict_types=1);

interface AssistantProvider
{
    /**
     * Return one normalized tool batch or final response. The adapter must enforce
     * the remaining deadline, TLS, token cap and upstream response-size limit.
     */
    public function complete(array $request, int $remainingMs, int $maxOutputTokens): array;
}

interface AssistantToolFinalizer extends AssistantProvider
{
    public function finalizeTools(array $request, int $remainingMs, int $maxOutputTokens): array;
}

final class AssistantFailure extends RuntimeException
{
    private const ERRORS = [
        'provider_timeout' => [504, 'The vehicle assistant took too long to respond.'],
        'provider_rate_limited' => [503, 'The vehicle assistant is busy. Try again shortly.'],
        'provider_authentication' => [503, 'The vehicle assistant is temporarily unavailable.'],
        'provider_unavailable' => [503, 'The vehicle assistant is temporarily unavailable.'],
        'provider_not_configured' => [503, 'The vehicle assistant is temporarily unavailable.'],
        'provider_model_unavailable' => [503, 'The vehicle assistant is temporarily unavailable.'],
        'provider_request_rejected' => [502, 'The vehicle assistant could not complete its request.'],
        'provider_blocked' => [502, 'The vehicle assistant could not respond to that request.'],
        'provider_budget_exhausted' => [503, 'The vehicle assistant has reached its development request limit.'],
        'invalid_provider_response' => [502, 'The vehicle assistant could not verify its response.'],
        'invalid_tool_call' => [502, 'The vehicle assistant could not verify its inventory request.'],
        'tool_limit' => [502, 'The vehicle assistant could not complete the request within its limits.'],
        'inventory_unavailable' => [503, 'Public inventory is temporarily unavailable.'],
        'conversation_rate_limited' => [429, 'Too many messages. Try again shortly.'],
    ];

    public readonly int $httpStatus;

    public readonly string $safeCode;

    public function __construct(string $safeCode, public readonly ?int $retryAfter = null,
        public readonly ?string $validationStage = null, public readonly ?string $validationReason = null,
        public readonly array $diagnostic = [])
    {
        $this->safeCode = isset(self::ERRORS[$safeCode]) ? $safeCode : 'provider_unavailable';
        [$this->httpStatus, $message] = self::ERRORS[$this->safeCode];
        parent::__construct($message);
    }

    public static function invalidResponse(string $stage, string $reason): self
    {
        return new self('invalid_provider_response', validationStage: $stage, validationReason: $reason);
    }
}
