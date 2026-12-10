#!/usr/bin/env python3
"""Spike helpers against the real Spotify Web API (slice 11, throwaway).

Login is Authorization Code with PKCE: only the client id is needed, never the client secret.
Local state (client id, PKCE verifier, tokens) lives in spike/.state/ and is never committed.
Output stays to statuses, counts and timings: no titles, no ids of her music.

    python3 spike/spotify.py login-url <client-id>   # prints the URL to open in a browser
    python3 spike/spotify.py exchange '<redirected URL>'
    python3 spike/spotify.py whoami                    # account type and granted scopes
"""

import base64
import hashlib
import json
import secrets
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

STATE_DIR = Path(__file__).resolve().parent / ".state"
REDIRECT_URI = "http://127.0.0.1:8888/callback"
SCOPES = " ".join([
    "playlist-read-private",
    "playlist-read-collaborative",
    "playlist-modify-private",
    "playlist-modify-public",
    "user-library-read",
    "user-read-playback-state",
    "user-modify-playback-state",
])
ACCOUNTS = "https://accounts.spotify.com"
API = "https://api.spotify.com/v1"


def _load(name):
    path = STATE_DIR / name
    return json.loads(path.read_text()) if path.exists() else None


def _save(name, data):
    STATE_DIR.mkdir(exist_ok=True)
    path = STATE_DIR / name
    path.write_text(json.dumps(data, indent=2))
    path.chmod(0o600)


def _post_form(url, fields):
    body = urllib.parse.urlencode(fields).encode()
    req = urllib.request.Request(url, data=body, headers={"Content-Type": "application/x-www-form-urlencoded"})
    with urllib.request.urlopen(req, timeout=30) as resp:
        return json.loads(resp.read())


def _store_tokens(client_id, answer):
    old = _load("tokens.json") or {}
    _save("tokens.json", {
        "client_id": client_id,
        "access_token": answer["access_token"],
        "refresh_token": answer.get("refresh_token", old.get("refresh_token")),
        "expires_at": time.time() + answer["expires_in"] - 60,
        "scope": answer.get("scope", old.get("scope", "")),
    })


def access_token():
    tokens = _load("tokens.json")
    if tokens is None:
        sys.exit("No tokens yet: run login-url and exchange first.")
    if time.time() >= tokens["expires_at"]:
        answer = _post_form(f"{ACCOUNTS}/api/token", {
            "grant_type": "refresh_token",
            "refresh_token": tokens["refresh_token"],
            "client_id": tokens["client_id"],
        })
        _store_tokens(tokens["client_id"], answer)
        tokens = _load("tokens.json")
    return tokens["access_token"]


def api(method, path, body=None, query=None):
    """Calls the Web API; returns (status, parsed body or None, seconds)."""
    url = path if path.startswith("https://") else API + path
    if query:
        url += "?" + urllib.parse.urlencode(query)
    data = json.dumps(body).encode() if body is not None else None
    headers = {"Authorization": f"Bearer {access_token()}"}
    if data is not None:
        headers["Content-Type"] = "application/json"
    req = urllib.request.Request(url, data=data, method=method, headers=headers)
    started = time.perf_counter()
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            raw, status = resp.read(), resp.status
    except urllib.error.HTTPError as err:
        raw, status = err.read(), err.code
    seconds = time.perf_counter() - started
    try:
        parsed = json.loads(raw) if raw else None
    except json.JSONDecodeError:
        parsed = None
    return status, parsed, seconds


def error_summary(parsed):
    """Spotify's error status and message only (no content)."""
    if isinstance(parsed, dict) and isinstance(parsed.get("error"), dict):
        return f"{parsed['error'].get('status')} {parsed['error'].get('message')}"
    return ""


def login_url(client_id):
    verifier = secrets.token_urlsafe(64)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
    state = secrets.token_urlsafe(16)
    _save("pkce.json", {"client_id": client_id, "verifier": verifier, "state": state})
    print(f"{ACCOUNTS}/authorize?" + urllib.parse.urlencode({
        "client_id": client_id,
        "response_type": "code",
        "redirect_uri": REDIRECT_URI,
        "code_challenge_method": "S256",
        "code_challenge": challenge,
        "state": state,
        "scope": SCOPES,
    }))


def exchange(redirected_url):
    pkce = _load("pkce.json")
    if pkce is None:
        sys.exit("Run login-url first.")
    params = urllib.parse.parse_qs(urllib.parse.urlparse(redirected_url).query)
    if "error" in params:
        sys.exit(f"Login refused: {params['error'][0]}")
    if params.get("state", [None])[0] != pkce["state"]:
        sys.exit("State does not match: use the URL of the latest login-url.")
    try:
        answer = _post_form(f"{ACCOUNTS}/api/token", {
            "grant_type": "authorization_code",
            "code": params["code"][0],
            "redirect_uri": REDIRECT_URI,
            "client_id": pkce["client_id"],
            "code_verifier": pkce["verifier"],
        })
    except urllib.error.HTTPError as err:
        sys.exit(f"Token exchange failed: {err.code} {err.read().decode()[:200]}")
    _store_tokens(pkce["client_id"], answer)
    (STATE_DIR / "pkce.json").unlink()
    print("Logged in. Scopes:", answer.get("scope", ""))


def whoami():
    status, me, seconds = api("GET", "/me")
    if status != 200:
        sys.exit(f"/me: {status} {error_summary(me)}")
    print(f"/me: {status} in {seconds:.2f}s; product={me.get('product')}; country={me.get('country')}")
    print("Scopes:", _load("tokens.json")["scope"])


if __name__ == "__main__":
    commands = {"login-url": login_url, "exchange": exchange, "whoami": whoami}
    if len(sys.argv) < 2 or sys.argv[1] not in commands:
        sys.exit(__doc__)
    commands[sys.argv[1]](*sys.argv[2:])
