<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Command\SetVolume;
use App\Playback\Domain\InvalidValue;
use App\Playback\Domain\VolumePercent;
use App\Shared\Application\CommandBus;
use App\Shared\UI\CommandBody;
use App\Shared\UI\InvalidCommand;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Set the volume of the device it plays on (`percent`, 0 to 100): 204, 400 invalid_command for any other number,
 * 409 volume_not_allowed when that device sets its own volume, or 409 no_active_device. One `player.volume` line when
 * it was set.
 */
#[Route('/api/commands/set-volume', name: 'set_volume', methods: ['POST'])]
final readonly class SetVolumeController
{
    public function __construct(private CommandBus $bus, private LoggerInterface $logger)
    {
    }

    public function __invoke(Request $request): Response
    {
        $percent = self::percent(CommandBody::of($request)->count('percent'));
        $this->bus->dispatch(new SetVolume($percent));
        $this->logger->info('player.volume', ['percent' => $percent]);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** VolumePercent says what a volume is; a number it refuses is a bad body, not a failure. */
    private static function percent(int $percent): int
    {
        try {
            return new VolumePercent($percent)->value;
        } catch (InvalidValue $invalid) {
            throw new InvalidCommand($invalid->getMessage(), previous: $invalid);
        }
    }
}
