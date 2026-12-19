#!/usr/bin/env bash
##
# Installs the Nexus library into the assembled site.
#
# Downloads a pinned Nexus release archive, checks it against its SHA-256 sum
# and extracts it into 'build/web/libraries/nexus'.
#
# shellcheck disable=SC2015

set -euo pipefail
[ "${DEBUG-}" = "1" ] && set -x || true

NEXUS_VERSION="1.1.0"
NEXUS_SHA256="cd4196c07245273dc80a2b051fea838ad26b826a0aae2ac6587353a7138edbb0"
NEXUS_DIR="build/web/libraries/nexus"

# Only a completed extraction writes the marker, so a partial or older
# installation never matches it.
release_marker="${NEXUS_DIR}/.release"
release="${NEXUS_VERSION} ${NEXUS_SHA256}"

if [ -f "${release_marker}" ] && [ "$(cat "${release_marker}")" = "${release}" ]; then
  echo "Nexus ${NEXUS_VERSION} is already installed in ${NEXUS_DIR}."
  exit 0
fi

archive_dir="build/.nexus-download"
rm -rf "${archive_dir}"
mkdir -p "${archive_dir}"
trap 'rm -rf "${archive_dir}"' EXIT
archive="${archive_dir}/nexus-${NEXUS_VERSION}.tar.gz"

echo "Downloading Nexus ${NEXUS_VERSION}."
curl -fsSL --retry 3 -o "${archive}" "https://github.com/drevops/nexus/releases/download/${NEXUS_VERSION}/nexus-${NEXUS_VERSION}.tar.gz"

if command -v sha256sum >/dev/null 2>&1; then
  actual_sha256="$(sha256sum "${archive}" | cut -d' ' -f1)"
else
  actual_sha256="$(shasum -a 256 "${archive}" | cut -d' ' -f1)"
fi

if [ "${actual_sha256}" != "${NEXUS_SHA256}" ]; then
  echo "Nexus ${NEXUS_VERSION} archive has SHA-256 ${actual_sha256}, expected ${NEXUS_SHA256}." >&2
  exit 1
fi

staging_dir="${archive_dir}/nexus"
mkdir -p "${staging_dir}"
tar -xzf "${archive}" -C "${staging_dir}"
echo "${release}" > "${staging_dir}/.release"

rm -rf "${NEXUS_DIR}"
mkdir -p "$(dirname "${NEXUS_DIR}")"
mv "${staging_dir}" "${NEXUS_DIR}"

echo "Installed Nexus ${NEXUS_VERSION} into ${NEXUS_DIR}."
