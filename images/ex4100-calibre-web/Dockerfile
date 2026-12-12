# Experimental EX4100 Calibre-Web: Ubuntu 26.04 ARMv7 + custom 32KiB libacl.
# Do not build until libacl has been cross-built, audited, and tested.
# Place the validated binary into build context: libacl.so.1.1.2302
FROM ubuntu:26.04
ARG CALIBRE_WEB_VERSION=0.6.27
ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONUNBUFFERED=1 \
    VIRTUAL_ENV=/opt/calibre-web-venv \
    PATH=/opt/calibre-web-venv/bin:$PATH

# Replace only the incompatible libacl binary within this NEW image.
# This does not alter the official Ubuntu image.
COPY libacl.so.1.1.2302 /usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302

# Coreutils must work before proceeding to apt and Python installation.
RUN cp --version >/dev/null && mv --version >/dev/null && tar --version >/dev/null \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates python3 python3-venv python3-pip \
        libmagic1 libxml2 libxslt1.1 libjpeg-turbo8 zlib1g \
    && rm -rf /var/lib/apt/lists/*

RUN python3 -m venv "$VIRTUAL_ENV" \
    && "$VIRTUAL_ENV/bin/python" -m pip install --no-cache-dir "calibreweb==${CALIBRE_WEB_VERSION}" \
    && "$VIRTUAL_ENV/bin/python" -m pip check

# No books or production NAS volumes included. Test with disposable storage.
WORKDIR /config
EXPOSE 8083
CMD ["/opt/calibre-web-venv/bin/cps"]
