<?php

namespace App\Services\Agents;

use RuntimeException;

/** The month (or part of it) was confirmed by another request at the same time. */
class AlreadyConfirmed extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('確定済みです。');
    }
}
