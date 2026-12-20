# Flowkey

A set-building companion for Ecstatic Dance DJs. Open a Spotify playlist, pick a track, and Flowkey suggests tracks
from your Liked songs and playlists that fit by harmonic key (Camelot) and BPM — or shows the earlier sets the track was in, with
what came before and after. Insert a track with one click; the change lands in Spotify immediately.

Spotify is the first music source; other streaming services will follow. Flowkey's model does not depend on one
service: a track, its key, BPM and labels are its own, and each service gets an adapter of its own.

- What it does: [`docs/spec.md`](docs/spec.md)
- Where it is going: [`docs/roadmap.md`](docs/roadmap.md)
- How we work on it: [`AGENTS.md`](AGENTS.md)

Status: phase 2 (Spotify) — closing the phase.

## Run it

Needs only Docker and make. Start the stack with make, not with `docker compose` directly: the Makefile sets the
php image tag.

```sh
make setup      # fresh clone or after a pull: php image, dependencies, containers, migrations
make fixtures   # reset the fake source to fixtures/library-sample (not yet indexed)
```

Then open http://localhost:4300 (`FLOWKEY_WEB_PORT`; the API via nginx is on `FLOWKEY_HTTP_PORT`, default 8080) and
log in: locally that logs in the fake DJ, and the first login reads the fake library into the index (the `worker`
container, a few seconds); "Refresh" reads it again.
`make help` lists every command; `make quality` runs every gate. Debugging: [`docs/debugging.md`](docs/debugging.md).

The php dev image is built in CI and pulled from GHCR (`ghcr.io/chrisdejager/flowkey-php`, private); without a GHCR
login `make` builds it locally. See [`docs/external/`](docs/external/README.md).
