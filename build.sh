#!/bin/sh
# Builds the release zip. PrestaShop needs the module folder (springedgesms/) as the zip's top folder.
# dist/springedgesms.zip is used by the Docker tests; dist/springedgesms-<version>.zip is the release asset.
set -e
cd "$(dirname "$0")"
VERSION=$(sed -n "s/.*\$this->version = '\([0-9.]*\)'.*/\1/p" springedgesms/springedgesms.php | head -1)
rm -rf dist && mkdir -p dist
zip -qrX dist/springedgesms.zip springedgesms -x '*.DS_Store'
cp dist/springedgesms.zip "dist/springedgesms-$VERSION.zip"
unzip -l "dist/springedgesms-$VERSION.zip"
