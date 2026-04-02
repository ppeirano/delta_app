<?php

define('CONFIG_FILE', __DIR__ . '/config.json');

function getConfig(): array {
    if (!file_exists(CONFIG_FILE)) {
        return getDefaultConfig();
    }
    $data = json_decode(file_get_contents(CONFIG_FILE), true);
    if (!is_array($data)) {
        return getDefaultConfig();
    }
    return array_replace_recursive(getDefaultConfig(), $data);
}

function saveConfig(array $data): void {
    $current = getConfig();
    $merged = array_replace_recursive($current, $data);
    file_put_contents(CONFIG_FILE, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function getDefaultConfig(): array {
    return [
        'iol' => [
            'username' => '',
            'password' => '',
        ],
        'db' => [
            'host' => 'localhost',
            'port' => 3306,
            'database' => '',
            'username' => 'root',
            'password' => '',
        ],
        'token' => [
            'access_token' => '',
            'refresh_token' => '',
            'expires_at' => 0,
        ],
    ];
}

/**
 * Obtiene un access_token válido. Si expiró, refresca. Si no hay, hace login.
 */
function getToken(): string {
    $config = getConfig();
    $token = $config['token'];

    // Token vigente (con 60s de margen)
    if (!empty($token['access_token']) && $token['expires_at'] > time() + 60) {
        return $token['access_token'];
    }

    require_once __DIR__ . '/iol_client.php';

    // Intentar refresh
    if (!empty($token['refresh_token'])) {
        try {
            $newToken = IOLClient::refreshToken($token['refresh_token']);
            saveToken($newToken);
            return $newToken['access_token'];
        } catch (RuntimeException $e) {
            // Refresh falló, intentar login completo
        }
    }

    // Login con credenciales
    $iol = $config['iol'];
    if (empty($iol['username']) || empty($iol['password'])) {
        throw new RuntimeException('Configura tus credenciales de IOL primero (icono ⚙ en el header)');
    }

    $newToken = IOLClient::login($iol['username'], $iol['password']);
    saveToken($newToken);
    return $newToken['access_token'];
}

function saveToken(array $tokenData): void {
    $expiresIn = (int)($tokenData['expires_in'] ?? 900);
    saveConfig([
        'token' => [
            'access_token' => $tokenData['access_token'],
            'refresh_token' => $tokenData['refresh_token'] ?? '',
            'expires_at' => time() + $expiresIn,
        ],
    ]);
}

/**
 * Testea conexión a MySQL con los datos de config.
 */
function testDbConnection(array $dbConfig): bool {
    $dsn = "mysql:host={$dbConfig['host']};port={$dbConfig['port']};dbname={$dbConfig['database']}";
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $pdo->query('SELECT 1');
    return true;
}
