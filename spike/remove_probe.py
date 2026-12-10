"""Spike step 2b: remove variants, each from a known playlist state (run after insert.py)."""
import json, string, sys, time

from spotify import STATE_DIR, api, error_summary
from insert import letters_of, snapshot_of
pid = json.loads((STATE_DIR/"spike_playlists.json").read_text())["insert"]
_, liked, _ = api("GET", "/me/tracks", query={"limit": 6})
uris = [r["item" if "item" in r else "track"]["uri"] for r in liked["items"]]
label = dict(zip(uris, string.ascii_uppercase)); L = dict(zip(string.ascii_uppercase, uris))
def reset(pattern):
    s, p, _ = api("PUT", f"/playlists/{pid}/items", body={"uris": [L[c] for c in pattern]})
    assert s < 300, (s, p); time.sleep(1)
def case(name, pattern, body, snap="current"):
    reset(pattern)
    cur = snapshot_of(pid)
    if snap == "current": body["snapshot_id"] = cur
    s, p, t = api("DELETE", f"/playlists/{pid}/items", body=body)
    time.sleep(1)
    print(f"{name}: {pattern} -> {letters_of(pid, label)}  [{s} {error_summary(p)}; snapshot read={'yes' if cur else 'NO'}]")
A, C = L["A"], L["C"]
case("uri only, no snapshot", "ABCAD", {"items": [{"uri": A}]}, snap=None)
case("uri only, current snapshot", "ABCAD", {"items": [{"uri": A}]})
case("uri+positions[3] inside item", "ABCAD", {"items": [{"uri": A, "positions": [3]}]})
case("top-level positions[3]", "ABCAD", {"items": [{"uri": A}], "positions": [3]})
case("top-level positions[0] only", "ABCAD", {"positions": [0]})
