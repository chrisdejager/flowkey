<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Query\GetDevicesHandler;
use App\Playback\Domain\Device;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The DJ's devices, asked when the DJ opens the device menu: a list of DeviceView, empty when no Spotify app is open.
 * One `player.devices` line per question.
 */
#[Route('/api/player/devices', name: 'player_devices', methods: ['GET'])]
final readonly class GetDevicesController
{
    public function __construct(private GetDevicesHandler $devices, private LoggerInterface $logger)
    {
    }

    public function __invoke(): JsonResponse
    {
        $devices = ($this->devices)();
        $this->logger->info('player.devices', [
            'count' => \count($devices),
            'taking_commands' => \count(array_filter($devices, static fn (Device $device): bool => $device->takesCommands)),
            'active_kind' => array_find($devices, static fn (Device $device): bool => $device->active)?->kind->value,
        ]);

        return new JsonResponse(array_map(DeviceView::of(...), $devices));
    }
}
