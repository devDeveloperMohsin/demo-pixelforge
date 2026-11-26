<?php

namespace App\Services\Pixelforge\Exceptions;

/**
 * The API key is missing, malformed or revoked (`401 invalid_api_key`).
 * Retrying won't help until the key is fixed.
 */
class AuthenticationException extends PixelforgeException {}
