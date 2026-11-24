<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\CurrentUser;
use App\Library\Domain\Label\InvalidLabelName;
use App\Library\Domain\Label\Label;
use App\Library\Domain\Label\LabelName;
use App\Library\Domain\Label\LabelNameTaken;
use App\Library\Domain\Label\LabelRepository;
use App\Library\Domain\LabelId;

final readonly class CreateLabelHandler
{
    public function __construct(private CurrentUser $user, private LabelRepository $labels)
    {
    }

    /** @throws LabelNameTaken|InvalidLabelName */
    public function __invoke(CreateLabel $command): void
    {
        $user = $this->user->id();
        $id = LabelId::fromString($command->labelId);
        if (null !== $this->labels->find($user, $id)) {
            return; // the same create again: it is there
        }
        $name = new LabelName($command->name);
        if ($this->labels->nameTaken($user, $name, $id)) {
            throw new LabelNameTaken($name);
        }

        $this->labels->save(Label::create($id, $user, $name, $this->labels->nextSortOrder($user)));
    }
}
