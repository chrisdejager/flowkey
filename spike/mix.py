#!/usr/bin/env python3
"""Spike step 3: do mix transitions survive a targeted insert or remove?

Works on Chris's own playlist "Flowkey spike: mix" (6 tracks, custom transitions 1-2, 3-4 and 5-6, made in the
Spotify app). One change per run, so he can check the app after each. The original tracks are numbered 1-6 by
their starting position; inserted tracks are X and Y (from Liked songs, not in the playlist).

    python3 spike/mix.py inspect   # field names the API returns for the playlist and an item (looking for transitions)
    python3 spike/mix.py order     # current order, e.g. 12X3456
    python3 spike/mix.py insert-x  # X between 2 and 3 (outside a transition)
    python3 spike/mix.py insert-y  # Y between 3 and 4 (inside the 3-4 transition)
    python3 spike/mix.py remove-6  # removes track 6 (second half of the 5-6 transition), by position
    python3 spike/mix.py remove-xy # removes X and Y again, by position
"""

import json
import sys

from spotify import STATE_DIR, api, error_summary

NAME = "Flowkey spike: mix"
STATE = STATE_DIR / "mix.json"


def find_playlist():
    _, me, _ = api("GET", "/me")
    url, query = "/me/playlists", {"limit": 50}
    while url:
        status, page, _ = api("GET", url, query=query)
        if status != 200:
            sys.exit(f"/me/playlists: {status} {error_summary(page)}")
        for playlist in page["items"]:
            if playlist["name"] == NAME and playlist["owner"]["id"] == me["id"]:
                return playlist["id"]
        url, query = page.get("next"), None
    sys.exit(f'No own playlist named "{NAME}"')


def items(playlist_id):
    status, page, _ = api("GET", f"/playlists/{playlist_id}/items", query={"limit": 50})
    if status != 200:
        sys.exit(f"items: {status} {error_summary(page)}")
    return page["items"]


def state():
    if STATE.exists():
        return json.loads(STATE.read_text())
    playlist_id = find_playlist()
    uris = [row["item"]["uri"] for row in items(playlist_id)]
    _, liked, _ = api("GET", "/me/tracks", query={"limit": 50})
    extra = [row["track"]["uri"] for row in liked["items"] if row["track"]["uri"] not in uris][:2]
    labels = {uri: str(n) for n, uri in enumerate(uris, start=1)} | dict(zip(extra, "XY"))
    data = {"playlist": playlist_id, "labels": labels}
    STATE.write_text(json.dumps(data))
    return data


def order(data):
    return "".join(data["labels"].get(row["item"]["uri"], "?") for row in items(data["playlist"]))


def uri_of(data, label):
    return next(uri for uri, name in data["labels"].items() if name == label)


def keys(value, prefix=""):
    """Field names, nested, without values."""
    if isinstance(value, dict):
        out = []
        for key, inner in value.items():
            out += [prefix + key] + keys(inner, prefix + key + ".")
        return out
    if isinstance(value, list) and value and isinstance(value[0], dict):
        return keys(value[0], prefix[:-1] + "[]." if prefix else "[].")
    return []


def inspect(data):
    _, playlist, _ = api("GET", f"/playlists/{data['playlist']}")
    _, page, _ = api("GET", f"/playlists/{data['playlist']}/items", query={"limit": 2})
    playlist_keys = [k for k in keys(playlist) if not k.startswith(("items.items", "tracks.items"))]
    print("Playlist fields:", ", ".join(playlist_keys))
    print("Item fields:", ", ".join(keys(page["items"][0])))
    hits = [k for k in keys(playlist) + keys(page) if any(w in k.lower() for w in ("transit", "mix", "crossfade", "fade", "blend"))]
    print("Fields that look like transitions:", hits or "none")


def change(data, method, body, what):
    before = order(data)
    status, page, seconds = api(method, f"/playlists/{data['playlist']}/items", body=body)
    detail = "" if status < 300 else error_summary(page)
    print(f"{what}: {status} {detail} ({seconds:.2f}s): {before} -> {order(data)}")


def main(command):
    data = state()
    current = order(data)
    if command == "inspect":
        inspect(data)
    elif command == "order":
        print(current)
    elif command == "insert-x":
        change(data, "POST", {"uris": [uri_of(data, "X")], "position": current.index("2") + 1}, "insert X after 2")
    elif command == "insert-y":
        change(data, "POST", {"uris": [uri_of(data, "Y")], "position": current.index("3") + 1}, "insert Y after 3")
    elif command == "remove-6":
        change(data, "DELETE", {"positions": [current.index("6")]}, "remove 6")
    elif command == "remove-xy":
        positions = [i for i, c in enumerate(current) if c in "XY"]
        change(data, "DELETE", {"positions": positions}, "remove X and Y")
    else:
        sys.exit(__doc__)


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "")
