# WD EX4100 Calibre-Web 0.6.27 on Ubuntu 26.04 ARMv7, 32-KiB-page compatible
# Immutable base image validated on physical EX4100 in tests 37-50.
ARG BASE=ghcr.io/traori/ex4100-ubuntu@sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce

FROM ${BASE} AS builder
ARG CALIBRE_WEB_VERSION=0.6.27
ENV DEBIAN_FRONTEND=noninteractive \
    VIRTUAL_ENV=/opt/calibre-web-venv \
    PATH=/opt/calibre-web-venv/bin:$PATH

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      ca-certificates python3 python3-venv python3-dev \
      build-essential libffi-dev libssl-dev \
      libmagic1t64 libxml2-16 libxslt1.1 \
 && python3 -m venv "$VIRTUAL_ENV" \
 && "$VIRTUAL_ENV/bin/python" -m pip install --no-cache-dir "calibreweb==${CALIBRE_WEB_VERSION}" \
 && "$VIRTUAL_ENV/bin/python" -m pip check \
 && "$VIRTUAL_ENV/bin/python" -c "import importlib, importlib.metadata as m; [importlib.import_module(n) for n in ('lxml.etree','_cffi_backend','cryptography.hazmat.primitives.hashes','regex','tornado','nh3','sqlalchemy')]; assert m.version('calibreweb') == '${CALIBRE_WEB_VERSION}'; print('CALIBRE_WEB_DEPS_OK')"

FROM ${BASE} AS runtime
ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONUNBUFFERED=1 \
    PYTHONDONTWRITEBYTECODE=1 \
    HOME=/config \
    VIRTUAL_ENV=/opt/calibre-web-venv \
    PATH=/opt/calibre-web-venv/bin:$PATH

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      ca-certificates python3 libmagic1t64 libxml2-16 libxslt1.1 \
 && rm -rf /var/lib/apt/lists/* \
 && mkdir -p /config /books \
 && chown 1000:1000 /config /books

COPY --from=builder /opt/calibre-web-venv /opt/calibre-web-venv

# Only ports and mounts explicitly supplied at docker run are made accessible.
USER 1000:1000
WORKDIR /config
EXPOSE 8083
VOLUME ["/config", "/books"]

HEALTHCHECK --interval=30s --timeout=10s --start-period=60s --retries=3 \
    CMD ["/opt/calibre-web-venv/bin/python", "-c", "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8083/', timeout=5).close()"]

CMD ["/opt/calibre-web-venv/bin/cps", "-p", "/config/app.db", "-i", "0.0.0.0", "-m"]
