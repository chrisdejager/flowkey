<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Our own interface, so the application layer doesn't depend on Messenger.
 */
interface CommandBus
{
    /**
     * Handles the command synchronously, or queues it when it is routed to a transport (ReadLibrary and
     * LookUpAudioFeatures, for the worker). A command returns nothing; exceptions from the handler come through as-is.
     */
    public function dispatch(object $command): void;

    /**
     * Queues the command for its transport, to be handled no sooner than $seconds from now (the next step of a
     * library read or key/BPM lookup that waits for its source). A delay already past is none.
     */
    public function dispatchAfter(object $command, int $seconds): void;
}
