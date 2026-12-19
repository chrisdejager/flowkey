<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * Our own interface, so the application layer doesn't depend on Messenger.
 */
interface CommandBus
{
    /**
     * Handles the command synchronously, or queues it when it is routed to a transport (only ReadLibrary, for the
     * worker). A command returns nothing; exceptions from the handler come through as-is.
     */
    public function dispatch(object $command): void;
}
