<?php

namespace App\Exceptions;

use RuntimeException;

/** Expected upstream failures carry a safe message that the search screen can display. */
class RegistryException extends RuntimeException {}
