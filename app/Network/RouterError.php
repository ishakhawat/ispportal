<?php

namespace App\Network;

use RuntimeException;

/**
 * A router could not be reached or refused a command. The message is shown to staff.
 */
class RouterError extends RuntimeException {}
