<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Tests\Api\ApiTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The labels endpoints on the fixture sample: GET /api/labels and the create, link and unlink commands. */
final class LabelsTest extends ApiTestCase
{
    private const string FLOWING = '019ab0c0-2222-7000-8000-000000000001';
    private const string LYRISCH = '019ab0c0-2222-7000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->givenTheSample();
    }

    #[Test]
    public function the_dj_has_no_labels_at_first(): void
    {
        $this->client->request('GET', '/api/labels');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->json());
    }

    #[Test]
    public function create_answers_204_and_the_label_is_listed_without_playlists(): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => '  Flowing ']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame([['id' => self::FLOWING, 'name' => 'Flowing', 'playlists' => []]], $this->labels());
    }

    #[Test]
    public function create_is_idempotent_with_the_same_id(): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => 'Flowing']);
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => 'Flowing']);

        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->labels());
    }

    #[Test]
    public function taken_name_answers_409(): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => 'Flowing']);

        $this->command('create-label', ['labelId' => self::LYRISCH, 'name' => 'FLOWING']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('label_name_taken', $this->json()['error']);
        self::assertCount(1, $this->labels());
    }

    #[Test]
    #[DataProvider('badNames')]
    public function a_name_of_none_or_more_than_40_characters_answers_400(string $name): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => $name]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_label_name', $this->json()['error']);
        self::assertSame([], $this->labels());
    }

    /** @return iterable<string, array{string}> */
    public static function badNames(): iterable
    {
        yield 'only spaces' => ['   '];
        yield '41 characters' => [str_repeat('a', 41)];
    }

    #[Test]
    public function labels_come_in_the_order_the_dj_made_them_with_their_playlists_alphabetically(): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => 'Flowing']);
        $this->command('create-label', ['labelId' => self::LYRISCH, 'name' => 'Lyrisch']);
        $this->link(self::FLOWING, 'Flowing 2026');
        $this->link(self::FLOWING, 'Flowing 2025');

        self::assertSame([
            ['id' => self::FLOWING, 'name' => 'Flowing', 'playlists' => [
                ['id' => $this->playlistId('Flowing 2025'), 'name' => 'Flowing 2025'],
                ['id' => $this->playlistId('Flowing 2026'), 'name' => 'Flowing 2026'],
            ]],
            ['id' => self::LYRISCH, 'name' => 'Lyrisch', 'playlists' => []],
        ], $this->labels());
    }

    #[Test]
    public function link_twice_links_once_and_unlink_is_idempotent(): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => 'Flowing']);
        $this->link(self::FLOWING, 'Flowing 2025');
        $this->link(self::FLOWING, 'Flowing 2025');
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->labels()[0]['playlists']);

        $this->unlink(self::FLOWING, 'Flowing 2025');
        $this->unlink(self::FLOWING, 'Flowing 2025');

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->labels()[0]['playlists']);
    }

    #[Test]
    public function a_playlist_can_feed_two_labels(): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => 'Flowing']);
        $this->command('create-label', ['labelId' => self::LYRISCH, 'name' => 'Lyrisch']);

        $this->link(self::FLOWING, 'Flowing 2025');
        $this->link(self::LYRISCH, 'Flowing 2025');

        self::assertCount(1, $this->labels()[0]['playlists']);
        self::assertCount(1, $this->labels()[1]['playlists']);
    }

    #[Test]
    public function an_unknown_label_answers_404_unknown_label(): void
    {
        $this->link(self::FLOWING, 'Flowing 2025');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_label', $this->json()['error']);

        $this->unlink(self::FLOWING, 'Flowing 2025');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_label', $this->json()['error']);
    }

    #[Test]
    public function an_unknown_playlist_answers_404_unknown_playlist(): void
    {
        $this->command('create-label', ['labelId' => self::FLOWING, 'name' => 'Flowing']);

        $this->command('link-label-playlist', ['labelId' => self::FLOWING, 'playlistId' => '019ab0c0-1111-7000-8000-0000000000ff']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function malformedBodies(): iterable
    {
        yield 'create without a name' => ['create-label', '{"labelId": "019ab0c0-2222-7000-8000-000000000001"}'];
        yield 'create with an empty name' => ['create-label', '{"labelId": "019ab0c0-2222-7000-8000-000000000001", "name": ""}'];
        yield 'create with an id that is no uuid' => ['create-label', '{"labelId": "flowing", "name": "Flowing"}'];
        yield 'link without a playlist' => ['link-label-playlist', '{"labelId": "019ab0c0-2222-7000-8000-000000000001"}'];
        yield 'link with a playlist that is no uuid' => ['link-label-playlist', '{"labelId": "019ab0c0-2222-7000-8000-000000000001", "playlistId": "x"}'];
        yield 'unlink without a label' => ['unlink-label-playlist', '{"playlistId": "019ab0c0-1111-7000-8000-000000000001"}'];
        yield 'unlink with no JSON' => ['unlink-label-playlist', 'labelId='];
    }

    #[Test]
    #[DataProvider('malformedBodies')]
    public function a_malformed_body_answers_400_invalid_command(string $command, string $body): void
    {
        $this->client->request('POST', '/api/commands/'.$command, server: ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
    }

    #[Test]
    public function a_label_of_another_user_is_not_the_djs(): void
    {
        $connection = $this->service(Connection::class);
        TestUser::insert($connection, '019ab0c0-0000-7000-8000-0000000000ff', 'Other DJ');
        $connection->executeStatement("INSERT INTO label (id, user_id, name, sort_order) VALUES (:id, '019ab0c0-0000-7000-8000-0000000000ff', 'Flowing', 0)",
            ['id' => self::FLOWING]);

        self::assertSame([], $this->labels());
        $this->link(self::FLOWING, 'Flowing 2025');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_label', $this->json()['error']);
    }

    /** @param array<string, mixed> $body */
    private function command(string $name, array $body): void
    {
        $this->client->request('POST', '/api/commands/'.$name, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    private function link(string $label, string $playlist): void
    {
        $this->command('link-label-playlist', ['labelId' => $label, 'playlistId' => $this->playlistId($playlist)]);
    }

    private function unlink(string $label, string $playlist): void
    {
        $this->command('unlink-label-playlist', ['labelId' => $label, 'playlistId' => $this->playlistId($playlist)]);
    }

    /** @return list<array{id: string, name: string, playlists: list<array{id: string, name: string}>}> */
    private function labels(): array
    {
        $this->client->request('GET', '/api/labels');
        self::assertResponseIsSuccessful();
        /** @var list<array{id: string, name: string, playlists: list<array{id: string, name: string}>}> */
        return $this->json();
    }
}
