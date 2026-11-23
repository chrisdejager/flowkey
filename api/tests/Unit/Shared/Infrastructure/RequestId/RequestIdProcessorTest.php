<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\RequestId;

use App\Shared\Infrastructure\RequestId\RequestIdProcessor;
use App\Shared\Infrastructure\RequestId\RequestIdSubscriber;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class RequestIdProcessorTest extends TestCase
{
    #[Test]
    public function the_request_id_is_added_next_to_the_existing_extra_fields(): void
    {
        $request = new Request();
        $request->attributes->set(RequestIdSubscriber::ATTRIBUTE, 'abc-123');

        $record = $this->process(new RequestStack([$request]));

        self::assertSame(['command' => 'RefreshIndex', 'request_id' => 'abc-123'], $record->extra);
    }

    #[Test]
    public function the_main_request_decides_not_a_sub_request(): void
    {
        $main = new Request();
        $main->attributes->set(RequestIdSubscriber::ATTRIBUTE, 'main-1');

        $record = $this->process(new RequestStack([$main, new Request()]));

        self::assertSame('main-1', $record->extra['request_id']);
    }

    #[Test]
    public function without_a_request_the_record_is_unchanged(): void
    {
        $record = $this->process(new RequestStack());

        self::assertSame(['command' => 'RefreshIndex'], $record->extra);
    }

    #[Test]
    public function a_request_without_an_id_leaves_the_record_unchanged(): void
    {
        $record = $this->process(new RequestStack([new Request()]));

        self::assertSame(['command' => 'RefreshIndex'], $record->extra);
    }

    private function process(RequestStack $requests): LogRecord
    {
        $record = new LogRecord(new \DateTimeImmutable(), 'app', Level::Info, 'command handled', extra: ['command' => 'RefreshIndex']);

        return (new RequestIdProcessor($requests))($record);
    }
}
