#!/bin/sh
set -eu
if [ "${APP_ENV:-}" != local ] || [ "${DOCKER_DEMO:-}" != true ]; then
    echo 'This image is only for an explicitly enabled local demo.' >&2
    exit 1
fi
umask 077
mkdir -p storage/app/candidate-files storage/app/pdf-inspection storage/app/file-processing \
    storage/app/upload-staging storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
exec "$@"
