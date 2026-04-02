<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/iol_client.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input || empty($input['action'])) {
        throw new RuntimeException('Acción no especificada');
    }

    $action = $input['action'];

    switch ($action) {
        case 'get':
            $config = getConfig();
            echo json_encode([
                'iol' => [
                    'username' => $config['iol']['username'],
                    'hasPassword' => !empty($config['iol']['password']),
                ],
                'db' => [
                    'host' => $config['db']['host'],
                    'port' => $config['db']['port'],
                    'database' => $config['db']['database'],
                    'username' => $config['db']['username'],
                    'hasPassword' => !empty($config['db']['password']),
                ],
                'tokenActive' => !empty($config['token']['access_token']) && $config['token']['expires_at'] > time(),
            ]);
            break;

        case 'save_iol':
            if (empty($input['username']) || empty($input['password'])) {
                throw new RuntimeException('Usuario y contraseña son requeridos');
            }

            // Intentar login para validar credenciales
            $tokenData = IOLClient::login($input['username'], $input['password']);

            // Guardar credenciales y token
            saveConfig([
                'iol' => [
                    'username' => trim($input['username']),
                    'password' => trim($input['password']),
                ],
            ]);
            saveToken($tokenData);

            echo json_encode(['ok' => true, 'message' => 'Credenciales IOL guardadas y validadas']);
            break;

        case 'save_db':
            $dbConfig = [
                'host' => trim($input['host'] ?? 'localhost'),
                'port' => (int)($input['port'] ?? 3306),
                'database' => trim($input['database'] ?? ''),
                'username' => trim($input['username'] ?? 'root'),
                'password' => $input['password'] ?? '',
            ];

            if (empty($dbConfig['database'])) {
                throw new RuntimeException('El nombre de la base de datos es requerido');
            }

            // Testear conexión
            testDbConnection($dbConfig);

            saveConfig(['db' => $dbConfig]);
            echo json_encode(['ok' => true, 'message' => 'Conexión a MySQL guardada y validada']);
            break;

        case 'test_iol':
            $config = getConfig();
            if (empty($config['iol']['username']) || empty($config['iol']['password'])) {
                throw new RuntimeException('No hay credenciales IOL configuradas');
            }
            IOLClient::login($config['iol']['username'], $config['iol']['password']);
            echo json_encode(['ok' => true, 'message' => 'Conexión a IOL exitosa']);
            break;

        case 'test_db':
            $config = getConfig();
            if (empty($config['db']['database'])) {
                throw new RuntimeException('No hay base de datos configurada');
            }
            testDbConnection($config['db']);
            echo json_encode(['ok' => true, 'message' => 'Conexión a MySQL exitosa']);
            break;

        default:
            throw new RuntimeException("Acción desconocida: {$action}");
    }

} catch (RuntimeException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (PDOException $e) {
    http_response_code(400);
    echo json_encode(['error' => 'Error de conexión MySQL: ' . $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error interno del servidor']);
}
