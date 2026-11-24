<?php

require __DIR__ . '/../src/tools.php';

// Запуск из корня магазина. Несколько воркеров нужны потому, что GET
// держит соединение открытым (список инструментов мог измениться).
// PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8086 mcp/catalog/public/index.php
// Скрипт указан роутером, поэтому и / , и /mcp попадают сюда.

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: text/event-stream');
    $tools = listTools();

    while (true) {
        sleep(1);
        if (listTools() !== $tools) {
            $tools = listTools();
            echo 'data: {"jsonrpc":"2.0","method":"notifications/tools/list_changed"}' . "\n\n";
        }
        echo ": ping\n\n";
        flush();
    }
}

$request = json_decode(file_get_contents('php://input'), true);

if (!is_array($request) || !isset($request['id'])) {
    http_response_code(202);
    exit;
}

$result = match ($request['method']) {
    'initialize' => [
        'protocolVersion' => '2025-06-18',
        'capabilities' => ['tools' => ['listChanged' => true]],
        'serverInfo' => ['name' => 'catalog-mcp', 'version' => '1.0.0'],
    ],
    'tools/list' => ['tools' => listTools()],
    'tools/call' => callTool(
        (string) ($request['params']['name'] ?? ''),
        is_array($request['params']['arguments'] ?? null) ? $request['params']['arguments'] : []
    ),
    default => null,
};

$response = $result === null
    ? ['jsonrpc' => '2.0', 'id' => $request['id'], 'error' => ['code' => -32601, 'message' => 'Method not found']]
    : ['jsonrpc' => '2.0', 'id' => $request['id'], 'result' => $result];

header('Content-Type: application/json');
echo json_encode($response, JSON_UNESCAPED_UNICODE);
