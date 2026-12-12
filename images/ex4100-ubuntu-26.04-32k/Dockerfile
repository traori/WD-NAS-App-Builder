# Verified on WD My Cloud EX4100, ARMv7, 32 KiB kernel pages.
# Requires custom libacl binary in build context, with SHA256 verified locally.
FROM ubuntu:26.04

LABEL org.opencontainers.image.title="EX4100 Ubuntu 26.04 32K"
LABEL org.opencontainers.image.description="Experimental ARMv7 Ubuntu with custom 32KiB-compatible libacl"

COPY libacl.so.1.1.2302 /usr/lib/arm-linux-gnueabihf/libacl.so.1.1.2302

RUN cp --version >/dev/null && \
    mv --version >/dev/null && \
    tar --version >/dev/null

CMD ["/bin/bash"]
