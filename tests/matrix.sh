#!/usr/bin/env bash
# Testy na všech podporovaných verzích PHP v Dockeru (host nemusí mít PHP ani Composer).
#
#   tests/matrix.sh              # 8.1 8.2 8.3 8.4 8.5
#   tests/matrix.sh 8.1 8.5      # jen vybrané
#
# Pro každou verzi: čistá kopie zdrojů (bez vendor/), composer update, composer test
# (PHPStan + Nette Tester) a "smoke" test instalace do cizího projektu přes path repozitář.
set -euo pipefail

cd "$(dirname "$0")/.."
root="$(pwd)"
versions=("$@")
[ ${#versions[@]} -gt 0 ] || versions=(8.1 8.2 8.3 8.4 8.5)
failed=()

for v in "${versions[@]}"; do
	echo "=== PHP $v ==="
	docker build -q --build-arg "PHP=$v" -t "vitals-probe-test:$v" tests/docker >/dev/null
	if docker run --rm -v "$root":/src:ro "vitals-probe-test:$v" bash -euo pipefail -c '
		php -v | head -1
		mkdir /work && cd /src
		tar --exclude=./vendor --exclude=./composer.lock --exclude=./temp --exclude=./.git -cf - . | tar -xf - -C /work
		cd /work
		composer update --no-progress --prefer-dist
		composer test

		echo "--- smoke: composer require do cizího projektu ---"
		mkdir /app && cd /app
		cat > composer.json <<JSON
{
	"repositories": [{"type": "path", "url": "/work", "options": {"symlink": false}}],
	"require": {"tomasskoumal/vitals-probe": "*@dev"}
}
JSON
		composer update --no-progress --prefer-dist
		mkdir log temp www
		vendor/bin/vitals-status --www-dir=www -v
		test -f log/vitals-status.json
		test -f log/.htaccess
		php -r "\$d = json_decode(file_get_contents(\"log/vitals-status.json\"), true, 512, JSON_THROW_ON_ERROR); assert(\$d[\"schema\"] === 1); assert(\$d[\"php\"][\"version\"] === PHP_VERSION); assert(count(\$d[\"composer\"][\"packages\"]) === 1); echo \"smoke OK: \", \$d[\"probe\"], \" na PHP \", \$d[\"php\"][\"version\"], \"\n\";"
		! vendor/bin/vitals-status --log-dir=www --www-dir=www 2>/dev/null
	'; then
		echo "PHP $v: OK"
	else
		echo "PHP $v: SELHALO"
		failed+=("$v")
	fi
done

if [ ${#failed[@]} -gt 0 ]; then
	echo "Selhalo: ${failed[*]}"
	exit 1
fi
echo "Vše prošlo: ${versions[*]}"
