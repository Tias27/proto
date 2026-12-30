<?php

namespace App\Services\Ai;

/** DESIGN 7.2: klien chat yang dapat diganti tanpa mengubah pemanggil (NFR-08). */
interface AiChatClient
{
    /**
     * @param  array<int, array{role: string, content: mixed}>  $messages
     * @param  array{json_mode?: bool, max_tokens?: int, temperature?: float, timeout?: int, retries?: int}  $options
     */
    public function complete(array $messages, array $options = []): AiResponse;

    public function modelName(): string;
}
