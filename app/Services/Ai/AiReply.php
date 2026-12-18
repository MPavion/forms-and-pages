<?php

namespace App\Services\Ai;

/** What one AI call gave back, and what it used. */
class AiReply
{
    public int $costMicroUsd = 0;

    public function __construct(
        public array $data,
        public string $provider,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
