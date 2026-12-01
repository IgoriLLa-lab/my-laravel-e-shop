<?php

declare(strict_types=1);

// Каталог читается из той же БД, что и Laravel.
// GET /api/catalog не используется: на маршруте стоит auth:jwt,
// а CatalogController вызывает класс CatalogViewModel, которого в проекте нет.

function listTools(): array
{
    return json_decode(file_get_contents(__DIR__ . '/tools.json'), true);
}

function callTool(string $name, array $arguments): array
{
    try {
        $data = match ($name) {
            'list_categories' => listCategories(),
            'list_products' => listProducts($arguments),
            'get_product' => getProduct($arguments),
            default => ['error' => "Неизвестный инструмент: $name"],
        };
    } catch (Throwable $e) {
        $data = ['error' => $e->getMessage()];
    }

    return ['content' => [[
        'type' => 'text',
        'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ]]];
}

function listCategories(): array
{
    $rows = shopPdo()->query('SELECT id, name, code FROM categories ORDER BY id')->fetchAll();

    return array_map(static fn (array $row): array => [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'code' => $row['code'],
    ], $rows);
}

function listProducts(array $arguments): array
{
    $sql = 'SELECT ' . productColumns('p') . ' FROM products p';
    $params = [];

    if (array_key_exists('category_id', $arguments) && $arguments['category_id'] !== null && $arguments['category_id'] !== '') {
        if (!is_numeric($arguments['category_id'])) {
            return ['error' => 'category_id должен быть числом'];
        }
        $sql .= ' WHERE p.category_id = :category_id';
        $params['category_id'] = (int) $arguments['category_id'];
    }

    $sql .= ' ORDER BY p.id';
    $statement = shopPdo()->prepare($sql);
    $statement->execute($params);

    return array_map(static fn (array $row): array => mapProduct($row), $statement->fetchAll());
}

function getProduct(array $arguments): array
{
    if (!isset($arguments['id']) || !is_numeric($arguments['id'])) {
        return ['error' => 'Нужен числовой id'];
    }

    $id = (int) $arguments['id'];
    $sql = 'SELECT ' . productColumns('p') . ', p.description, c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE p.id = :id';
    $statement = shopPdo()->prepare($sql);
    $statement->execute(['id' => $id]);
    $row = $statement->fetch();

    if ($row === false) {
        return ['error' => 'Товар не найден', 'id' => $id];
    }

    return mapProduct($row, true);
}

function productColumns(string $alias): string
{
    $new = quoteIdent('new');

    return "$alias.id, $alias.name, $alias.code, $alias.price, $alias.count, $alias.category_id, "
        . "$alias.$new AS is_new, $alias.hit AS is_hit, $alias.recommended AS is_recommended";
}

function mapProduct(array $row, bool $withDetails = false): array
{
    $item = [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'code' => $row['code'],
        'price' => (float) $row['price'],
        'count' => (int) $row['count'],
        'category_id' => (int) $row['category_id'],
        'new' => (int) $row['is_new'] === 1,
        'hit' => (int) $row['is_hit'] === 1,
        'recommended' => (int) $row['is_recommended'] === 1,
    ];

    if ($withDetails) {
        $item['description'] = $row['description'];
        $item['category_name'] = $row['category_name'];
    }

    return $item;
}

function quoteIdent(string $name): string
{
    return shopPdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? '"' . $name . '"'
        : '`' . $name . '`';
}

function shopPdo(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $connection = envValue('DB_CONNECTION', 'sqlite');

    if ($connection === 'sqlite') {
        $database = envValue('DB_DATABASE', shopRoot() . '/database/database.sqlite');
        if ($database !== '' && !str_starts_with($database, '/')) {
            $database = shopRoot() . '/' . $database;
        }
        if (!is_file($database)) {
            throw new RuntimeException("Файл базы не найден: $database. Создай .env и выполни php artisan migrate --seed.");
        }
        $pdo = new PDO('sqlite:' . $database);
    } elseif ($connection === 'mysql' || $connection === 'mariadb') {
        $host = envValue('DB_HOST', '127.0.0.1');
        $port = envValue('DB_PORT', '3306');
        $database = envValue('DB_DATABASE', 'laravel');
        $user = envValue('DB_USERNAME', 'root');
        $password = envValue('DB_PASSWORD', '');
        $pdo = new PDO(
            "mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4",
            $user,
            $password
        );
    } else {
        throw new RuntimeException("DB_CONNECTION=$connection не поддержан. Нужен sqlite или mysql.");
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    return $pdo;
}

function shopRoot(): string
{
    return dirname(__DIR__, 3);
}

function envValue(string $key, ?string $default = null): ?string
{
    $fromProcess = getenv($key);
    if ($fromProcess !== false && $fromProcess !== '') {
        return $fromProcess;
    }

    return shopEnv()[$key] ?? $default;
}

function shopEnv(): array
{
    static $env = null;

    if ($env !== null) {
        return $env;
    }

    $env = [];
    $path = shopRoot() . '/.env';
    if (!is_file($path)) {
        return $env;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $value = trim($value);
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        $env[trim($name)] = $value;
    }

    return $env;
}
