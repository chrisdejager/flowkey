# Flowkey's analyser (analyse.py): key and BPM of a preview's bytes, over HTTP inside the project's network. It holds
# no state and writes nothing: compose runs it with a read-only filesystem and no volume (one-way door 12). Built for dev and CI by compose.yaml, for
# the server by .github/workflows/prod-images.yml (flowkey-prod-analyser), where it runs on `main` only (profile
# `analysis`, compose.deploy.yml).
FROM python:3.13-slim

# Every package pinned in requirements.txt. soundfile's wheel brings libsndfile (1.1 and later read MP3), so no system
# packages are needed. The optional build secret ca-certificates is a CA bundle for pip to trust (Makefile:
# BUILD_CA_CERTS); without it (CI, a laptop) nothing changes.
COPY requirements.txt /srv/requirements.txt
RUN --mount=type=secret,id=ca-certificates \
    if [ -s /run/secrets/ca-certificates ]; then export PIP_CERT=/run/secrets/ca-certificates; fi \
    && pip install --no-cache-dir --no-deps -r /srv/requirements.txt

RUN useradd --system --no-create-home analyser
COPY analyse.py /srv/analyse.py
USER analyser
EXPOSE 8000
ENV PYTHONUNBUFFERED=1
HEALTHCHECK --interval=30s --timeout=3s --start-period=20s --start-interval=1s \
    CMD ["python", "-c", "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8000/health', timeout=2)"]
CMD ["python", "/srv/analyse.py"]
