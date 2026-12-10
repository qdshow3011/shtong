<?php

namespace App\Services\Ai;

use Exception;

class AiQuotaException extends Exception
{
    public function __construct(string $message, public int $status = 402, public string $errorCode = 'insufficient_quota')
    {
        parent::__construct($message);
    }
}
