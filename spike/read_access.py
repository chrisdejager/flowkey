#!/usr/bin/env python3
"""Spike step 1: which playlists can the app read the tracks of, in Development Mode?

Groups the logged-in user's playlists into own, collaborative, followed (another user's) and Spotify's own, then
asks a few of each for their first item, on both the new (/items) and the old (/tracks) endpoint. Liked songs too.
Prints statuses and counts only.

    python3 spike/read_access.py [per-group]
"""

import sys
from collections import defaultdict

from spotify import api, error_summary


def all_playlists():
    playlists, url = [], "/me/playlists"
    query = {"limit": 50}
    while url:
        status, page, _ = api("GET", url, query=query)
        if status != 200:
            sys.exit(f"/me/playlists: {status} {error_summary(page)}")
        playlists += page["items"]
        url, query = page.get("next"), None
    return playlists


def group_of(playlist, me):
    owner = (playlist.get("owner") or {}).get("id")
    if owner == me:
        return "own"
    if playlist.get("collaborative"):
        return "collaborative"
    if owner == "spotify":
        return "spotify"
    return "followed"


def probe(playlist_id, endpoint):
    status, page, seconds = api("GET", f"/playlists/{playlist_id}/{endpoint}", query={"limit": 1})
    if status == 200:
        return f"{status} total={page.get('total')} ({seconds:.2f}s)"
    return f"{status} {error_summary(page)}"


def main(per_group):
    status, me, _ = api("GET", "/me")
    if status != 200:
        sys.exit(f"/me: {status} {error_summary(me)}")
    groups = defaultdict(list)
    for playlist in all_playlists():
        groups[group_of(playlist, me["id"])].append(playlist)
    print("Playlists in the library:", {name: len(items) for name, items in groups.items()})

    for name in ("own", "collaborative", "followed", "spotify"):
        for n, playlist in enumerate(groups[name][:per_group], start=1):
            listed = playlist.get("items") or playlist.get("tracks") or {}
            print(f"{name} #{n}: listed total={listed.get('total')}; "
                  f"/items {probe(playlist['id'], 'items')}; /tracks {probe(playlist['id'], 'tracks')}")

    status, liked, seconds = api("GET", "/me/tracks", query={"limit": 1})
    detail = f"total={liked.get('total')}" if status == 200 else error_summary(liked)
    print(f"Liked songs: {status} {detail} ({seconds:.2f}s)")


if __name__ == "__main__":
    main(int(sys.argv[1]) if len(sys.argv) > 1 else 3)
