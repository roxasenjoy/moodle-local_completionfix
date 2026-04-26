<?php
/**
 * Example Moodle Web Services HTTP client.
 *
 * Drop-in helper for calling Moodle WS functions from a PHP application.
 * Zero external dependencies — uses curl.
 *
 * In a Symfony project, register it as a service:
 *
 *   # config/services.yaml
 *   services:
 *     App\Service\MoodleApiClient:
 *       arguments:
 *         $moodleUrl:   '%env(MOODLE_URL)%'
 *         $moodleToken: '%env(MOODLE_TOKEN)%'
 *
 *   # .env.local
 *   MOODLE_URL=https://your-moodle.tld
 *   MOODLE_TOKEN=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
 *
 * License: GNU GPL v3 or later (matching the plugin license).
 */

namespace App\Service;

class MoodleApiClient
{
    public function __construct(
        private string $moodleUrl,
        private string $moodleToken,
        private int $timeoutSeconds = 60,
    ) {
        if (empty($this->moodleUrl) || empty($this->moodleToken)) {
            throw new \InvalidArgumentException('MoodleApiClient: moodleUrl and moodleToken are required.');
        }
    }

    /**
     * Call a Moodle WS function and return the decoded JSON response.
     *
     * @throws \RuntimeException on HTTP error or Moodle-side error envelope
     */
    public function call(string $function, array $params = []): array
    {
        $endpoint = rtrim($this->moodleUrl, '/') . '/webservice/rest/server.php';

        $payload = http_build_query(array_merge($params, [
            'wstoken'            => $this->moodleToken,
            'wsfunction'         => $function,
            'moodlewsrestformat' => 'json',
        ]));

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);

        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new \RuntimeException(sprintf(
                'HTTP error calling Moodle WS %s: %s',
                $function,
                $err,
            ));
        }

        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException(sprintf(
                'Moodle WS %s returned HTTP %d: %s',
                $function,
                $code,
                substr((string) $body, 0, 500),
            ));
        }

        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException(sprintf(
                'Invalid JSON response from Moodle WS %s: %s',
                $function,
                substr((string) $body, 0, 500),
            ));
        }

        if (isset($decoded['exception'])) {
            throw new \RuntimeException(sprintf(
                'Moodle WS error [%s] for %s: %s',
                $decoded['errorcode'] ?? 'unknown',
                $function,
                $decoded['message']   ?? '(no message)',
            ));
        }

        return $decoded;
    }
}
