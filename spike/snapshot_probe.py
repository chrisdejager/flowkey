"""Spike step 2c: what the snapshot id does on a removal (run after insert.py)."""
import json, string, sys, time

from spotify import STATE_DIR, api, error_summary
from insert import letters_of, snapshot_of
pid = json.loads((STATE_DIR/"spike_playlists.json").read_text())["insert"]
_, liked, _ = api("GET", "/me/tracks", query={"limit": 6})
uris = [r["item" if "item" in r else "track"]["uri"] for r in liked["items"]]
label = dict(zip(uris, string.ascii_uppercase)); L = dict(zip(string.ascii_uppercase, uris))
def reset(pattern):
    s, p, _ = api("PUT", f"/playlists/{pid}/items", body={"uris": [L[c] for c in pattern]})
    assert s < 300, (s, p); time.sleep(1); return p.get("snapshot_id")
def delete(body):
    s, p, _ = api("DELETE", f"/playlists/{pid}/items", body=body); time.sleep(1)
    return f"{s} {error_summary(p)}".strip(), (p or {}).get("snapshot_id")
def show(name, before, res): print(f"{name}: {before} -> {letters_of(pid, label)}  [{res}]")

put_snap = reset("ABCAD"); get_snap = snapshot_of(pid)
print("GET snapshot equals PUT snapshot:", put_snap == get_snap)
show("uri only, PUT snapshot", "ABCAD", delete({"items": [{"uri": L["A"]}], "snapshot_id": put_snap})[0])

# Stale snapshot with positions: snapshot of ABCAD, then someone inserts E at 0 -> EABCAD; remove positions [3] (=A in old)
s0 = reset("ABCAD")
s, p, _ = api("POST", f"/playlists/{pid}/items", body={"uris": [L["E"]], "position": 0}); time.sleep(1)
show("positions[3] with the snapshot from before E was inserted at 0", "EABCAD", delete({"positions": [3], "snapshot_id": s0})[0])

s0 = reset("ABCAD")
s, p, _ = api("POST", f"/playlists/{pid}/items", body={"uris": [L["E"]], "position": 0}); time.sleep(1)
show("positions[3] without snapshot", "EABCAD", delete({"positions": [3]})[0])

s0 = reset("ABCAD")
show("positions[3] with a made-up snapshot", "ABCAD", delete({"positions": [3], "snapshot_id": "bm90LWEtc25hcHNob3Q="})[0])
