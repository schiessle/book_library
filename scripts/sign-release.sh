#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Bjoern Schiessle
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Signs a release for the Nextcloud App Store, without the private key ever
# leaving this machine.
#
# Downloads the archive of a GitHub release, checks it against its SHA-256
# checksum and that it contains the version, signs it with the private key
# and checks the signature with the certificate. It prints the download link
# and the signature to paste into the upload form on apps.nextcloud.com.
#
# Usage: scripts/sign-release.sh <version> [private key] [certificate]
#   private key   default: ~/.nextcloud/certificates/book_library.key
#   certificate   default: the private key's path with .crt instead of .key
set -euo pipefail

app=book_library
repository=schiessle/book_library

version=${1:-}
if [[ ! $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
	echo "Usage: $0 <version, e.g. 1.1.0> [private key] [certificate]" >&2
	exit 1
fi
key=${2:-$HOME/.nextcloud/certificates/$app.key}
certificate=${3:-${key%.key}.crt}
if [[ ! -r $key ]]; then
	echo "Cannot read the private key $key" >&2
	exit 1
fi

archive=$app-$version.tar.gz
url=https://github.com/$repository/releases/download/v$version/$archive
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

echo "Downloading $url" >&2
curl --fail --silent --show-error --location --output "$work/$archive" "$url"
curl --fail --silent --show-error --location --output "$work/$archive.sha256" "$url.sha256"
(cd "$work" && sha256sum --check --quiet "$archive.sha256") >&2

# the App Store reads the version from the info.xml in the archive
info=$(tar --extract --gzip --to-stdout --file "$work/$archive" "$app/appinfo/info.xml" 2> /dev/null || true)
if [[ $info != *"<version>$version</version>"* ]]; then
	echo "$archive does not contain $app/appinfo/info.xml with version $version" >&2
	exit 1
fi

openssl dgst -sha512 -sign "$key" -out "$work/signature" "$work/$archive"

if [[ -r $certificate ]]; then
	openssl x509 -in "$certificate" -noout -pubkey > "$work/public.pem"
	if ! openssl dgst -sha512 -verify "$work/public.pem" -signature "$work/signature" "$work/$archive" > /dev/null 2>&1; then
		echo "The signature does not match the certificate $certificate: wrong private key?" >&2
		exit 1
	fi
	echo "Checked the signature with $certificate" >&2
else
	echo "No certificate at $certificate, the signature is not checked" >&2
fi

echo
echo "Download link:"
echo "$url"
echo
echo "Signature:"
openssl base64 -A -in "$work/signature"
echo
