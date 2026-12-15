<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\UI;

use App\Shared\UI\JsonOnlySubscriber;
use App\Shared\UI\UnsupportedMediaType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** What the kernel shows is pinned in tests/Api/Shared/JsonOnlyTest; this covers the order and the paths. */
final class JsonOnlySubscriberTest extends TestCase
{
    #[Test]
    public function it_checks_after_the_router_and_before_the_firewall_handles_a_logout(): void
    {
        self::assertSame([KernelEvents::REQUEST => ['onRequest', 16]], JsonOnlySubscriber::getSubscribedEvents());
    }

    #[Test]
    public function a_post_outside_the_api_is_not_its_business(): void
    {
        $this->check(Request::create('/elsewhere', 'POST', server: ['CONTENT_TYPE' => 'text/plain']));

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function it_names_the_content_type_it_refused(): void
    {
        $this->expectException(UnsupportedMediaType::class);
        $this->expectExceptionMessage('A POST to the API takes application/json, got "text/plain".');

        $this->check(Request::create('/api/commands/pause', 'POST', server: ['CONTENT_TYPE' => 'text/plain']));
    }

    #[Test]
    public function json_passes(): void
    {
        $this->check(Request::create('/api/commands/pause', 'POST', server: ['CONTENT_TYPE' => 'application/json']));

        $this->expectNotToPerformAssertions();
    }

    private function check(Request $request): void
    {
        (new JsonOnlySubscriber())->onRequest(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
    }
}
