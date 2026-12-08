#!/usr/bin/env bash
# Genera las versiones minificadas (.min.js / .min.css) de los assets del modal.
# Requiere Node (usa npx: terser y csso-cli). Ejecutar desde la raíz del plugin tras editar los assets.
set -euo pipefail
cd "$(dirname "$0")/.."
npx --yes terser assets/js/mp-modal.js --compress --mangle -o assets/js/mp-modal.min.js
npx --yes csso-cli assets/css/mp-modal.css -o assets/css/mp-modal.min.css
echo "OK: assets minificados."
