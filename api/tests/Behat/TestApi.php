<?php

declare(strict_types=1);

namespace App\Tests\Behat;

use App\Account\UI\Security\SecurityUser;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Tests\Support\TestUser;
use App\Tests\Support\Worker;
use Psr\Container\ContainerInterface;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\TestBrowserToken;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The API as the logged-in test user's browser reaches it: every request carries the DJ's session cookie, as
 * KernelBrowser::loginUser() makes it for the PHPUnit API tests. And the DJ's library read in the foreground, as the
 * worker would read it after a "Refresh".
 */
final class TestApi
{
    private ?string $session = null;
    private string $sessionName = '';

    public function __construct(
        private readonly HttpKernelInterface $kernel,
        private readonly SessionFactoryInterface $sessions,
        private readonly Connection $connection,
        private readonly PlaylistIndexSync $sync,
        private readonly ContainerInterface $container,
    ) {
    }

    public function handle(Request $request): Response
    {
        $this->session ??= $this->logIn();
        $request->cookies->set($this->sessionName, $this->session);

        return $this->kernel->handle($request);
    }

    /** Reads the fake source into the DJ's index, as a library read does, and looks up key and BPM after it. */
    public function readLibrary(): void
    {
        $this->sync->syncAll(TestUser::id());
        Worker::run($this->container);
    }

    private function logIn(): string
    {
        TestUser::insert($this->connection);
        $user = new SecurityUser(TestUser::id(), TestUser::NAME);
        $session = $this->sessions->createSession();
        $session->set('_security_api', serialize(new TestBrowserToken($user->getRoles(), $user, 'api')));
        $session->save();
        $this->sessionName = $session->getName();

        return $session->getId();
    }
}
