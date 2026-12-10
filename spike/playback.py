#!/usr/bin/env python3
"""Spike step 4: latency of the player commands (the player bar's one-way remote control).

One command per run, so Chris can say what he heard. Each prints how long Spotify took to answer and how long until
GET /me/player shows the new state. Devices are counted by type, without names.

    python3 spike/playback.py devices
    python3 spike/playback.py play [track-number] [seconds]   # in "Flowkey spike: mix", default track 3 at 60 s
    python3 spike/playback.py seek [seconds]                  # default 120 s
    python3 spike/playback.py pause
"""

import sys
import time
from collections import Counter

from mix import state, uri_of
from spotify import api, error_summary


def device_id():
    status, page, seconds = api("GET", "/me/player/devices")
    if status != 200:
        sys.exit(f"devices: {status} {error_summary(page)}")
    devices = page["devices"]
    active = [d for d in devices if d.get("is_active")]
    chosen = (active or [d for d in devices if d.get("type") == "Computer"] or devices or [None])[0]
    return status, seconds, devices, chosen


def wait_for(check, limit=10.0):
    """Polls GET /me/player until check(player) holds; returns seconds, or None."""
    started = time.perf_counter()
    while time.perf_counter() - started < limit:
        status, player, _ = api("GET", "/me/player")
        if status == 200 and player and check(player):
            return time.perf_counter() - started
        time.sleep(0.1)
    return None


def command(name, method, path, body=None, query=None, check=None):
    status, page, seconds = api(method, path, body=body, query=query)
    detail = "" if status < 300 else error_summary(page)
    print(f"{name}: {status} {detail} answered in {seconds:.2f}s")
    if status < 300 and check:
        seen = wait_for(check)
        print(f"  visible in GET /me/player after {'not within 10' if seen is None else f'{seen:.2f}'}s")


def main(args):
    name = args[0] if args else ""
    if name == "devices":
        status, seconds, devices, chosen = device_id()
        print(f"devices: {status} in {seconds:.2f}s; {dict(Counter(d.get('type') for d in devices))}; "
              f"active: {sum(bool(d.get('is_active')) for d in devices)}; "
              f"chosen type: {(chosen or {}).get('type')}")
        return
    _, _, _, chosen = device_id()
    if chosen is None:
        sys.exit("No device: open Spotify somewhere first.")
    query = {"device_id": chosen["id"]}
    if name == "play":
        number = args[1] if len(args) > 1 else "3"
        start_ms = int(float(args[2]) * 1000) if len(args) > 2 else 60_000
        data = state()
        target = uri_of(data, number)
        playlist_uri = f"spotify:playlist:{data['playlist']}"
        command(f"play track {number} at {start_ms // 1000}s in the playlist", "PUT", "/me/player/play",
                body={"context_uri": playlist_uri, "offset": {"uri": target}, "position_ms": start_ms}, query=query,
                check=lambda p: p.get("is_playing") and (p.get("item") or {}).get("uri") == target
                and p.get("progress_ms", 0) >= start_ms - 1000)
    elif name == "seek":
        to_ms = int(float(args[1]) * 1000) if len(args) > 1 else 120_000
        command(f"seek to {to_ms // 1000}s", "PUT", "/me/player/seek", query=query | {"position_ms": to_ms},
                check=lambda p: abs(p.get("progress_ms", 0) - to_ms) < 3000)
    elif name == "pause":
        command("pause", "PUT", "/me/player/pause", query=query, check=lambda p: not p.get("is_playing"))
    else:
        sys.exit(__doc__)


if __name__ == "__main__":
    main(sys.argv[1:])
