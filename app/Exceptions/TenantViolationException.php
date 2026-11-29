<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Thrown when code tries to create a record without an owner, change a
 * record's owner, or link records that belong to different users.
 * Extends AuthorizationException so it renders as HTTP 403.
 */
class TenantViolationException extends AuthorizationException {}
