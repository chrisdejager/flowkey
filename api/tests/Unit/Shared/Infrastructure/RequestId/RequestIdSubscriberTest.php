<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\RequestId;

use App\Shared\Infrastructure\RequestId\RequestIdSubscriber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** The header rules are pinned through the kernel in tests/Api/Shared/RequestIdTest; this covers the rest. */
final class RequestIdSubscriberTest extends TestCase
{
    #[Test]
    public function the_id_is_decided_before_the_router_and_anything_that_logs(): void
    {
        self::assertSame(
            [KernelEvents::REQUEST => ['onRequest', 256], KernelEvents::RESPONSE => 'onResponse'],
            RequestIdSubscriber::getSubscribedEvents(),
        );
    }

    #[Test]
    public function a_sub_request_keeps_what_it_has_and_its_response_gets_no_header(): void
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $request = Request::create('/api/playlists', server: ['HTTP_X_REQUEST_ID' => 'abc-123']);
        $subscriber = new RequestIdSubscriber();

        $subscriber->onRequest(new RequestEvent($kernel, $request, HttpKernelInterface::SUB_REQUEST));
        $request->attributes->set(RequestIdSubscriber::ATTRIBUTE, 'abc-123');
        $response = new Response();
        $subscriber->onResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::SUB_REQUEST, $response));

        self::assertFalse($response->headers->has(RequestIdSubscriber::HEADER));
    }

    #[Test]
    public function a_sub_request_is_not_given_an_id(): void
    {
        $request = Request::create('/api/playlists');

        new RequestIdSubscriber()->onRequest(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::SUB_REQUEST));

        self::assertFalse($request->attributes->has(RequestIdSubscriber::ATTRIBUTE));
    }

    #[Test]
    public function a_response_without_an_id_gets_no_header(): void
    {
        $response = new Response();

        new RequestIdSubscriber()->onResponse(new ResponseEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), HttpKernelInterface::MAIN_REQUEST, $response));

        self::assertFalse($response->headers->has(RequestIdSubscriber::HEADER));
    }
}
