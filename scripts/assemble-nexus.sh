#!/usr/bin/env bash
##
# Replace the installed Nexus release with a build of a Nexus commit.
#
# Drexus needs functions of Nexus that no release has yet.

set -eu
[ "${DEBUG-}" = "1" ] && set -x

NEXUS_COMMIT="${NEXUS_COMMIT:-17440c7f8d3d0a136bc9a644800187a26544de85}"

root="$(pwd)"
library="${root}/build/web/libraries/nexus"

mkdir -p "${root}/.artifacts/tmp"
source_dir="$(mktemp -d "${root}/.artifacts/tmp/nexus-build-XXXXXX")"
trap 'rm -rf "${source_dir}"' EXIT

echo "Building Nexus at ${NEXUS_COMMIT}."
git clone --quiet https://github.com/drevops/nexus.git "${source_dir}"
git -C "${source_dir}" checkout --quiet "${NEXUS_COMMIT}"
npm --prefix "${source_dir}" ci --ignore-scripts --no-audit --no-fund
npm --prefix "${source_dir}" run build

rm -rf "${library}/dist"
cp -R "${source_dir}/dist" "${library}/dist"
