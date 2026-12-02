# FGA Melange PHP

A PDO client for [Melange](https://melange.sh), the PostgreSQL-native authorization engine
that compiles OpenFGA schemas into SQL functions.

- No HTTP service and no tuple synchronization.
- Works with any PDO PostgreSQL connection, including Laravel's.
- Checks see uncommitted changes in the current transaction.
- Contextual tuples temporarily shadow `melange_tuples` on the same connection.
- Cursor pagination, explain traces, and OpenFGA-shaped expand trees.

## Installation

```bash
composer require fga-php/melange
```

Requirements: PHP 8.5 or 8.6, `pdo_pgsql`, PostgreSQL 14+, and a database migrated with
`melange migrate` (or the SQL files from `melange generate migration`).

## Usage

```php
use Fga;
use Melange;

$checker = new Melange\Checker($pdo);

$allowed = $checker->check(
    Fga\ObjectRef\of('user', 'alice'),
    'can_read',
    Fga\ObjectRef\of('document', '123'),
);
```

Object references can also be parsed from the wire format:

```php
Fga\ObjectRef\parse('user:alice');
Fga\ObjectRef\parse('document:123');
```

### Custom database schema

```php
use Melange;

$checker = new Melange\Checker($pdo, Melange\Config\of(databaseSchema: 'authz'));
```

The schema also has to be on the connection's `search_path`, because the
generated function bodies resolve `melange_tuples` through it.

### Contextual tuples

```php
use Fga;

$allowed = $checker->check(
    Fga\ObjectRef\of('user', 'alice'),
    'can_read',
    Fga\ObjectRef\of('document', '123'),
    [
        Fga\Check\contextual_tuple(
            Fga\ObjectRef\of('user', 'alice'),
            'ip_allowed',
            Fga\ObjectRef\of('network', 'office'),
        ),
    ],
);
```

### Filtering a query

`Melange\Checker` implements `Fga\AccessFilter`:

```php
$set = $checker->accessSet(
    Fga\ObjectRef\of('user', 'alice'),
    'can_read',
    'document',
);

$pdo->query("SELECT * FROM documents WHERE id::text IN ({$set->sql})");
```

Pass `accessibleFunctions` to `Melange\Config\of()` to use the inlined
`accessible_{type}_{relation}` functions instead of `accessible_objects`:

```php
Melange\Config\of(
    accessibleFunctions: [
        'document.can_read' => 'accessible_document_can_read',
    ],
);
```

## Errors

All exceptions implement `Fga\Exception\FgaException`. SQLSTATE `M2002`
(`ResolutionTooComplex`), `M2003` (`RelationNotExposed`), and `42883`
(`MissingFunction`) map to typed exceptions.

## Testing

The package uses PSL JSON and Type for the wire data returned by the generated
functions. The integration suite runs against PostgreSQL and installs the functions
with the Melange CLI. The Docker image includes the pinned CLI.

```bash
just docker test-all
```

## License

MIT. See [LICENSE](LICENSE).
