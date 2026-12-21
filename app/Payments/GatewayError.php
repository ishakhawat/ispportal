<?php

namespace App\Payments;

use RuntimeException;

/** The gateway refused a request or could not be reached. The message is safe to show staff. */
class GatewayError extends RuntimeException {}
