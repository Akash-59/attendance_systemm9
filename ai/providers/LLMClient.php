<?php
/**
 * LLMClient
 * ------------------------------------------------------------------
 * Thin wrapper around an Anthropic-Messages-API-compatible endpoint.
 * Used ONLY for natural-language generation (phrasing smart reports,
 * chatbot free-text answers, recommendation wording) — never for the
 * numeric predictions themselves, so results stay auditable even when
 * an LLM is in the loop.
 *
 * If LLM_API_KEY is empty, complete() returns null and every caller
 * in this codebase is written to fall back to its template-based
 * text generator, so the system works fully offline out of the box.
 */
class LLMClient {

    public static function isEnabled(): bool {
        return AI_PROVIDER === 'llm' && LLM_API_KEY !== '';
    }

    /**
     * @param string $systemPrompt Instructions for the model
     * @param string $userPrompt   The actual content/question
     * @return string|null         Model's text reply, or null on failure/disabled
     */
    public static function complete(string $systemPrompt, string $userPrompt): ?string {
        if (!self::isEnabled()) {
            return null;
        }

        $payload = [
            'model' => LLM_MODEL,
            'max_tokens' => LLM_MAX_TOKENS,
            'system' => $systemPrompt,
            'messages' => [
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];

        $ch = curl_init(LLM_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . LLM_API_KEY,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err || !$response) {
            error_log('LLMClient error: ' . $err);
            return null;
        }

        $data = json_decode($response, true);
        if (!isset($data['content']) || !is_array($data['content'])) {
            error_log('LLMClient unexpected response: ' . $response);
            return null;
        }

        $text = '';
        foreach ($data['content'] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'];
            }
        }
        return $text !== '' ? $text : null;
    }
}
