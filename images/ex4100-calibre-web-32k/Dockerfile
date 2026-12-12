# EX4100 Calibre-Web 0.6.27 - experimental ARMv7 / 32 KiB kernel pages
# Base digest verified on the WD EX4100 in Test 37.
FROM ghcr.io/traori/ex4100-ubuntu@sha256:401df55e17c6843bfc2e631f56974bb7f45a9ce28931c4b4ec8dfa81239b26ce

ARG CALIBRE_WEB_VERSION=0.6.27

ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONUNBUFFERED=1 \
    VIRTUAL_ENV=/opt/calibre-web-venv \
    PATH=/opt/calibre-web-venv/bin:$PATH

# Retain compilation tools for this first diagnostic build so that native
# extensions like cffi, regex and tornado can be compiled under ARMv7.
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      python3 python3-venv python3-dev \
      build-essential libffi-dev libssl-dev ca-certificates \
      libmagic1t64 libxml2-16 libxslt1.1 \
 && python3 -m venv "$VIRTUAL_ENV" \
 && "$VIRTUAL_ENV/bin/python" -m pip install --no-cache-dir "calibreweb==${CALIBRE_WEB_VERSION}" \
 && "$VIRTUAL_ENV/bin/python" -m pip check \
 && "$VIRTUAL_ENV/bin/python" -c "import importlib, importlib.metadata as m; [importlib.import_module(n) for n in ('lxml.etree','_cffi_backend','cryptography.hazmat.primitives.hashes','regex','tornado','nh3','sqlalchemy')]; assert m.version('calibreweb') == '${CALIBRE_WEB_VERSION}'; print('CALIBRE_WEB_DEPS_OK')" \
 && rm -rf /var/lib/apt/lists/*

# In the experimental phase, do not connect production NAS directories.
# Test with separate disposable volumes only after the runtime smoke test.
RUN mkdir -p /config /books
WORKDIR /config
EXPOSE 8083
CMD ["/opt/calibre-web-venv/bin/cps"]
