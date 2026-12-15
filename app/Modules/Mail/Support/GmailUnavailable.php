<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use RuntimeException;

/** Gmail could not do it. The message is written for the person who clicked. */
final class GmailUnavailable extends RuntimeException {}
