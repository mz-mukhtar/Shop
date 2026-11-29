<?php

namespace App\Exceptions;

use LogicException;

class MissingTenantContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('An authorized tenant context is required for this operation.');
    }
}
