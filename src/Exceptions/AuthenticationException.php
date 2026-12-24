<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Exceptions;

use Braunson\FatSecret\FatSecretException;

/**
 * The OAuth 2.0 token request failed.
 */
class AuthenticationException extends FatSecretException
{
    /**
     * @param  int|null  $status  The HTTP status of the response, if there was a response
     */
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
