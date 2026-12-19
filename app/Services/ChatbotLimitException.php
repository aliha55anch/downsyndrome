<?php

namespace App\Services;

class ChatbotLimitException extends \RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        $wait = $retryAfter >= 3600 ? (int) ceil($retryAfter / 3600).' hour(s)' : max(1, (int) ceil($retryAfter / 60)).' minute(s)';
        parent::__construct('You have reached the chat limit for now. Please try again in '.$wait.'. You can still browse Little Steps’ doctors, activities and lessons.');
    }
}
