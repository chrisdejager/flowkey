#!/usr/bin/env python3
"""Spike step 2: insert at a position, remove, and what the snapshot id does.

Creates a private test playlist "Flowkey spike: insert" in the logged-in account, fills it with five tracks from
Liked songs and labels them A-F, so the output shows order only (no titles).

    python3 spike/insert.py
"""

import json
import string
import sys

from spotify import STATE_DIR, api, error_summary


def letters_of(playlist_id, label):
    status, page, _ = api("GET", f"/playlists/{playlist_id}/items", query={"limit": 50})
    if status != 200:
        sys.exit(f"read: {status} {error_summary(page)}")
    return "".join(label.get((row.get("item") or {}).get("uri"), "?") for row in page["items"])


def snapshot_of(playlist_id):
    status, page, _ = api("GET", f"/playlists/{playlist_id}", query={"fields": "snapshot_id"})
    return page.get("snapshot_id") if status == 200 else None


def report(step, status, page, seconds, playlist_id, label):
    detail = f"snapshot={'yes' if (page or {}).get('snapshot_id') else 'no'}" if status < 300 else error_summary(page)
    print(f"{step}: {status} {detail} ({seconds:.2f}s) -> {letters_of(playlist_id, label)}")


def create_playlist(me_id):
    body = {"name": "Flowkey spike: insert", "public": False, "description": "Test playlist of the Flowkey spike"}
    status, page, _ = api("POST", "/me/playlists", body=body)
    route = "/me/playlists"
    if status >= 300:
        first = f"{status} {error_summary(page)}"
        status, page, _ = api("POST", f"/users/{me_id}/playlists", body=body)
        route = f"/users/{{id}}/playlists (after /me/playlists gave {first})"
    if status >= 300:
        sys.exit(f"create playlist: {status} {error_summary(page)}")
    print(f"Created the test playlist via {route}: {status}")
    return page["id"]


def main():
    _, me, _ = api("GET", "/me")
    status, liked, _ = api("GET", "/me/tracks", query={"limit": 6})
    if status != 200 or len(liked["items"]) < 6:
        sys.exit(f"Liked songs: {status} {error_summary(liked)}")
    uris = [(row.get("item") or row.get("track"))["uri"] for row in liked["items"]]
    label = dict(zip(uris, string.ascii_uppercase))
    a, b, c, d, e, f = uris

    playlist_id = create_playlist(me["id"])
    (STATE_DIR / "spike_playlists.json").write_text(json.dumps({"insert": playlist_id}))

    status, page, seconds = api("POST", f"/playlists/{playlist_id}/items", body={"uris": [a, b, c, d, e]})
    report("1. add A-E", status, page, seconds, playlist_id, label)
    first_snapshot = (page or {}).get("snapshot_id")

    status, page, seconds = api("POST", f"/playlists/{playlist_id}/items", body={"uris": [f], "position": 2})
    report("2. insert F at position 2", status, page, seconds, playlist_id, label)
    print(f"   snapshot changed: {first_snapshot != (page or {}).get('snapshot_id')}")

    status, page, seconds = api("POST", f"/playlists/{playlist_id}/items",
                                body={"uris": [a], "position": 0, "snapshot_id": first_snapshot})
    report("3. insert A at 0 with the stale snapshot of step 1", status, page, seconds, playlist_id, label)

    status, page, seconds = api("DELETE", f"/playlists/{playlist_id}/items",
                                body={"items": [{"uri": c}], "snapshot_id": first_snapshot})
    if status == 400:
        print(f"   remove with 'items' gave {status} {error_summary(page)}; trying 'tracks'")
        status, page, seconds = api("DELETE", f"/playlists/{playlist_id}/items",
                                    body={"tracks": [{"uri": c}], "snapshot_id": first_snapshot})
    report("4. remove C with the stale snapshot of step 1", status, page, seconds, playlist_id, label)

    current = snapshot_of(playlist_id)
    status, page, seconds = api("DELETE", f"/playlists/{playlist_id}/items",
                                body={"items": [{"uri": a, "positions": [0]}], "snapshot_id": current})
    report("5. remove A at position 0 only (A is in twice), current snapshot", status, page, seconds,
           playlist_id, label)

    status, page, seconds = api("POST", f"/playlists/{playlist_id}/items",
                                body={"uris": [c], "position": 99})
    report("6. insert C at position 99 (past the end)", status, page, seconds, playlist_id, label)


if __name__ == "__main__":
    main()
