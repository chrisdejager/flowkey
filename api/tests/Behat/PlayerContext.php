<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Playback\Infrastructure\Fake\FakePlayer;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Behat\Behat\Context\Context;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * US7 against the fake player: the app only sends commands, so "plays in Spotify" is the command the fake player
 * received, and "a message to open Spotify" is the API's 409 no_active_device that the player bar turns into it.
 */
final class PlayerContext implements Context
{
    private int $status = 0;
    private string $error = '';

    public function __construct(private FakePlayer $player, private HttpKernelInterface $kernel)
    {
    }

    #[Given('Spotify is active on my laptop')]
    public function spotifyIsActive(): void
    {
        $this->player->setActiveDevice(true);
    }

    #[Given('there is no active Spotify device')]
    public function noActiveDevice(): void
    {
        $this->player->setActiveDevice(false);
    }

    #[When('I click play on ":title" in the source playlist')]
    #[When('I click play on ":title"')]
    public function iClickPlay(string $title): void
    {
        $response = $this->kernel->handle(Request::create('/api/commands/play', 'POST', content: json_encode(
            ['source' => 'fake', 'reference' => $title, 'positionMs' => 0],
            \JSON_THROW_ON_ERROR,
        )));
        $this->status = $response->getStatusCode();
        $body = json_decode((string) $response->getContent(), true);
        $this->error = \is_array($body) && \is_string($body['error'] ?? null) ? $body['error'] : '';
    }

    #[Then('":title" plays in Spotify on my laptop')]
    public function playsInSpotify(string $title): void
    {
        Assert::assertSame(204, $this->status, $title);
        Assert::assertSame(['play'], $this->player->commands());
    }

    #[Then('I see a message to open Spotify')]
    public function aMessageToOpenSpotify(): void
    {
        Assert::assertSame(409, $this->status);
        Assert::assertSame('no_active_device', $this->error);
    }

    #[Then('Spotify played nothing')]
    public function playedNothing(): void
    {
        Assert::assertSame([], $this->player->commands());
    }
}
