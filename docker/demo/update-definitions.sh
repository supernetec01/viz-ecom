#!/bin/sh
set -eu
mkdir -p /database
chown clamav:clamav /database
exec freshclam "$@"
