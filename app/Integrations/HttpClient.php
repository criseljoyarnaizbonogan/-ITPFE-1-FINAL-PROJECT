<?php
declare(strict_types=1);

namespace App\Integrations;

/** Tiny cURL wrapper used by the external API adapters (timeouts + non-2xx handling). */
final class HttpClient
{
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 8): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('The PHP cURL extension is required for external API calls');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => array_merge(['User-Agent: IsdaDiretso/1.0 (capstone project)'], $headers),
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false) {
            throw new \RuntimeException('External service unreachable: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException('External service returned HTTP ' . $status);
        }
        return ['status' => $status, 'body' => $response, 'json' => json_decode($response, true)];
    }
}
