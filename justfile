set shell := ["bash", "-euo", "pipefail", "-c"]
set minimum-version := "1.59.0"

mod docker 'docker.just'

reporting_format := if env("CI", "") != "" { "github" } else { "rich" }

default:
    @just --list

[private]
_prepare:
    @mkdir -p var

# ------------------------------------------------------------------ setup

[arg('mode', pattern='prefer-(stable|lowest)')]
[doc('Install dependencies for the current PHP; mode is prefer-stable or prefer-lowest')]
[group('setup')]
install mode='prefer-stable': _prepare
    composer update --no-interaction --prefer-dist --no-progress --prefer-stable {{ if mode == "prefer-lowest" { "--prefer-lowest" } else { "" } }}

[doc('Resolve the highest stable dependencies for the current PHP')]
[group('setup')]
update: (install "prefer-stable")

[doc('Run an arbitrary Composer command')]
[group('setup')]
composer +args: _prepare
    composer {{ args }}

# ---------------------------------------------------------------- quality
# Quality checks are intended for PHP 8.5. The Docker module pins that
# version; native runs use the PHP that is currently active.

[doc('Check formatting with Mago')]
[group('quality')]
fmt-check: _prepare (install "prefer-stable")
    vendor/bin/mago fmt --check

[doc('Lint with Mago')]
[group('quality')]
lint: _prepare (install "prefer-stable")
    vendor/bin/mago lint --minimum-fail-level warning --reporting-format {{ reporting_format }}

[doc('Analyze with Mago')]
[group('quality')]
analyze: _prepare (install "prefer-stable")
    vendor/bin/mago analyze --minimum-fail-level warning --reporting-format {{ reporting_format }}

[doc('Run architectural guard rules')]
[group('quality')]
guard: _prepare (install "prefer-stable")
    vendor/bin/mago guard --reporting-format {{ reporting_format }}

[doc('Check Rector diffs')]
[group('quality')]
rector: _prepare (install "prefer-stable")
    vendor/bin/rector process --dry-run --no-progress-bar

[doc('Validate composer.json')]
[group('quality')]
validate: _prepare
    composer validate --strict

[doc('Run every quality check on the current PHP')]
[group('quality')]
quality: fmt-check lint analyze guard rector validate

# ------------------------------------------------------------------ tests

[arg('mode', pattern='prefer-(stable|lowest)')]
[doc('Run PHPUnit on the current PHP')]
[group('tests')]
test mode='prefer-stable': _prepare (install mode)
    vendor/bin/phpunit

[arg('mode', pattern='prefer-(stable|lowest)')]
[doc('Run PHPUnit with a filter on the current PHP')]
[group('tests')]
test-filter filter mode='prefer-stable': _prepare (install mode)
    vendor/bin/phpunit --filter "{{ filter }}"

[arg('mode', pattern='prefer-(stable|lowest)')]
[doc('Run PHPUnit for one file on the current PHP')]
[group('tests')]
test-file file mode='prefer-stable': _prepare (install mode)
    vendor/bin/phpunit "{{ file }}"

[doc('Run PHPUnit on the current PHP with both dependency modes')]
[group('tests')]
test-modes: (test "prefer-stable") (test "prefer-lowest")

[arg('mode', pattern='prefer-(stable|lowest)')]
[doc('Run coverage on the current PHP')]
[group('tests')]
coverage mode='prefer-stable': _prepare (install mode)
    vendor/bin/phpunit --coverage-text

# --------------------------------------------------------------------- qa

[doc('Run quality checks and both dependency modes on the current PHP')]
[group('qa')]
qa: quality test-modes

# -------------------------------------------------------------------- fix

[doc('Format with Mago')]
[group('fix')]
fmt: _prepare (install "prefer-stable")
    vendor/bin/mago fmt

[doc('Apply Mago fixes and formatting')]
[group('fix')]
fix: _prepare (install "prefer-stable")
    bash -lc 'set -e; vendor/bin/mago analyze --fix; vendor/bin/mago lint --fix; vendor/bin/mago fmt'

[doc('Apply Rector changes')]
[group('fix')]
rector-fix: _prepare (install "prefer-stable")
    vendor/bin/rector process --no-progress-bar

# ------------------------------------------------------------------ local

[doc('Check the justfile and Docker module formatting')]
[group('local')]
just-check:
    just --fmt --check
    just --fmt --check --justfile docker.just

[confirm('Remove vendor, var, and caches?')]
[doc('Remove vendor, var, and caches')]
[group('local')]
clean:
    rm -rf vendor var .phpunit.cache .composer-cache
