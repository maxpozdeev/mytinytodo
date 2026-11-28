#!/bin/sh

# Runs composer without installing it on the host machine.
# A small image based on Alpine Linux is built automatically on first run.
#
# Environment variables:
#   MTT_COMPOSER_IMAGE   - image tag to use (default: mtt-composer:alpine)
#   MTT_COMPOSER_REBUILD - set to any non-empty value to force image rebuild
#   MTT_COMPOSER_APP     - container runtime to use (podman or docker),
#                          auto-detected when not set

set -e

dir="$PWD"
image="${MTT_COMPOSER_IMAGE:-mtt-composer:alpine}"

if [ -n "$MTT_COMPOSER_APP" ]; then
    app="$(command -v "$MTT_COMPOSER_APP" || true)"
else
    app="$(command -v podman || command -v docker || true)"
fi
if [ -z "$app" ]; then
    echo "Error: neither podman nor docker found in PATH" >&2
    exit 1
fi

if [ -n "$MTT_COMPOSER_REBUILD" ] || ! "$app" image inspect "$image" >/dev/null 2>&1; then
    echo "> Building composer image: $image" >&2
    ctx="$(mktemp -d)"
    trap 'rm -rf "$ctx"' EXIT INT TERM
    # Dockerfile is embedded on purpose: no extra file in the repository is needed.
    # The build context is an empty temporary directory because there is nothing to COPY.
    "$app" build -t "$image" -f - "$ctx" <<'DOCKERFILE'
FROM alpine:3.24
RUN apk add --no-cache composer git unzip \
    php85-ctype php85-tokenizer php85-dom php85-xml php85-xmlwriter
WORKDIR /app
ENTRYPOINT ["composer"]
DOCKERFILE
    trap - EXIT INT TERM
    rm -rf "$ctx"
fi

# Rootless podman maps the host user to a subuid by default, so files created
# in the mounted directory would get a wrong owner. keep-id fixes that.
userns=""
case "$app" in
    *podman) userns="--userns=keep-id" ;;
esac

# Allocate a TTY only when running interactively (e.g. not from CI scripts).
tty=""
if [ -t 0 ] && [ -t 1 ]; then
    tty="-it"
fi

exec "$app" run $tty --rm $userns \
    -v "$dir:/app" -w /app \
    -e COMPOSER_ALLOW_SUPERUSER=1 \
    -e HOME=/tmp \
    -e COMPOSER_HOME=/tmp/composer \
    -e COMPOSER_CACHE_DIR=/tmp/composer/cache \
    "$image" "$@"
