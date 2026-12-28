<?php

namespace Rapidez\Core\Exceptions;

use Exception;

class SsrUnavailableException extends Exception
{
    public function report(): bool
    {
        request()->attributes->set('rapidez-ssr-failed', true);

        return false;
    }
}
