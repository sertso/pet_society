<?php

namespace App\Exceptions;

use RuntimeException;

/** A request the game rules refuse (not enough gold, no food, wrong visit...). Rendered as 422. */
class GameRuleException extends RuntimeException
{
    public function __construct(public readonly string $codeName, string $message = '')
    {
        parent::__construct($message ?: $codeName);
    }
}
