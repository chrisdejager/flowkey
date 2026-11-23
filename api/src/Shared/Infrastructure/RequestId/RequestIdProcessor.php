<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\RequestId;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Adds the request id (set by RequestIdSubscriber) to every log record as extra.request_id.
 * On the console there is no request, so the field is absent there.
 */
#[AsMonologProcessor]
final readonly class RequestIdProcessor implements ProcessorInterface
{
    public function __construct(private RequestStack $requests)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $id = $this->requests->getMainRequest()?->attributes->get(RequestIdSubscriber::ATTRIBUTE);

        if (!\is_string($id)) {
            return $record;
        }

        return $record->with(extra: [...$record->extra, 'request_id' => $id]);
    }
}
