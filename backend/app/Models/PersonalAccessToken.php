<?php

declare(strict_types=1);

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Sanctum stamps last_used_at on every request, and the staff boards poll all
 * day: a database write per request that stalls the whole screen whenever the
 * disk is slow. "Used in the last few minutes" is precise enough.
 */
class PersonalAccessToken extends SanctumToken
{
    private const TOUCH_EVERY_MINUTES = 5;

    public function save(array $options = []): bool
    {
        if ($this->exists && $this->onlyRefreshesRecentUse()) {
            $this->syncOriginalAttribute('last_used_at');

            return true;
        }

        return parent::save($options);
    }

    private function onlyRefreshesRecentUse(): bool
    {
        $previous = $this->getOriginal('last_used_at');

        return array_keys($this->getDirty()) === ['last_used_at']
            && $previous !== null
            && $this->last_used_at !== null
            && $previous->gt(now()->subMinutes(self::TOUCH_EVERY_MINUTES));
    }
}
