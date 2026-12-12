#!/bin/sh
# EX4100 cgroup v1 mount namespace prototype. DO NOT DEPLOY before lifecycle tests.
# No WD host cgroup unmount.
set -eu
APP="$(CDPATH= cd -- "$(dirname "$0")" && pwd)"
ROOT="$(dirname "$APP")/_docker"
RUN=/run/ex4100-docker
PIDFILE="$RUN/keeper.pid"
NSFILE="$RUN/keeper.mntns"
BB="$(command -v busybox)"
log() { echo "$(date '+%Y-%m-%d %H:%M:%S') ex4100-runtime $*" >> /tmp/debug_apkg; }
fail() { log "ERROR: $*"; echo "ERROR: $*" >&2; exit 1; }
host_ns() { readlink /proc/self/ns/mnt; }
keeper_pid() {
    [ -s "$PIDFILE" ] || return 1
    k="$(cat "$PIDFILE" 2>/dev/null || true)"
    case "$k" in ''|*[!0-9]*) return 1 ;; esac
    [ -d "/proc/$k" ] || return 1
    # Verify live process identity and separate namespace (PID files can become stale).
    [ "$(readlink "/proc/$k/ns/mnt" 2>/dev/null)" != "$(host_ns)" ] || return 1
    [ -s "$NSFILE" ] || return 1
    [ "$(readlink "/proc/$k/ns/mnt" 2>/dev/null)" = "$(cat "$NSFILE" 2>/dev/null)" ] || return 1
    # The launcher execs BusyBox sleep; the ex4100-keeper argument disappears.
    args="$(tr '\000' ' ' < "/proc/$k/cmdline")"
    case "$args" in "sleep 2147483647 "|"$BB sleep 2147483647 ") ;; *) return 1 ;; esac
    echo "$k"
}
inside() {
    k="$(keeper_pid)" || fail 'Docker namespace not active'
    # BusyBox -m accepts an optional FILE. -- separates the command from options.
    "$BB" nsenter -t "$k" -m -- /bin/sh -c 'export EX4100_PRIVATE_NS=1; exec "$@"' sh "$@"
}
prepare() {
    mount --make-rprivate / || exit 1
    if grep -q ' /run/docker-cgroups/devices ' /proc/self/mountinfo; then
        umount /run/docker-cgroups/devices || exit 1
    fi
    grep -q ' /sys/fs/cgroup ' /proc/self/mountinfo || exit 1
    umount /sys/fs/cgroup || exit 1
    mount -t tmpfs -o mode=0755 tmpfs /sys/fs/cgroup || exit 1
    mkdir -p /sys/fs/cgroup/cpu,memory /sys/fs/cgroup/devices || exit 1
    mount -t cgroup -o cpu,memory cgroup /sys/fs/cgroup/cpu,memory || exit 1
    mount -t cgroup -o devices cgroup /sys/fs/cgroup/devices || exit 1
    ln -s cpu,memory /sys/fs/cgroup/cpu || exit 1
    ln -s cpu,memory /sys/fs/cgroup/memory || exit 1
    [ -f /sys/fs/cgroup/memory/memory.limit_in_bytes ] || exit 1
    [ -f /sys/fs/cgroup/devices/devices.list ] || exit 1
}
start_keeper() {
    if keeper_pid >/dev/null 2>&1; then return 0; fi
    [ ! -e "$PIDFILE" ] && [ ! -e "$NSFILE" ] || fail 'stale keeper state; inspect before retrying'
    "$BB" unshare -m --propagation private "$0" ex4100-keeper >> "$ROOT/namespace.log" 2>&1 &
    k=$!
    echo "$k" > "$PIDFILE"
    sleep 2
    ns="$(readlink "/proc/$k/ns/mnt" 2>/dev/null || true)"
    [ -n "$ns" ] && [ "$ns" != "$(host_ns)" ] || fail "keeper failed; inspect $ROOT/namespace.log"
    printf '%s\n' "$ns" > "$NSFILE"
    keeper_pid >/dev/null 2>&1 || fail "keeper identity mismatch; inspect $ROOT/namespace.log"
}
stop_keeper() {
    k="$(keeper_pid)" || return 0
    kill "$k" || return 1
    n=0
    while kill -0 "$k" 2>/dev/null; do
        [ "$n" -lt 10 ] || break
        sleep 1
        n=$((n+1))
    done
    # A zombie keeper can still have /proc entry but no mount namespace.
    [ ! -e "/proc/$k/ns/mnt" ] || return 1
    rm -f "$PIDFILE" "$NSFILE"
}
case "${1:-}" in
    ex4100-keeper)
        prepare || exit 1
        # exec keeps the original unshare PID as the persistent namespace anchor.
        exec "$BB" sleep 2147483647
        ;;
    start)
        mkdir -p "$RUN" "$ROOT"
        start_keeper
        inside "$APP/daemon.sh" setup
        inside "$APP/daemon.sh" start
        ;;
    stop|shutdown)
        if keeper_pid >/dev/null 2>&1; then
            inside "$APP/daemon.sh" shutdown
            # Refuse to release keeper while any process remains in its mount namespace.
            k="$(keeper_pid)"
            ns="$(readlink "/proc/$k/ns/mnt")"
            for p in /proc/[0-9]*; do
                [ "${p##*/}" = "$k" ] && continue
                [ "$(readlink "$p/ns/mnt" 2>/dev/null || true)" != "$ns" ] || fail 'namespace still has processes; refusing cleanup'
            done
            stop_keeper || fail 'keeper failed to exit'
        fi
        ;;
    status)
        if keeper_pid >/dev/null 2>&1; then inside "$APP/daemon.sh" status; else echo 'EX4100 namespace stopped'; exit 1; fi
        ;;
    memory) inside "$APP/daemon.sh" memory ;;
    enter) shift; inside "$@" ;;
    *) echo "Usage: $0 start|stop|shutdown|status|memory|enter command..." >&2; exit 2 ;;
esac
