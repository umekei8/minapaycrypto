<?php

namespace App\Services\Chain;

use RuntimeException;

/** The chain data source could not be used (no key, outage, bad answer). The payment is retried later. */
class ChainUnavailable extends RuntimeException {}
