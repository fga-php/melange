# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Changed

- Relicensed the package under the MIT License.
- Adopted PHP 8.5 idioms: `#[\Override]`, `#[\NoDiscard]` on checker results,
  `array_find_key()` / `array_map()`, `array_last()`, and pipe expressions
  for JSON decoding.
- Install `fga-php/fga` `^0.1.1` from Packagist instead of a local path repository.
- Renamed the driver namespace from `Fga\Melange` to `Melange` and the main
  classes to `Melange\Checker` and `Melange\Config`.
- Flattened `src/` and replaced static support helpers with Composer-loaded
  functions in `src/functions.php`.
- Adopted PSL JSON and Type for the JSONB returned by the generated functions.

## [0.1.0] - 2026-11-30

### Added

- PDO-based `MelangeChecker` for checks, bulk checks, lists, explain, and expand.
- Contextual tuple support through a temporary `melange_tuples` view.
- PostgreSQL schema qualification and `accessible_*` function selection.
- Typed SQLSTATE error mapping.
- PostgreSQL integration test suite with the pinned Melange CLI.
