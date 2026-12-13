# Build environment only; never deployed to NAS.
# Paul Norman's ARM builds run in linux/arm/v7 containers, not Alpine 4-KiB binaries.
FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates git curl build-essential cmake ninja-build pkg-config \
    rustc cargo python3 file binutils \
    libssl-dev libcurl4-openssl-dev libjson-c-dev libpcre2-dev \
    libxml2-dev zlib1g-dev libbz2-dev liblzma-dev libzstd-dev \
    libncurses-dev libcheck-dev libmspack-dev && \
    rm -rf /var/lib/apt/lists/*
WORKDIR /work
