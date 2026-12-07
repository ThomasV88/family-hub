#!/usr/bin/env bash
# Usage: scripts/docker-test.sh <compose-project> <command...>
# Runs the command in the `app` service of a throwaway compose project and ALWAYS tears the project down with
# `down -v` (also on INT/TERM), while exiting with the command's own exit code (130/143 on INT/TERM).
set -u

if [ "$#" -lt 2 ]; then
    echo "usage: $0 <compose-project> <command...>" >&2
    exit 64
fi

project="$1"
shift
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
rc=0
torn_down=0

teardown() {
    if [ "$torn_down" -eq 0 ]; then
        torn_down=1
        (cd "$root" && docker compose -p "$project" down -v >/dev/null 2>&1)
    fi
}

on_signal() {
    rc="$1"
    exit "$rc"
}

trap 'teardown' EXIT
trap 'on_signal 130' INT
trap 'on_signal 143' TERM

cd "$root" || exit 1
docker compose -p "$project" run --rm app "$@"
rc=$?

teardown
exit "$rc"
