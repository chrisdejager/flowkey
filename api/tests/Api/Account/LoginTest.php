<?php

declare(strict_types=1);

namespace App\Tests\Api\Account;

use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\Worker;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/auth/login, GET /api/auth/callback and POST /api/auth/logout, on the fake identity provider. */
final class LoginTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->logOut();
        $this->client->disableReboot();
    }

    #[Test]
    public function login_sends_the_dj_to_the_source_with_a_state_and_a_pkce_challenge(): void
    {
        $this->client->request('GET', '/api/auth/login');

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('/api/auth/callback?code=fake%3Afake-dj&state=', $location);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $this->stateOf($location), '32 random bytes, base64url');
    }

    #[Test]
    public function every_login_gets_its_own_state(): void
    {
        $this->client->request('GET', '/api/auth/login');
        $first = $this->stateOf((string) $this->client->getResponse()->headers->get('Location'));
        $this->client->request('GET', '/api/auth/login');

        self::assertNotSame($first, $this->stateOf((string) $this->client->getResponse()->headers->get('Location')));
    }

    #[Test]
    public function the_first_login_makes_the_djs_user_keeps_the_djs_logged_in_and_queues_the_read_of_the_djs_library(): void
    {
        $this->logInThroughTheSource();

        self::assertResponseRedirects('/');
        self::assertNotNull($this->client->getCookieJar()->get('REMEMBERME'), 'logged in until the DJ logs out');
        $connection = $this->service(Connection::class);
        self::assertSame([['display_name' => 'Test DJ', 'source' => 'fake', 'external_id' => 'fake-dj']], $connection->fetchAllAssociative(
            'SELECT u.display_name, a.source, a.external_id FROM app_user u JOIN source_account a ON a.user_id = u.id'));
        self::assertSame([['trigger' => 'first_login', 'state' => 'queued']], $connection->fetchAllAssociative('SELECT trigger, state FROM sync_run'));
        self::assertSame(1, Worker::queued(static::getContainer()));

        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame('Test DJ', $this->json()['name']);
    }

    #[Test]
    public function a_second_login_is_the_same_user_and_reads_nothing_once_the_djs_library_was_read(): void
    {
        $this->logInThroughTheSource();
        Worker::run(static::getContainer());
        $this->client->jsonRequest('POST', '/api/auth/logout');

        $this->logInThroughTheSource();

        self::assertResponseRedirects('/');
        $connection = $this->service(Connection::class);
        self::assertSame(1, $connection->fetchOne('SELECT count(*) FROM source_account'));
        self::assertSame(['done'], $connection->fetchFirstColumn('SELECT state FROM sync_run'));
        self::assertSame(0, Worker::queued(static::getContainer()));
    }

    #[Test]
    public function when_the_source_no_longer_accepts_the_djs_login_the_dj_logs_in_again_reads_again_and_keeps_the_djs_labels(): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('set', 'The set', true, 'snap-1', FakeSource::items(['t1']))], [FakeSource::track('t1')], [],
        ));
        $this->logInThroughTheSource();
        Worker::run(static::getContainer());
        $this->client->jsonRequest('POST', '/api/commands/create-label', ['labelId' => '019ab0c0-2222-7000-8000-000000000001', 'name' => 'Flowing']);
        self::assertResponseStatusCodeSame(204);
        $set = $this->service(Connection::class)->fetchOne("SELECT id FROM playlist WHERE name = 'The set'");

        // The DJ removed Flowkey's access in their Spotify account: a request that asks the source goes to the login screen ...
        $this->service(FakeMusicSource::class)->refuseLoginNext();
        $this->client->jsonRequest('POST', '/api/commands/refresh-source-playlist', ['playlistId' => $set]);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('not_logged_in', $this->json()['error']);
        // ... and a read the source stops ends as login_required.
        $this->client->jsonRequest('POST', '/api/commands/refresh-index');
        $this->service(FakeMusicSource::class)->refuseLoginNext();
        Worker::run(static::getContainer());
        $this->client->request('GET', '/api/sync');
        self::assertSame(['failed', 'login_required'], [$this->json()['state'], $this->json()['error']]);

        $this->logInThroughTheSource();

        self::assertResponseRedirects('/');
        self::assertSame(1, Worker::queued(static::getContainer()), 'the next login reads again');
        Worker::run(static::getContainer());
        $this->client->request('GET', '/api/sync');
        self::assertSame('done', $this->json()['state']);
        self::assertSame(['first_login', 'refresh', 'refresh'], $this->service(Connection::class)->fetchFirstColumn('SELECT trigger FROM sync_run ORDER BY queued_at, id'));
        $this->client->request('GET', '/api/labels');
        self::assertSame(['Flowing'], array_column($this->json(), 'name'));
    }

    #[Test]
    public function tokens_sealed_with_a_key_that_is_gone_do_not_stop_the_djs_logging_in_again(): void
    {
        $this->logInThroughTheSource();
        $connection = $this->service(Connection::class);
        $user = $connection->fetchOne('SELECT user_id FROM source_account');
        // Sealed with the key id "gone", which the configured keys do not hold (a key rotated out, or lost).
        $connection->executeStatement("UPDATE source_account SET access_token = '\\x04676f6e65', refresh_token = '\\x04676f6e65'");
        $this->client->jsonRequest('POST', '/api/auth/logout');

        $this->logInThroughTheSource();

        self::assertResponseRedirects('/');
        self::assertSame([$user], $connection->fetchFirstColumn('SELECT user_id FROM source_account'), 'the same user, with their labels');
        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function a_login_while_the_first_read_is_on_its_way_queues_no_second_one(): void
    {
        $this->logInThroughTheSource();
        $this->logInThroughTheSource();

        self::assertSame(['queued'], $this->service(Connection::class)->fetchFirstColumn('SELECT state FROM sync_run'));
    }

    #[Test]
    public function the_remember_me_cookie_logs_the_dj_in_without_a_session(): void
    {
        $this->logInThroughTheSource();
        self::assertNotNull($this->client->getCookieJar()->get('MOCKSESSID'));
        $this->client->getCookieJar()->expire('MOCKSESSID');

        $this->client->request('GET', '/api/me');

        self::assertResponseIsSuccessful();
        self::assertSame('Test DJ', $this->json()['name']);
    }

    #[Test]
    public function a_callback_with_another_state_is_refused(): void
    {
        $this->client->request('GET', '/api/auth/login');
        $this->client->request('GET', '/api/auth/callback?code=fake%3Afake-dj&state=forged');

        self::assertResponseRedirects('/login?error=login_failed');
        $this->assertNobodyLoggedIn();
    }

    #[Test]
    public function a_callback_without_a_login_is_refused(): void
    {
        $this->client->request('GET', '/api/auth/callback?code=fake%3Afake-dj&state=anything');

        self::assertResponseRedirects('/login?error=login_failed');
        $this->assertNobodyLoggedIn();
    }

    #[Test]
    public function a_state_is_used_once(): void
    {
        $this->client->request('GET', '/api/auth/login');
        $callback = (string) $this->client->getResponse()->headers->get('Location');
        $this->client->request('GET', $callback);
        $this->client->jsonRequest('POST', '/api/auth/logout');

        $this->client->request('GET', $callback);

        self::assertResponseRedirects('/login?error=login_failed');
    }

    #[Test]
    public function a_callback_without_a_code_is_refused(): void
    {
        $this->client->request('GET', '/api/auth/login');
        $state = $this->stateOf((string) $this->client->getResponse()->headers->get('Location'));
        $this->client->request('GET', '/api/auth/callback?error=access_denied&state='.$state);

        self::assertResponseRedirects('/login?error=login_failed');
        $this->assertNobodyLoggedIn();
    }

    #[Test]
    public function a_code_the_source_refuses_is_a_failed_login(): void
    {
        $this->logInThroughTheSource('expired-code');

        self::assertResponseRedirects('/login?error=login_failed');
        $this->assertNobodyLoggedIn();
    }

    #[Test]
    public function an_account_that_is_no_tester_is_refused_as_not_allowed(): void
    {
        $this->logInThroughTheSource('fake:'.FakeIdentityProvider::NOT_A_TESTER);

        self::assertResponseRedirects('/login?error=not_allowed');
        $this->assertNobodyLoggedIn();
    }

    #[Test]
    public function logout_ends_the_session_and_the_remember_me_cookie(): void
    {
        $this->logInThroughTheSource();

        $this->client->jsonRequest('POST', '/api/auth/logout');

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->client->getCookieJar()->get('REMEMBERME'));
        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
        self::assertSame(1, $this->service(Connection::class)->fetchOne('SELECT count(*) FROM source_account'), 'their account stays');
    }

    #[Test]
    public function a_remember_me_cookie_copied_before_the_logout_no_longer_logs_the_dj_in(): void
    {
        $this->logInThroughTheSource();
        $copy = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($copy);

        $this->client->jsonRequest('POST', '/api/auth/logout');
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($copy);
        $this->client->request('GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
        self::assertNotNull($this->service(Connection::class)->fetchOne("SELECT logged_out_at FROM app_user WHERE display_name = 'Test DJ'"));
    }

    #[Test]
    public function a_logout_ends_the_djs_session_on_another_device_too(): void
    {
        $this->logInThroughTheSource();
        $laptop = $this->client->getCookieJar()->get('MOCKSESSID');
        self::assertNotNull($laptop);
        $this->client->getCookieJar()->clear();
        $this->logInThroughTheSource();

        $this->client->jsonRequest('POST', '/api/auth/logout');
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($laptop);
        $this->client->request('GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function a_logout_leaves_another_user_logged_in(): void
    {
        $this->logInThroughTheSource();
        $other = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertNotNull($other);
        $this->client->getCookieJar()->clear();
        $this->logInThroughTheSource('fake:second-dj');

        $this->client->jsonRequest('POST', '/api/auth/logout');
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($other);
        $this->client->request('GET', '/api/me');

        self::assertResponseIsSuccessful();
        self::assertSame('Test DJ', $this->json()['name']);
    }

    #[Test]
    public function logout_is_a_post(): void
    {
        $this->logInThroughTheSource();

        $this->client->request('GET', '/api/auth/logout');

        self::assertResponseStatusCodeSame(405);
        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
    }

    /** The login, and the callback the source sends the DJ back to: with the code the fake hands out, or another. */
    private function logInThroughTheSource(?string $code = null): void
    {
        $this->client->request('GET', '/api/auth/login');
        $callback = (string) $this->client->getResponse()->headers->get('Location');
        if (null !== $code) {
            $callback = '/api/auth/callback?'.http_build_query(['code' => $code, 'state' => $this->stateOf($callback)]);
        }
        $this->client->request('GET', $callback);
    }

    private function stateOf(string $location): string
    {
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertIsString($query['state'] ?? null);

        return $query['state'];
    }

    private function assertNobodyLoggedIn(): void
    {
        $this->client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, $this->service(Connection::class)->fetchOne('SELECT count(*) FROM source_account'));
    }
}
