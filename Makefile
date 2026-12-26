# SPDX-FileCopyrightText: 2026 Bjoern Schiessle
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Builds the release archive of the app:
#
#   make appstore   build the frontend and package the app
#   make package    package the app from the current build (no rebuild)
#   make clean      remove the build directory
#
# The archive contains a folder book_library with what the app needs at
# runtime, the format of the Nextcloud app store. It is written to
# build/artifacts/book_library-<version>.tar.gz, with a SHA-256 checksum.
# Needs Node.js and npm (see package.json) and GNU tar.

app_name := book_library
version := $(shell sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml)
build_dir := $(CURDIR)/build
source_dir := $(build_dir)/source/$(app_name)
artifact := $(build_dir)/artifacts/$(app_name)-$(version).tar.gz

# what the app needs at runtime
app_files := appinfo css img js l10n lib templates LICENSES CHANGELOG.md README.md

# the commit time, so building the same commit twice gives the same archive
source_date := $(shell git log -1 --format=%ct 2>/dev/null || date +%s)

.PHONY: all appstore build package clean

all: appstore

appstore: build package

build:
	npm ci
	npm run build

package:
	@test -n "$(version)" || (echo "No version found in appinfo/info.xml" && exit 1)
	@test -f js/$(app_name)-main.mjs || (echo "The frontend is not built, run 'make build' or 'make appstore'" && exit 1)
	rm -rf $(build_dir)/source $(artifact) $(artifact).sha256
	mkdir -p $(source_dir) $(dir $(artifact))
	cp -r $(app_files) $(source_dir)/
	# source maps are only needed for debugging and make up most of the size
	find $(source_dir)/js -name '*.map' -delete
	tar --sort=name --owner=0 --group=0 --numeric-owner --mtime=@$(source_date) \
		-cf - -C $(build_dir)/source $(app_name) | gzip -9 -n > $(artifact)
	cd $(dir $(artifact)) && sha256sum $(notdir $(artifact)) > $(notdir $(artifact)).sha256
	@echo "Created $(artifact) ($$(du -h $(artifact) | cut -f1))"

clean:
	rm -rf $(build_dir)
