<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Account\Application\Port\IdentityProvider;
use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\Application\Port\Profile;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\Tokens;
use App\Shared\Application\SourceBusy;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The DJ's login at Spotify: Authorization Code with PKCE, so Flowkey holds no client secret (spike). The redirect URI
 * must be registered in the app's dashboard, and only the accounts on its tester list get a profile: Spotify answers
 * 403 for anyone else in Development Mode.
 */
final readonly class SpotifyIdentityProvider implements IdentityProvider
{
    public const string SOURCE = 'spotify';
    private const string AUTHORIZE = 'https://accounts.spotify.com/authorize';
    /** Read the DJ's library, change their playlists, add to their Liked songs, play in their Spotify app (spike, Setup). */
    private const array SCOPES = ['playlist-read-private', 'playlist-read-collaborative', 'playlist-modify-private', 'playlist-modify-public',
        'user-library-read', 'user-library-modify', 'user-read-playback-state', 'user-modify-playback-state'];

    public function __construct(
        private HttpClientInterface $spotifyAccounts,
        private HttpClientInterface $spotifyApi,
        private SpotifyCallLog $log,
        private ClockInterface $clock,
        private string $clientId,
        private string $redirectUri,
    ) {
    }

    public function source(): string
    {
        return self::SOURCE;
    }

    public function authorizeUrl(string $state, string $codeChallenge): string
    {
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id' => $this->clientId,
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri,
            'code_challenge_method' => 'S256',
            'code_challenge' => $codeChallenge,
            'state' => $state,
            'scope' => implode(' ', self::SCOPES),
        ], '', '&', \PHP_QUERY_RFC3986);
    }

    public function exchange(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $codeVerifier): Tokens
    {
        try {
            return $this->tokens([
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->redirectUri,
                'client_id' => $this->clientId,
                'code_verifier' => $codeVerifier,
            ], null);
        } catch (SourceBusy|UnexpectedSpotifyAnswer|TransportExceptionInterface $e) {
            throw new LoginRefused('Spotify could not finish the login now.', previous: $e);
        }
    }

    /** A busy or unreachable Spotify is SourceBusy here, not a refusal: the DJ stays logged in, and the call is tried again. */
    public function refresh(RefreshToken $token): Tokens
    {
        try {
            return $this->tokens(['grant_type' => 'refresh_token', 'refresh_token' => $token->value, 'client_id' => $this->clientId], $token);
        } catch (TransportExceptionInterface $e) {
            throw new SourceBusy(1, 'Spotify\'s accounts service could not be reached for the refresh.', $e);
        }
    }

    public function profile(AccessToken $token): Profile
    {
        try {
            $startedAt = $this->log->start();
            $response = $this->spotifyApi->request('GET', 'me', ['auth_bearer' => $token->value]);
            $status = $this->log->answered('GET', $response, $startedAt);
            if (403 === $status) {
                throw new NotAllowedTester('Spotify gives no profile for an account that is not on the app\'s tester list.');
            }
            if (200 !== $status) {
                throw new LoginRefused(\sprintf('Spotify answered the profile with %d.', $status));
            }
            $me = SpotifyJson::decode($response->getContent());
            $id = SpotifyJson::string($me, 'id');

            return new Profile($id, SpotifyJson::optionalString($me, 'display_name') ?? $id);
        } catch (UnexpectedSpotifyAnswer|TransportExceptionInterface $e) {
            throw new LoginRefused('Spotify could not hand out their profile now.', previous: $e);
        }
    }

    /**
     * @param array<string, string> $form
     * @param RefreshToken|null     $current kept when Spotify sends no new refresh token
     *
     * @throws LoginRefused                when Spotify refuses the code or the refresh token
     * @throws SourceBusy                  when Spotify is rate limited or failing
     * @throws UnexpectedSpotifyAnswer     when the answer has no tokens
     * @throws TransportExceptionInterface when Spotify cannot be reached
     */
    private function tokens(#[\SensitiveParameter] array $form, ?RefreshToken $current): Tokens
    {
        $startedAt = $this->log->start();
        $response = $this->spotifyAccounts->request('POST', 'api/token', ['body' => $form]);
        $status = $this->log->answered('POST', $response, $startedAt);
        SpotifyBusy::check($status, $response, 'the '.$form['grant_type'], $this->clock->now());
        if (200 !== $status) {
            // invalid_grant: the code was used or expired, or the refresh token was revoked.
            throw new LoginRefused(\sprintf('Spotify refused the %s: %s.', $form['grant_type'], self::error($response) ?? $status));
        }
        $json = SpotifyJson::decode($response->getContent());
        $refresh = SpotifyJson::optionalString($json, 'refresh_token');

        return new Tokens(
            new AccessToken(SpotifyJson::string($json, 'access_token')),
            null === $refresh ? ($current ?? throw new UnexpectedSpotifyAnswer('Spotify sent no refresh token with the login.')) : new RefreshToken($refresh),
            $this->clock->now()->modify(\sprintf('+%d seconds', SpotifyJson::int($json, 'expires_in'))),
        );
    }

    /** The OAuth error code of a refusal (invalid_grant, …), when its body says one. */
    private static function error(ResponseInterface $response): ?string
    {
        try {
            return SpotifyJson::optionalString(SpotifyJson::decode($response->getContent(false)), 'error');
        } catch (UnexpectedSpotifyAnswer) {
            return null;
        }
    }
}
