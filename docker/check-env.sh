#!/bin/sh
# Refuses to start a production container with the key that ships in compose.yaml
# (public in this repository) or with no key at all: sessions, signed approval links
# and encrypted values would all be forgeable.
set -e

public_key="base64:dG9ycXVlLWxvY2FsLXN0YWNrLW9ubHktZG9udC11c2U="

if [ "${APP_ENV:-production}" = "production" ]; then
    if [ -z "${APP_KEY:-}" ] || [ "$APP_KEY" = "$public_key" ]; then
        echo "APP_KEY is missing or is the public key from compose.yaml; generate one with: php artisan key:generate --show" >&2
        exit 1
    fi

    if [ "${APP_DEBUG:-false}" = "true" ]; then
        echo "APP_DEBUG=true is not allowed with APP_ENV=production." >&2
        exit 1
    fi
fi
