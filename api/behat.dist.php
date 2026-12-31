<?php

declare(strict_types=1);

// Behat: the few scenarios the DJ reads and confirms (AGENTS.md, Stack: Tests), in the spec's wording. One suite,
// through the Symfony kernel in-process (FriendsOfBehat SymfonyExtension), on the test database and the in-memory fake
// source.

use App\Tests\Behat\InsertContext;
use App\Tests\Behat\LabelFilterContext;
use App\Tests\Behat\BpmCorrectionContext;
use App\Tests\Behat\LabelsContext;
use App\Tests\Behat\LoginContext;
use App\Tests\Behat\PlayerContext;
use App\Tests\Behat\PlaylistsOfTrackContext;
use App\Tests\Behat\SyncContext;
use App\Tests\Behat\SuggestionsContext;
use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use FriendsOfBehat\SymfonyExtension\ServiceContainer\SymfonyExtension;

return new Config()->withProfile(
    new Profile('default')
        ->withSuite(new Suite('api')->withPaths('%paths.base%/features')->withContexts(LoginContext::class, SuggestionsContext::class, InsertContext::class, LabelsContext::class, LabelFilterContext::class, PlaylistsOfTrackContext::class, PlayerContext::class, SyncContext::class, BpmCorrectionContext::class))
        ->withExtension(new Extension(SymfonyExtension::class, [
            'bootstrap' => 'tests/bootstrap.php',
            'kernel' => ['class' => App\Kernel::class, 'environment' => 'test'],
        ])),
);
