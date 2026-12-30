<?php

namespace App\Services\Ai;

/** Hasil satu panggilan chat. `content` tidak pernah ditulis ke log (DESIGN 7.7). */
final class AiResponse
{
    public function __construct(
        public readonly string $content,
        public readonly string $model,
        public readonly ?int $promptTokens,
        public readonly ?int $completionTokens,
        public readonly ?string $finishReason,
        public readonly int $durationMs,
        public readonly int $attempts = 1,
    ) {}

    public function totalTokens(): ?int
    {
        return $this->promptTokens === null && $this->completionTokens === null
            ? null : (int) $this->promptTokens + (int) $this->completionTokens;
    }
}
