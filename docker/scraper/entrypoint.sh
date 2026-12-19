#!/bin/bash
set -e

# The browser of a store sometimes only answers a browser with a window, and a
# window needs a display. The image has Xvfb, so the image starts one.
if ! pgrep -x Xvfb >/dev/null 2>&1; then
    Xvfb :99 -screen 0 1920x1080x24 -nolisten tcp >/dev/null 2>&1 &

    for _ in $(seq 1 20); do
        pgrep -x Xvfb >/dev/null 2>&1 && break
        sleep 0.2
    done
fi

exec /docker-entrypoint-api.sh "$@"
