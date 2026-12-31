"""Writes a-minor-120-bpm.mp3 (AnalyserTest): a made-up signal, no one's recording. An A minor chord (A, C, E and a low
A, each with three overtones) struck on every beat at 120 BPM with a short low thump under it, 10 seconds, mono,
44.1 kHz, as MP3 on stdout. PHP cannot encode MP3, so the file is kept; it was made in the analyser's image, whose
libsndfile writes MP3, and comes out the same byte for byte:

    docker run --rm -i -v "$PWD/api/tests/Fixtures/audio:/gen:ro" flowkey-analyser:local \
        python -I /gen/a-minor-120-bpm.py > api/tests/Fixtures/audio/a-minor-120-bpm.mp3
"""

import io
import sys

import numpy as np
import soundfile

rate, seconds, bpm = 44100, 10, 120
t = np.arange(rate * seconds) / rate
phase = t % (60 / bpm)
chord = sum(sum(np.sin(2 * np.pi * f * h * t) / h**1.5 for h in (1, 2, 3, 4)) for f in (220.0, 261.63, 329.63, 110.0))
thump = np.sin(2 * np.pi * 55 * t) * np.exp(-phase * 50)
signal = (chord * np.exp(-phase * 8) / 6 + thump * 1.2) * 0.5
buffer = io.BytesIO()
soundfile.write(buffer, signal.astype(np.float32), rate, format="MP3", subtype="MPEG_LAYER_III")
sys.stdout.buffer.write(buffer.getvalue())
