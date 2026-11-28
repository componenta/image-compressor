#!/usr/bin/env bash
# Source in a Linux benchmark step. Keep JPEG's single-threaded native path on
# the same allowed logical CPU for both revisions without changing other codecs.
affinity="$(taskset -pc "$$")"
allowed="${affinity##*: }"
first="${allowed%%,*}"
jpeg_cpu="${first%%-*}"
if [[ ! "$jpeg_cpu" =~ ^[0-9]+$ ]]; then
  echo "Cannot determine a permitted benchmark CPU: $affinity" >&2
  return 1
fi
taskset -c "$jpeg_cpu" true
echo "JPEG benchmark CPU: $jpeg_cpu (available: $allowed)"
benchmark_php() {
  local target="$1"
  shift
  if [[ "$target" == jpeg ]]; then
    taskset -c "$jpeg_cpu" php "$@"
  else
    php "$@"
  fi
}
