# Official ARMv7 base verified on EX4100, 2026-12-12.
# Not a universal fix: copied binaries and all dependencies need their own checks.
FROM ubuntu:26.04
LABEL org.opencontainers.image.description="Experimental 32KiB ARMv7 EX4100 base"
CMD ["/bin/sh", "-c", "cat /etc/os-release && getconf PAGESIZE"]
