#!/bin/sh
set -eu
cd "$(dirname "$0")/.."

build_chunk() {
  out="$1"; shift
  {
    printf "'use strict';\n"
    for file in "$@"; do cat "$file"; printf '\n'; done
  } > "$out"
}

# Core is always loaded. Page modules are lazy-loaded by route.
{
  printf "'use strict';\n"
  tail -n +3 assets/src/00-core.js
  for file in assets/src/01-guide-dashboard.js assets/src/01-accounts.js assets/src/01-rmks-ui.js assets/src/08-global.js; do
    cat "$file"
    printf '\n'
  done
} > assets/app.js

build_chunk assets/app-out.js assets/src/02-out.js assets/src/03-new-out.js
build_chunk assets/app-print.js assets/src/06-print-batches.js
build_chunk assets/app-in.js assets/src/04-in-eb.js assets/src/05-addresses.js assets/src/10-requests.js
build_chunk assets/app-settings.js assets/src/07-settings.js
build_chunk assets/app-admin.js assets/src/09-system.js

# CSS is assembled from small, ordered modules. Do not edit assets/app.css directly.
cat assets/src/css/00-base.css assets/src/css/10-frame.css assets/src/css/20-guide.css assets/src/css/30-theme.css assets/src/css/40-components.css assets/src/css/50-responsive.css assets/src/css/60-templates-settings.css assets/src/css/70-inventory-queue.css > assets/app.css

# Guard the standalone guide asset against accidental docs overwrite.
if ! grep -q 'QSL_GUIDE_HTML' assets/guide.js; then
  echo 'assets/guide.js is not a guide bundle' >&2
  exit 1
fi
if command -v node >/dev/null 2>&1; then
  node --check assets/app.js
  node --check assets/app-out.js
  node --check assets/app-print.js
  node --check assets/app-in.js
  node --check assets/app-settings.js
  node --check assets/app-admin.js
  node --check assets/guide.js
fi
