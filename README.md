# FGA Melange PHP

A PDO client for [Melange](https://melange.sh), the PostgreSQL-native authorization engine
that compiles OpenFGA schemas into SQL functions.

- No HTTP service and no tuple synchronization.
- Works with any PDO PostgreSQL connection, including Laravel's.
- Evaluations see uncommitted changes in the current transaction.
- Contextual tuples temporarily shadow `melange_tuples` on the same connection.
- Cursor pagination, explain traces, expand trees, and SQL access filters.

## Installation

```bash
composer require fga-php/melange
```

Requirements: PHP 8.5 or 8.6, `pdo_pgsql`, PostgreSQL 14+, and a database
migrated with `melange migrate` (recommended) or with SQL files from
`melange generate migration` (advanced: commit the generated SQL).

## Usage

```php
use Fga;
use Melange;

$client = new Melange\Client($pdo);

$decision = $client->evaluate(Fga\Evaluation\request(
    Fga\Subject\of('user', 'alice'),
    Fga\Action\of('can_read'),
    Fga\Resource\of('document', '123'),
));

$decision->allowed; // true or false
$decision->context;  // reasons/obligations, if provided
```

### Batch evaluations

```php
$result = $client->evaluateAll(Fga\Evaluation\Batch\request([
    Fga\Evaluation\of(
        Fga\Subject\of('user', 'alice'),
        Fga\Action\of('can_read'),
        Fga\Resource\of('document', '1'),
    ),
    Fga\Evaluation\of(
        Fga\Subject\of('user', 'bob'),
        Fga\Action\of('can_write'),
        Fga\Resource\of('document', '1'),
    ),
]));
```

`DenyOnFirstDeny` and `PermitOnFirstPermit` are also supported. They return a truncated
result list at the short-circuit point.

### Contextual tuples

```php
$alice = Fga\Subject\of('user', 'alice');
$document = Fga\Resource\of('document', '123');

$decision = $client->evaluate(Fga\Evaluation\request(
    $alice,
    Fga\Action\of('can_read'),
    $document,
    options: Fga\Options\of([
        Fga\Options\contextual_tuple($alice, 'editor', $document),
    ]),
));
```

Contextual tuples are supported on evaluation, batch evaluation, and both search
operations. They are rejected on explain, expand, and access filters, where the
generated SQL API does not support them.

### Searching

```php
$result = $client->searchResources(Fga\Search\resource_request(
    Fga\Subject\of('user', 'alice'),
    Fga\Action\of('can_read'),
    Fga\Resource\type('document'),
    page: Fga\Page\request(limit: 50),
));

foreach ($result->results as $resource) {
    echo $resource->id;
}

$next = $result->page?->nextCursor; // '' means end, null means no page object
```

`Melange\Client` also implements `Fga\SubjectSearcher` through `searchSubjects()`. It
does not implement `Fga\ActionSearcher`.

### Custom database schema

```php
$client = new Melange\Client($pdo, Melange\Config\of(databaseSchema: 'authz'));
```

The schema also has to be on the connection's `search_path`, because the generated
function bodies resolve `melange_tuples` through it.

### Explain and expand

```php
$trace = $client->explain(Fga\Evaluation\request(
    Fga\Subject\of('user', 'alice'),
    Fga\Action\of('can_read'),
    Fga\Resource\of('document', '1'),
));

$tree = $client->expand(Fga\Expand\request(
    Fga\Resource\of('document', '1'),
    Fga\Action\of('viewer'),
));
```

### Filtering a query

`Melange\Client` implements `Fga\AccessFilter`:

```php
$set = $client->accessSet(
    Fga\Subject\of('user', 'alice'),
    Fga\Action\of('can_read'),
    Fga\Resource\type('document'),
);

$pdo->query("SELECT * FROM documents WHERE id::text IN ({$set->sql})", $set->bindings);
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

### Unsupported request features

Melange has no ABAC context, entity/action properties, request extensions, or
action search. Passing those features throws `Fga\Exception\UnsupportedOperation`
instead of silently ignoring them.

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
