<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** Where the instance's key/BPM lookup is: one for everyone, as key and BPM belong to the recording. */
final readonly class LookupStatusView
{
    /**
     * @param 'idle'|'looking_up'|'waiting' $state     idle also when it has stalled: the next read starts it again
     * @param string|null                  $resumesAt ISO 8601 in UTC: when a waiting lookup goes on; null in every other state
     */
    public function __construct(public string $state, public ?string $resumesAt)
    {
    }
}
