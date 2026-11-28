<?php

namespace Pantono\Core\Security\Exception;

use Pantono\Authentication\Exception\AccessDeniedException;

class CsrfTokenMismatchException extends AccessDeniedException
{
    public function __construct()
    {
        parent::__construct('Invalid or missing CSRF token');
        $this->code = 403;
    }
}