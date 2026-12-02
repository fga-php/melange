# Contributing

## Requirements

- PHP 8.5 or 8.6 with Composer 2
- PostgreSQL 14+
- The [Melange CLI](https://melange.sh) v0.11.0 (`melange` on `PATH`)
- [just](https://github.com/casey/just) 1.59 or newer
- Docker and Docker Compose (optional; no local PHP is required)

Both PHP versions are supported. Quality checks run on PHP 8.5.

## Setup

```bash
git clone https://github.com/fga-php/melange.git
cd melange
just install
```

With Docker, the compose file starts PostgreSQL and installs the Melange CLI in the QA image:

```bash
just docker run install
just docker test-all
```

The test database defaults to
`postgresql://laravel:secret@postgres:5432/fga_test`; override `FGA_TEST_DATABASE_URL`
for a native database.

## Commands

| Command | Description |
| --- | --- |
| `just test [mode]` | Run PHPUnit (`prefer-stable` or `prefer-lowest`). Needs PostgreSQL and Melange. |
| `just quality` | Format, lint, analyze, guard, Rector, and validate. |
| `just qa` | Quality checks and both dependency modes. |
| `just docker test-all` | PHPUnit on PHP 8.5 and 8.6, both dependency modes. |
| `just docker qa` | Full Docker QA matrix. |
| `just coverage` | Run coverage with PCOV. |
| `just fix` | Apply Mago fixes and formatting. |

## Guidelines

- Every PHP file starts with `declare(strict_types=1);`.
- Follow the Mago PER-CS formatter; run `just fmt`.
- Keep the driver independent from Laravel.
- Use PSL-style modules: each concept lives in its own namespace with a
  `functions.php` file. Functions are loaded by `src/bootstrap.php`.
- Keep the public service at the root (`Melange\Checker`). Put configuration,
  SQL helpers, query execution, and wire decoding in their modules under
  `Melange\Config` and `Melange\Internal`.
- Use functions for stateless constructors, parsers, predicates, and
  transformers. Keep methods for stateful services and interface contracts.
- Public module functions use `snake_case`; classes use `PascalCase`; methods
  use `camelCase`.
- Omit the module name from function names when the namespace already provides
  it. Keep type qualifiers when several types share a module.
- Annotate public API with `@api` and implementation details with `@internal`.
- Use `namespace\func()` for same-module calls and namespace imports such as
  `Config\function_name()` for sibling modules.
- Functional factories require public constructors. Put validation in the
  constructor, not in a private factory.
- Tests mirror the module layout under `tests/Unit`.
- Prefer PHP 8.4/8.5 idioms: `new Foo()->bar()`, `#[\Override]`,
  `#[\NoDiscard]` on important results, native `array_*` helpers, and `|>`
  only when it clarifies a chain.
- Add integration tests for SQL behavior and unit tests for pure helpers.
- Do not commit `composer.lock`, `vendor/`, `var/`, or `.composer-cache/`.

## License

MIT. By contributing, you agree that your contributions are licensed under
the same terms as the project.
