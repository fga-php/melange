set shell := ["bash", "-euo", "pipefail", "-c"]
set positional-arguments

php_version := env("PHP_VERSION", "8.5")
install_pcov := env("INSTALL_PCOV", "0")
php_versions := "8.5 8.6"
deps_modes := "prefer-stable prefer-lowest"

[doc('Run a native just recipe inside the QA container; set PHP_VERSION to choose PHP')]
[group('docker')]
run +args:
    #!/usr/bin/env bash
    set -euo pipefail
    DOCKER_UID="$(id -u)" DOCKER_GID="$(id -g)" \
      PHP_VERSION="{{ php_version }}" INSTALL_PCOV="{{ install_pcov }}" \
      docker compose run --rm --build --quiet-build php just "$@"

[doc('Run PHPUnit for every supported PHP version and dependency mode')]
[group('docker')]
test-all:
    #!/usr/bin/env bash
    set -euo pipefail
    for php in {{ php_versions }}; do
      for mode in {{ deps_modes }}; do
        PHP_VERSION="$php" just docker run test "$mode"
      done
    done

[arg('mode', pattern='prefer-(stable|lowest)')]
[doc('Run coverage on PHP 8.5 inside the QA container')]
[group('docker')]
coverage mode='prefer-stable':
    DOCKER_UID="$(id -u)" DOCKER_GID="$(id -g)" \
      PHP_VERSION=8.5 INSTALL_PCOV=1 \
      docker compose run --rm --build --quiet-build php just coverage {{ mode }}

[doc('Run quality checks on PHP 8.5 and the full test matrix')]
[group('docker')]
qa:
    #!/usr/bin/env bash
    set -euo pipefail
    PHP_VERSION=8.5 just docker run quality
    just docker test-all

[doc('Open a shell in the QA container')]
[group('docker')]
shell:
    DOCKER_UID="$(id -u)" DOCKER_GID="$(id -g)" \
      PHP_VERSION="{{ php_version }}" INSTALL_PCOV="{{ install_pcov }}" \
      docker compose run --rm --build --quiet-build php bash

[doc('Build the QA image')]
[group('docker')]
build:
    PHP_VERSION="{{ php_version }}" INSTALL_PCOV="{{ install_pcov }}" \
      docker compose build php
