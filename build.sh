#!/bin/sh
# Makes the two files to upload to WordPress, in the dist folder.
set -e
cd "$(dirname "$0")"
mkdir -p dist
rm -f dist/1-fiscal-lens-core-plugin.zip dist/2-fiscal-lens-theme.zip
zip -qr dist/1-fiscal-lens-core-plugin.zip fiscal-lens-core
zip -qr dist/2-fiscal-lens-theme.zip fiscal-lens
ls -l dist
