<?php

namespace App\Policies;

/**
 * Activity logs are read-only for their owner and immutable for everyone.
 */
class ActivityLogPolicy extends SubscriptionPolicy {}
