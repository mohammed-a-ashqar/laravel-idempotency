<?php

namespace Alashqar\Idempotency;

/**
 * The result of attempting to claim an idempotency key.
 */
enum Outcome: string
{
    /** The key was claimed for the first time; execute the request. */
    case FRESH = 'fresh';

    /** A request with this key is still being processed elsewhere. */
    case IN_PROGRESS = 'in_progress';

    /** The key has a stored response; replay it without re-executing. */
    case REPLAY = 'replay';

    /** The key was reused with a different request payload. */
    case MISMATCH = 'mismatch';
}
