<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Ai;

/**
 * The AI service behind one interface (decision of the lead in T-166): the provider is replaced without changing
 * the rules of the sections. One call is one HTTP request without retries, tools or streaming; every outcome of the
 * request, network failures included, is returned as an exchange, not thrown.
 */
interface AiTextClient
{
    /**
     * @param float $timeoutSeconds the whole request, the answer included
     */
    public function send(AiSettings $settings, AiPrompt $prompt, float $timeoutSeconds): AiExchange;
}
