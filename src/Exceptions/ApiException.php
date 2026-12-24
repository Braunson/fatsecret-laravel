<?php

declare(strict_types=1);

namespace Braunson\FatSecret\Exceptions;

use Braunson\FatSecret\FatSecretException;

/**
 * FatSecret returned an error. The exception code is the FatSecret error code.
 */
class ApiException extends FatSecretException
{
    //
}
