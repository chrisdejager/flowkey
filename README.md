# Flowkey

A set-building companion for Ecstatic Dance DJs. Open a Spotify playlist, pick a track, and Flowkey suggests tracks
from your Liked songs and playlists that fit by harmonic key (Camelot) and BPM — or shows the earlier sets the track was in, with
what came before and after. Search your whole library, insert a track with one click, drag it to another place, or start a new
playlist; every change lands in Spotify immediately. It works on a laptop, a tablet and a phone.

Spotify is the first music source; other streaming services will follow. Flowkey's model does not depend on one
service: a track, its key, BPM and labels are its own, and each service gets an adapter of its own.

- Try it: the demo at [demo-flowkey.chrisdejager.nl](https://demo-flowkey.chrisdejager.nl), a made-up library that
  goes back every night. It runs the latest release.
- What it does: [`docs/spec.md`](docs/spec.md)
- Where it is going: [`docs/roadmap.md`](docs/roadmap.md)
- How we work on it: [`AGENTS.md`](AGENTS.md)

Status: phase 3 (key and BPM), being prepared; the UI refresh (sidebar, new look, phone and tablet) is built beside it.

## Run it locally

Needs only Docker and make. Start the stack with make, not with `docker compose` directly: the Makefile sets the
php image tag.

```sh
make setup      # fresh clone or after a pull: php image, dependencies, containers, migrations, the fake library once
make fixtures   # start the fake source over: the made-up library, read for the fake DJ (your changes there go)
```

Then open http://localhost:4300 (`FLOWKEY_WEB_PORT`; the API via nginx is on `FLOWKEY_HTTP_PORT`, default 8080) and
log in: locally that logs in the fake DJ "Test DJ", whose made-up library is read already (the first `make setup`
and every `make fixtures` read it); "Refresh" reads it again (the `worker` container, a few seconds).
`make help` lists every command; `make quality` runs every gate. Debugging: [`docs/debugging.md`](docs/debugging.md).

The php dev image is built in CI and pulled from GHCR (`ghcr.io/chrisdejager/flowkey-php`, private); without a GHCR
login `make` builds it locally. See [`docs/external/`](docs/external/README.md).

## Run your own

Flowkey runs on any server with Docker: plain `docker compose` with a release's `compose.deploy.yml` and its images
(`ghcr.io/chrisdejager/flowkey-prod-php:v0.2.0` and `-prod-nginx`, or built from that tag), behind an HTTPS proxy of
your own. For Spotify you bring your own Spotify app: in Development Mode an app lets up to 5 Spotify accounts log in
and has a daily quota of its own. Step by step: [`docs/deploy.md`, *Running your own*](docs/deploy.md#running-your-own).

## Data

Key and BPM data come in part from [GetSongBPM](https://getsongbpm.com), whose free API asks for a link back; every
screen carries it too.

## Licence

Copyright © 2026 Chris de Jager. Flowkey is free software under the GNU Affero General Public License, version 3 only
(`AGPL-3.0-only`, [`LICENSE`](LICENSE)): you may use, change and share it, and whoever offers a changed Flowkey to
others over a network must offer them the source of that version too. Flowkey does that itself: "Source code" on
every screen opens the commit that runs (`FLOWKEY_SOURCE_URL`, [`docs/deploy.md`](docs/deploy.md)).

A commercial licence without these terms is available on request (dual licensing): ask Chris de Jager
([github.com/chrisdejager](https://github.com/chrisdejager)).

Pull requests are not accepted for now; issues are welcome ([`CONTRIBUTING.md`](CONTRIBUTING.md)).
