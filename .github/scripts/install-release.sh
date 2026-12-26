#!/bin/sh
# SPDX-FileCopyrightText: 2026 Bjoern Schiessle
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Installs a fresh Nextcloud from the server checkout in $1 and the app from
# the release archive $2, enables the app and checks that it works: the
# release archive has to contain everything the app needs.
set -eu

server=$1
archive=$2

cd "$server"
# a throwaway instance, the password is never used
php occ maintenance:install --database=sqlite --admin-user=admin --admin-pass="$(openssl rand -hex 16)"
tar -xzf "$archive" -C apps
php occ app:enable book_library
php occ app:list --output=json | jq -e '.enabled.book_library' > /dev/null
# the migration ran
php -r '
	require "lib/base.php";
	exit(\OCP\Server::get(\OCP\IDBConnection::class)->tableExists("booklib_books") ? 0 : 1);
'
echo "book_library $(php occ config:app:get book_library installed_version) installed and enabled"
