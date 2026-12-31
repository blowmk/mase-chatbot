#!/usr/bin/env bash
# Testele modulului MASE. Rulează: bash tests/run.sh   (din folderul modulului)
# Orice eșec oprește publicarea unei versiuni noi.
set -euo pipefail
cd "$(dirname "$0")/.."
echo "== sintaxă PHP"
for f in mase-chatbot.php uninstall.php includes/*.php tests/*.php; do php -l "$f" > /dev/null; done
if command -v node > /dev/null; then echo "== sintaxă JavaScript"; node --check assets/widget.js; fi
echo "== versiunea este aceeași peste tot"
V=$(sed -n 's/^ \* Version: *//p' mase-chatbot.php | tr -d '[:space:]')
grep -q "define( 'MASE_VERSION', '$V' );" mase-chatbot.php || { echo "MASE_VERSION diferă de Version: $V"; exit 1; }
grep -q "^Stable tag: $V\$" readme.txt || { echo "Stable tag din readme.txt diferă de $V"; exit 1; }
grep -q "^= $V =\$" readme.txt || { echo "Lipsește secțiunea = $V = din changelog"; exit 1; }
echo "   $V"
run() { echo "== $*"; out=$(php "$@" 2>&1) || { echo "$out"; exit 1; }
	if echo "$out" | grep -E "Warning|Notice|Deprecated|Fatal|EȘEC" > /dev/null; then echo "$out"; exit 1; fi
	echo "$out" | tail -1; }
for m in elementor renderfail; do run tests/test-orar.php $m; done
for m in elementor renderfail alert throw; do run tests/test-index.php $m; done
for m in elementor renderfail throw none; do run tests/test-hooks.php $m; done
for m in elementor renderfail; do run tests/test-english.php $m; done
echo "TOATE TESTELE AU TRECUT"
