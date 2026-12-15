<?php

declare(strict_types=1);

namespace App\Modules\Mail\Support;

use RuntimeException;

/** Google no longer accepts a mailbox's refresh key (`invalid_grant`). */
final class GoogleRefused extends RuntimeException {}
