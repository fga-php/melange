# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [0.5.0] - 2026-12-14

### Changed

- Require `fga-php/fga` `^0.4.0`.
- Implement `evaluateAll()` with `Fga\Evaluation\Batch\BatchRequest`,
  `BatchResult`, and `BatchSemantic` from `fga-php/fga`.

### Fixed

- Validate contextual tuple usersets against `Fga\Subject\userset_relation()`
  returning `null` for malformed identifiers.

## [0.4.0] - 2026-12-07

### Changed

- Rename `Melange\Evaluator` to `Melange\Client`.
- Use the validated core factories for search results and access sets.
- Refined PHPDoc types for SQL helpers, decoded JSON, bulk results, and page metadata.
- The concrete client keeps implementing the capability contracts it supports:
  `Fga\Evaluator`, `Fga\SubjectSearcher`, `Fga\ResourceSearcher`,
  `Fga\Explainer`, `Fga\Expander`, and `Fga\AccessFilter`.

### Breaking

`Melange\Evaluator` is now `Melange\Client`. There is no compatibility alias.

## [0.3.0] - 2026-12-07

### Changed

- Implement the new `fga-php/fga` `0.3.0` contracts:
  `Fga\Evaluator`, `Fga\SubjectSearcher`, `Fga\ResourceSearcher`,
  `Fga\Explainer`, `Fga\Expander`, and `Fga\AccessFilter`.
- Rename `Melange\Checker` to `Melange\Evaluator`.
- Replace `check()`/`checkBulk()` with `evaluate()`/`evaluateAll()`.
- Replace `listObjects()`/`listSubjects()` with
  `searchResources()`/`searchSubjects()`.
- Use `Fga\Subject`, `Fga\Action`, `Fga\Resource`, and
  `Fga\Options\ContextualTuple` instead of `Fga\ObjectRef`.
- Move contextual tuples to `Fga\Options\RequestOptions`.
- Reject ABAC context, entity/action properties, request extensions, and
  unsupported contextual-tuple operations with
  `Fga\Exception\UnsupportedOperation`.
- Add `Melange\Internal\RequestGuard` and `Melange\Internal\SearchResults`.
- Remove `Melange\Internal\list_result()`.

### Breaking

The public API is a clean break. There are no aliases or method shims.

| Before | After |
|---|---|
| `Melange\Checker` | `Melange\Evaluator` |
| `->check($subject, $relation, $object)` | `->evaluate(Fga\Evaluation\request(...))` |
| `->checkBulk($requests)` | `->evaluateAll(Fga\Evaluation\batch(...))` |
| `->listObjects(...)` | `->searchResources(...)` |
| `->listSubjects(...)` | `->searchSubjects(...)` |
| `->explain($subject, $relation, $object)` | `->explain(Fga\Evaluation\request(...))` |
| `->expand($object, $relation)` | `->expand(Fga\Expand\request(...))` |
| `->accessSet($subject, $relation, $type)` | `->accessSet(Fga\Subject, Fga\Action, Fga\ResourceType)` |

## [0.2.0] - 2026-12-02

### Changed

- Consume `fga-php/fga` `^0.2.0` and its PSL-style module API.
- Reorganized the driver into PSL-style modules:
  - `Melange\Config\Config` and `Melange\Config\of()`.
  - `Melange\Internal\QueryExecutor` and `Melange\Internal\ContextualTuples`.
  - `Melange\Internal\Sql` for identifier, literal, and array helpers.
  - `Melange\Internal` for JSON decoding, list results, and SQLSTATE mapping.
- Added `src/bootstrap.php` and Composer `files` autoloading for module functions.
- Kept `Melange\Checker` as the root service class.

### Breaking

The public API is a clean break. There are no aliases or method shims.

| Before | After |
|---|---|
| `Melange\Config` | `Melange\Config\Config` |
| `new Config(...)` | `Melange\Config\of(...)` |
| `Config::function()` | `Melange\Config\function_name()` |
| `Config::accessibleFunction()` | `Melange\Config\accessible_function()` |
| `Melange\QueryExecutor` | `Melange\Internal\QueryExecutor` |
| `Melange\ContextualTuples` | `Melange\Internal\ContextualTuples` |
| `Melange\quoted_identifier()` | `Melange\Internal\Sql\quoted_identifier()` |
| `Melange\qualified_identifier()` | `Melange\Internal\Sql\qualified_identifier()` |
| `Melange\quoted_literal()` | `Melange\Internal\Sql\quoted_literal()` |
| `Melange\postgres_array()` | `Melange\Internal\Sql\postgres_array()` |
| `Melange\decode_json()` | `Melange\Internal\decode_json()` |
| `Melange\decode_trace()` | `Melange\Internal\decode_trace()` |
| `Melange\decode_userset_tree()` | `Melange\Internal\decode_userset_tree()` |
| `Melange\list_result()` | `Melange\Internal\list_result()` |
| `Melange\sql_state()` | `Melange\Internal\sql_state()` |
| `Melange\map_exception()` | `Melange\Internal\map_exception()` |
| `Fga\ObjectRef` | `Fga\ObjectRef\ObjectRef` |
| `Fga\ObjectRef::of()` | `Fga\ObjectRef\of()` |
| `Fga\ContextualTuple` | `Fga\Check\ContextualTuple` |
| `new ContextualTuple(...)` | `Fga\Check\contextual_tuple(...)` |
| `Fga\CheckRequest` | `Fga\Check\CheckRequest` |
| `new CheckRequest(...)` | `Fga\Check\request(...)` |
| `Fga\AccessFilter` | stays `Fga\AccessFilter` |
| `Fga\Checker` | stays `Fga\Checker` |

## [0.1.0] - 2026-11-30

### Added

- PDO-based `MelangeChecker` for checks, bulk checks, lists, explain, and expand.
- Contextual tuple support through a temporary `melange_tuples` view.
- PostgreSQL schema qualification and `accessible_*` function selection.
- Typed SQLSTATE error mapping.
- PostgreSQL integration test suite with the pinned Melange CLI.
