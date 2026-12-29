"""Flowkey's analyser: the key and BPM of a short audio file, nothing stored.

POST /analyse with the audio's bytes as the body (a Deezer preview: a 30-second MP3) answers 200 with
{"key": "8A", "bpm": 120.2} (either may be null), or 422 when it cannot analyse them: no audio it can read, or an
analysis that fails. Flowkey counts 422 as not found; a fault in the method that answers 422 for good previews is
undone by a new origin version (docs/architecture.md, door 11). GET /health answers 200. The audio is decoded from memory (soundfile on BytesIO, libsndfile reads MP3), never written to disk: no audio is
ever stored (docs/architecture.md, one-way door 12). The method is fixed: a change to it is a new origin version in
DeezerPreviewSource (deezer_preview/essentia-1), so earlier values can be selected and analysed again (door 11).
One log line per request to stderr, with the caller's X-Request-Id.
"""

import io
import json
import sys
import time
from http.server import BaseHTTPRequestHandler, HTTPServer

import essentia
import essentia.standard as es
import numpy as np
import soundfile

# What the analysis expects: Essentia's rhythm and key extractors are tuned for 44.1 kHz.
SAMPLE_RATE = 44100
# A preview is about 0.5 MB. 5 MB of MP3 decode to about 110 MB of samples, which fits the container's memory limit
# (compose.deploy.yml) with Essentia's own buffers; 20 MB did not.
MAX_BYTES = 5 * 1024 * 1024
# A tempo outside this range is no tempo of a track but what the rhythm extractor makes of silence or noise (738 BPM
# for a second of silence): no BPM.
BPM_RANGE = (40.0, 250.0)

PITCH_CLASSES = {"C": 0, "C#": 1, "Db": 1, "D": 2, "D#": 3, "Eb": 3, "E": 4, "F": 5, "F#": 6, "Gb": 6, "G": 7,
                 "G#": 8, "Ab": 8, "A": 9, "A#": 10, "Bb": 10, "B": 11}
# Camelot: B for major, A for minor; C major is 8B, A minor 8A.
CAMELOT_MAJOR = {0: 8, 1: 3, 2: 10, 3: 5, 4: 12, 5: 7, 6: 2, 7: 9, 8: 4, 9: 11, 10: 6, 11: 1}
CAMELOT_MINOR = {9: 8, 10: 3, 11: 10, 0: 5, 1: 12, 2: 7, 3: 2, 4: 9, 5: 4, 6: 11, 7: 6, 8: 1}

essentia.log.infoActive = False
rhythm = es.RhythmExtractor2013(method="degara")
key_extractor = es.KeyExtractor(profileType="edma")


class Unreadable(Exception):
    """The bytes are no audio this analyser can read."""


def without_id3(audio: bytes) -> bytes:
    """The MP3 without a leading ID3v2 tag. libsndfile skips one in a file on disk, but not in memory: from BytesIO
    a preview with a tag (Deezer's carry an empty one) is "Format not recognised". The tag is 10 bytes of header, a
    size in 4 bytes of 7 bits each, and 10 bytes of footer when flag bit 4 is set (ID3v2.4)."""
    if len(audio) < 10 or audio[:3] != b"ID3":
        return audio
    size = (audio[6] << 21) | (audio[7] << 14) | (audio[8] << 7) | audio[9]
    footer = 10 if audio[5] & 0x10 else 0
    return audio[10 + size + footer:]


def decode(audio: bytes) -> np.ndarray:
    try:
        samples, rate = soundfile.read(io.BytesIO(without_id3(audio)), dtype="float32", always_2d=True)
    except (soundfile.LibsndfileError, RuntimeError, TypeError, ValueError) as error:
        raise Unreadable(str(error)) from error
    if len(samples) == 0:
        raise Unreadable("no samples")
    if not np.isfinite(samples).all():
        # Essentia loops for ever on NaN.
        raise Unreadable("samples that are no numbers")
    mono = np.ascontiguousarray(samples.mean(axis=1), dtype=np.float32)
    if rate != SAMPLE_RATE:
        mono = es.Resample(inputSampleRate=float(rate), outputSampleRate=float(SAMPLE_RATE))(mono)
    return mono


def camelot(key: str, scale: str) -> str | None:
    pitch = PITCH_CLASSES.get(key)
    if pitch is None:
        return None
    return f"{CAMELOT_MAJOR[pitch]}B" if scale == "major" else f"{CAMELOT_MINOR[pitch]}A"


def analyse(audio: bytes) -> dict:
    mono = decode(audio)
    bpm = float(rhythm(mono)[0])
    key, scale, strength = key_extractor(mono)
    return {
        "key": camelot(key, scale) if strength > 0 else None,
        "bpm": round(bpm, 1) if BPM_RANGE[0] <= bpm <= BPM_RANGE[1] else None,
    }


class Handler(BaseHTTPRequestHandler):
    server_version = "flowkey-analyser"
    # Seconds a connection may stay silent: one that stops sending half-way cannot hold the one-request-at-a-time
    # server for good.
    timeout = 60

    def do_GET(self):
        if self.path == "/health":
            self.answer(200, {"status": "ok"})
        else:
            self.answer(404, {"error": "not found"})

    def do_POST(self):
        if self.path != "/analyse":
            self.answer(404, {"error": "not found"})
            return
        started = time.monotonic()
        length = int(self.headers.get("Content-Length") or 0)
        if length <= 0 or length > MAX_BYTES:
            self.discard(length)
            self.answer(422, {"error": f"expected 1 to {MAX_BYTES} bytes of audio, got {length}"}, started)
            return
        try:
            self.answer(200, analyse(self.rfile.read(length)), started)
        except Unreadable as error:
            self.answer(422, {"error": f"unreadable audio: {error}"}, started)
        except Exception as error:  # noqa: BLE001 - any failure of the analysis is this audio's, not the server's
            self.answer(422, {"error": f"analysis failed: {type(error).__name__}: {error}"}, started)

    def discard(self, length: int):
        """Reads a body that is too large and keeps none of it, so the caller gets the 422 instead of a closed socket."""
        while length > 0:
            chunk = self.rfile.read(min(length, 64 * 1024))
            if not chunk:
                return
            length -= len(chunk)

    def answer(self, status: int, body: dict, started: float | None = None):
        payload = json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)
        if started is not None:
            self.log_line(status, body, started)

    def log_line(self, status: int, body: dict, started: float):
        line = {"message": "analyser.analysed" if status == 200 else "analyser.refused",
                "request_id": self.headers.get("X-Request-Id"), "status": status,
                "ms": round((time.monotonic() - started) * 1000), **body}
        print(json.dumps(line), file=sys.stderr, flush=True)

    def log_message(self, format, *args):
        """Health checks and the like stay out of the log; analyses log their own line."""


if __name__ == "__main__":
    # One request at a time: Essentia's algorithms are not thread-safe, and the one worker asks one at a time anyway.
    HTTPServer(("0.0.0.0", 8000), Handler).serve_forever()
