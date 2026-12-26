#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."

umask 077
set -o noclobber

if [[ ! -e .env.jitsi && ! -L .env.jitsi ]]; then
    jicofo_password=$(openssl rand -hex 32)
    jvb_password=$(openssl rand -hex 32)
    sed -e "s/^JITSI_JICOFO_PASSWORD=.*/JITSI_JICOFO_PASSWORD=${jicofo_password}/" \
        -e "s/^JITSI_JVB_PASSWORD=.*/JITSI_JVB_PASSWORD=${jvb_password}/" \
        .env.jitsi.example > .env.jitsi
    printf '%s\n' 'Created .env.jitsi with separate service passwords.'
fi

if [[ ! -e .env.jitsi.auth && ! -L .env.jitsi.auth ]]; then
    jwt_secret=$(openssl rand -hex 32)
    printf 'JWT_APP_SECRET=%s\n' "$jwt_secret" > .env.jitsi.auth
    printf '%s\n' 'Created .env.jitsi.auth for LMS and Prosody.'
fi
