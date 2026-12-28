<?php

namespace Rapidez\Core\Exceptions;

use Illuminate\Support\Facades\Log;

class SsrBusyException extends SsrUnavailableException
{
    public function report(): bool
    {
        parent::report();
        Log::warning($this->getMessage());

        return true;
    }
}
