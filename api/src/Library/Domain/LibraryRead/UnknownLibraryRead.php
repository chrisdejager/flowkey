<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

/** No library read with this id: its message outlived its row. */
final class UnknownLibraryRead extends \DomainException
{
    public function __construct(LibraryReadId $id)
    {
        parent::__construct(\sprintf('No library read %s.', $id->toString()));
    }
}
