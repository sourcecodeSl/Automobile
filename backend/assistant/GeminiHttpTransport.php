<?php
declare(strict_types=1);

require_once __DIR__ . '/AssistantProvider.php';

final class GeminiHttpTransport
{
    public function __construct(private int $connectMs, private ?string $caFile = null)
    {
    }

    public function __invoke(string $url, array $headers, string $json, int $remainingMs): array
    {
        if (!extension_loaded('curl') || ($this->caFile !== null && !is_readable($this->caFile))) {
            throw new AssistantFailure('provider_not_configured');
        }
        $handle = curl_init($url);
        if ($handle === false) {
            throw new AssistantFailure('provider_not_configured');
        }
        $body = '';
        $retry = null;
        $limitExceeded = false;
        $connectLimit = min($this->connectMs, $remainingMs);
        try {
            $options = [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_PROTOCOLS_STR => 'https',
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT_MS => $connectLimit,
                CURLOPT_TIMEOUT_MS => $remainingMs,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$limitExceeded): int {
                    if (strlen($body) + strlen($chunk) > 262144) {
                        $limitExceeded = true;
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
                CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$retry): int {
                    if (stripos($header, 'Retry-After:') === 0) {
                        $value = trim(substr($header, 12));
                        $retry = preg_match('/^[0-9]+$/D', $value) ? (int) $value : max(0, (strtotime($value) ?: time()) - time());
                    }
                    return strlen($header);
                },
            ];
            if ($this->caFile !== null) {
                $options[CURLOPT_CAINFO] = $this->caFile;
            } elseif (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
            }
            if (!curl_setopt_array($handle, $options)) {
                throw new AssistantFailure('provider_not_configured');
            }
            if (curl_exec($handle) === false) {
                if ($limitExceeded) {
                    throw AssistantFailure::invalidResponse('http_transport', 'response_size_limit');
                }
                $errno = curl_errno($handle);
                $category = match ($errno) {
                    CURLE_OPERATION_TIMEDOUT => 'timeout',
                    51, 60, 77, 83, 90, 91 => 'tls_verification',
                    CURLE_SSL_CONNECT_ERROR => 'tls_handshake',
                    CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_CONNECT => 'connection',
                    default => 'transport',
                };
                $diagnostic = ['category' => $category, 'curlCode' => $errno];
                if ($category === 'timeout') {
                    $info = curl_getinfo($handle);
                    $diagnostic += ['connectLimitMs' => $connectLimit, 'totalLimitMs' => $remainingMs];
                    foreach (['namelookup_time_us' => 'dnsMs', 'connect_time_us' => 'tcpMs',
                        'appconnect_time_us' => 'tlsMs', 'starttransfer_time_us' => 'firstByteMs'] as $key => $label) {
                        $diagnostic[$label] = isset($info[$key]) && $info[$key] > 0
                            ? intdiv($info[$key], 1000) : null;
                    }
                }
                throw new AssistantFailure($category === 'timeout' ? 'provider_timeout' : 'provider_unavailable', diagnostic: $diagnostic);
            }
            return ['status' => curl_getinfo($handle, CURLINFO_RESPONSE_CODE), 'body' => $body, 'retryAfter' => $retry];
        } finally {
            curl_close($handle);
        }
    }
}
