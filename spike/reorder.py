"""Throwaway spike (docs/plans/ui-refresh/02-architecture.md, External): what a move does to added_at and transitions.

It only ever changes the playlist it makes itself, "Flowkey spike: reorder". Standard library only.
  python3 spike/reorder.py login-url <client-id>     open the URL, log in; the browser lands on a page that does not load
  python3 spike/reorder.py exchange '<that address>'
  python3 spike/reorder.py create                    then make custom transitions 1-2, 3-4 and 5-6 in the Spotify app
  python3 spike/reorder.py move                      track 4 to the front: look which transitions are left
  python3 spike/reorder.py back                      and back to its place: look again
"""
import base64, hashlib, json, os, secrets, sys, urllib.error, urllib.parse, urllib.request

STATE = os.path.expanduser('~/.flowkey-spike.json')  # outside the repo: it holds a token
REDIRECT = 'http://127.0.0.1:8888/callback'
SCOPES = 'playlist-read-private playlist-modify-private playlist-modify-public user-library-read'  # both modify scopes, as Flowkey


def load():
    with open(STATE) as file:
        return json.load(file)


def save(state):
    with os.fdopen(os.open(STATE, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600), 'w') as file:
        json.dump(state, file)


def request(method, url, body=None, headers=None):
    try:
        with urllib.request.urlopen(urllib.request.Request(url, body, headers or {}, method=method), timeout=20) as answer:
            return json.load(answer)
    except urllib.error.HTTPError as error:
        sys.exit(f'{method} {url.split("?")[0]}: {error.code} {error.read().decode()[:300]}')


def api(method, path, body=None):
    headers = {'Authorization': 'Bearer ' + load()['token'], 'Content-Type': 'application/json'}
    return request(method, 'https://api.spotify.com/v1/' + path, None if body is None else json.dumps(body).encode(), headers)


def items():
    entries = api('GET', f'playlists/{load()["playlist"]}/items?limit=50')['items']
    return [(entry['item']['id'], entry['added_at']) for entry in entries]


def show(label):
    order = load()['order']
    now = items()
    print(label, ' '.join(str(order.index(track) + 1) for track, _ in now))
    return now


def move(start, before):
    old = show('before:')
    # Never send "uris" here: this call would then replace the whole playlist.
    api('PUT', f'playlists/{load()["playlist"]}/items', {'range_start': start, 'insert_before': before, 'range_length': 1})
    new = show('after: ')
    print('added_at kept:', dict(old) == dict(new))


def main(command, *arguments):
    if command == 'login-url':
        verifier = secrets.token_urlsafe(64)
        challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b'=').decode()
        kept = load() if os.path.exists(STATE) else {}  # a new login goes on with the same playlist
        save({**kept, 'client': arguments[0], 'verifier': verifier})
        print('https://accounts.spotify.com/authorize?' + urllib.parse.urlencode({
            'client_id': arguments[0], 'response_type': 'code', 'redirect_uri': REDIRECT, 'scope': SCOPES,
            'code_challenge_method': 'S256', 'code_challenge': challenge}))
    elif command == 'exchange':
        state = load()
        code = urllib.parse.parse_qs(urllib.parse.urlparse(arguments[0]).query)['code'][0]
        answer = request('POST', 'https://accounts.spotify.com/api/token', urllib.parse.urlencode({
            'grant_type': 'authorization_code', 'code': code, 'redirect_uri': REDIRECT, 'client_id': state['client'],
            'code_verifier': state['verifier']}).encode(), {'Content-Type': 'application/x-www-form-urlencoded'})
        save({**state, 'token': answer['access_token']})
        print('Logged in, for an hour.')
    elif command == 'create':
        if 'playlist' in load():
            sys.exit('There is one already.')
        tracks = list(dict.fromkeys(entry['track']['id'] for entry in api('GET', 'me/tracks?limit=20')['items']))[:6]
        made = api('POST', 'me/playlists', {'name': 'Flowkey spike: reorder', 'public': False})
        save({**load(), 'playlist': made['id'], 'order': tracks})
        print('snapshot in the answer:', 'snapshot_id' in made, '| readable at once, empty:', items() == [])
        api('POST', f'playlists/{made["id"]}/items', {'uris': ['spotify:track:' + track for track in tracks], 'position': 0})
        show('made:  ')
    elif command == 'move':
        move(3, 0)
    elif command == 'back':
        move(0, 4)
    else:
        sys.exit(__doc__)


if __name__ == '__main__':
    main(*(sys.argv[1:] or ['help']))
