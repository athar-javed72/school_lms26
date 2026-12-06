#!/usr/bin/env bash
set -euo pipefail

SMOKE_PUBLIC_URL="${SMOKE_PUBLIC_URL:-http://127.0.0.1}"
SMOKE_INTERNAL_URL="${SMOKE_INTERNAL_URL:-${SMOKE_PUBLIC_URL}}"
SMOKE_HOST_HEADER="${SMOKE_HOST_HEADER:-}"
SMOKE_HEALTH_OUT="${SMOKE_HEALTH_OUT:-}"
SMOKE_ARTISAN_PREFIX="${SMOKE_ARTISAN_PREFIX:-}"
SMOKE_INTERNAL_CURL_PREFIX="${SMOKE_INTERNAL_CURL_PREFIX:-}"
SMOKE_MAX_ATTEMPTS="${SMOKE_MAX_ATTEMPTS:-15}"
SMOKE_SLEEP_SECONDS="${SMOKE_SLEEP_SECONDS:-2}"

CURL_HOST_ARGS=()
if [ -n "${SMOKE_HOST_HEADER}" ]; then
    CURL_HOST_ARGS=(-H "Host: ${SMOKE_HOST_HEADER}")
fi

run_artisan() {
    if [ -n "${SMOKE_ARTISAN_PREFIX}" ]; then
        # shellcheck disable=SC2086
        ${SMOKE_ARTISAN_PREFIX} php "$@"
    else
        php "$@"
    fi
}

run_internal_curl() {
    if [ -n "${SMOKE_INTERNAL_CURL_PREFIX}" ]; then
        # shellcheck disable=SC2086
        ${SMOKE_INTERNAL_CURL_PREFIX} "$@"
    else
        curl "$@"
    fi
}

echo "[1/4] Checking public liveness endpoint ${SMOKE_PUBLIC_URL}/up ..."
up_status="000"
for attempt in $(seq 1 "${SMOKE_MAX_ATTEMPTS}"); do
    up_status="$(curl -sS -o /dev/null -w "%{http_code}" "${CURL_HOST_ARGS[@]}" "${SMOKE_PUBLIC_URL%/}/up" || true)"
    if [ "${up_status}" = "200" ]; then
        break
    fi
    if [ "${attempt}" -lt "${SMOKE_MAX_ATTEMPTS}" ]; then
        sleep "${SMOKE_SLEEP_SECONDS}"
    fi
done

if [ "${up_status}" != "200" ]; then
    echo "FAIL: /up returned HTTP ${up_status} (expected 200)." >&2
    exit 1
fi
echo "PASS: /up returned HTTP 200."

echo "[2/4] Checking internal readiness endpoint ${SMOKE_INTERNAL_URL%/}/internal/health/ready ..."
health_body_file="$(mktemp)"
trap 'rm -f "${health_body_file}"' EXIT

health_raw="$(run_internal_curl -sS -w "\n%{http_code}" "${CURL_HOST_ARGS[@]}" "${SMOKE_INTERNAL_URL%/}/internal/health/ready" || true)"
health_status="$(printf '%s\n' "${health_raw}" | tail -n 1)"
health_body="$(printf '%s\n' "${health_raw}" | sed '$d')"
printf '%s\n' "${health_body}" > "${health_body_file}"

if [ "${health_status}" != "200" ]; then
    echo "FAIL: /internal/health/ready returned HTTP ${health_status} (expected 200)." >&2
    cat "${health_body_file}" >&2 || true
    exit 1
fi

if [ -n "${SMOKE_HEALTH_OUT}" ]; then
    mkdir -p "$(dirname "${SMOKE_HEALTH_OUT}")"
    cp "${health_body_file}" "${SMOKE_HEALTH_OUT}"
fi

health_json="$(cat "${health_body_file}")"
echo "${health_json}" | run_artisan -r '
$raw = stream_get_contents(STDIN);
$data = json_decode($raw, true);
if (! is_array($data)) {
    fwrite(STDERR, "Invalid health JSON.\n");
    exit(1);
}
if (($data["status"] ?? null) !== "ok") {
    fwrite(STDERR, "Health status is not ok.\n");
    exit(1);
}
$phpVersion = (string) ($data["php_version"] ?? "");
if (preg_match("/^8\\.4\\./", $phpVersion) !== 1) {
    fwrite(STDERR, "Expected php_version 8.4.x, got [{$phpVersion}].\n");
    exit(1);
}
$laravelVersion = (string) ($data["laravel_version"] ?? "");
if (preg_match("/^13\\./", $laravelVersion) !== 1) {
    fwrite(STDERR, "Expected laravel_version 13.x, got [{$laravelVersion}].\n");
    exit(1);
}
$required = ["mysql", "redis_cache", "redis_queue", "queue_round_trip", "gotenberg", "private_disk"];
foreach ($required as $check) {
    if (($data["checks"][$check]["status"] ?? null) !== "ok") {
        fwrite(STDERR, "Health check [{$check}] is not ok.\n");
        exit(1);
    }
}
echo "PASS: internal.health.ready ok (Laravel {$laravelVersion}, PHP {$phpVersion}).\n";
'

echo "[3/4] Running queue round trip probe ..."
run_artisan artisan core:smoke-queue --queue=default --timeout=5

echo "[4/4] Running Gotenberg PDF render probe ..."
run_artisan artisan document:smoke-render

echo "All smoke checks passed."
