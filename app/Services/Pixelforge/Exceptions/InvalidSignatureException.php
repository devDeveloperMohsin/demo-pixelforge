<?php

namespace App\Services\Pixelforge\Exceptions;

/**
 * A webhook request whose `Pixelforge-Signature` is missing, malformed,
 * doesn't match the body, or is too old (possible replay).
 */
class InvalidSignatureException extends PixelforgeException {}
