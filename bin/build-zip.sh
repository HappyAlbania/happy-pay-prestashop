#!/usr/bin/env bash
# Builds dist/happypay.zip from the last commit. PrestaShop needs the folder name "happypay" in it.
# .gitattributes lists the files that are left out (export-ignore).
set -euo pipefail

cd "$(dirname "$0")/.."

mkdir -p dist
git archive --format=zip --prefix=happypay/ --output=dist/happypay.zip HEAD
echo "dist/happypay.zip"
