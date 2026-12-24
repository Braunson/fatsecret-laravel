<?php

declare(strict_types=1);

namespace Braunson\FatSecret;

use Exception;

/**
 * The base class of the exceptions for API, authentication, configuration and transport errors.
 *
 * Arguments that are not valid throw \InvalidArgumentException or \TypeError.
 */
class FatSecretException extends Exception
{
    //
}
