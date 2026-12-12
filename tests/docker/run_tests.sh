#!/bin/sh
set -eu
python3 -m unittest discover -s tests/docker -p 'test_*.py' -v
sh -n apps/docker/daemon.sh
