<?php
declare(strict_types=1);

function deepseek_api_key(): string
{
    if (defined('DEEPSEEK_API_KEY')) {
        return trim((string) DEEPSEEK_API_KEY);
    }
    $env = getenv('DEEPSEEK_API_KEY');
    return is_string($env) ? trim($env) : '';
}

function deepseek_configured(): bool
{
    return deepseek_api_key() !== '';
}

function deepseek_chat_completion(string $system, string $userPrompt, float $temperature = 0.4, int $maxTokens = 140, int $timeoutSec = 15): ?string
{
    $key = deepseek_api_key();
    if ($key === '' || !function_exists('curl_init')) {
        return null;
    }

    $base = defined('DEEPSEEK_API_BASE')
        ? rtrim((string) DEEPSEEK_API_BASE, '/')
        : 'https://api.deepseek.com';
    $model = defined('DEEPSEEK_MODEL') ? (string) DEEPSEEK_MODEL : 'deepseek-chat';

    $payload = json_encode([
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $userPrompt],
        ],
        'max_tokens' => max(40, min(800, $maxTokens)),
        'temperature' => max(0.0, min(1.5, $temperature)),
    ], JSON_UNESCAPED_UNICODE);

    if ($payload === false) {
        return null;
    }

    $ch = curl_init($base . '/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => max(5, min(45, $timeoutSec)),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $key,
        ],
    ]);
    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return null;
    }
    $content = $data['choices'][0]['message']['content'] ?? null;
    return is_string($content) ? $content : null;
}
