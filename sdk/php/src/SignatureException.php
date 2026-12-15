<?php

declare(strict_types=1);

namespace MinaPay;

/** A webhook whose MinaPay-Signature does not match, or that is too old. */
class SignatureException extends \RuntimeException {}
