<?php

class IOLClient {
    private string $token;
    private bool $retried = false;
    private static string $baseUrl = 'https://api.invertironline.com';

    public function __construct(string $token) {
        $this->token = $token;
    }

    public function getCotizacion(string $mercado, string $ticker): array {
        $url = self::$baseUrl . "/api/v2/{$mercado}/Titulos/{$ticker}/Cotizacion";
        return $this->request($url);
    }

    public function getHistorico(string $mercado, string $ticker, string $desde, string $hasta): array {
        $url = self::$baseUrl . "/api/v2/{$mercado}/Titulos/{$ticker}/Cotizaciones/ajustada/diaria/{$desde}/{$hasta}";
        return $this->request($url);
    }

    /**
     * Login con usuario y contraseña de IOL. Devuelve token data.
     */
    public static function login(string $username, string $password): array {
        $url = self::$baseUrl . '/token';
        $body = http_build_query([
            'username' => $username,
            'password' => $password,
            'grant_type' => 'password',
        ]);

        return self::authRequest($url, $body);
    }

    /**
     * Renueva el access_token usando el refresh_token.
     */
    public static function refreshToken(string $refreshToken): array {
        $url = self::$baseUrl . '/token';
        $body = http_build_query([
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        return self::authRequest($url, $body);
    }

    private static function authRequest(string $url, string $body): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new RuntimeException("Error de conexión con IOL: {$error}");
        }

        $data = json_decode($response, true);

        if ($httpCode === 400 || $httpCode === 401) {
            $msg = $data['error_description'] ?? $data['error'] ?? 'Credenciales inválidas';
            throw new RuntimeException("Error de autenticación IOL: {$msg}");
        }

        if ($httpCode >= 400) {
            throw new RuntimeException("Error de API IOL (HTTP {$httpCode})");
        }

        if (empty($data['access_token'])) {
            throw new RuntimeException("Respuesta de autenticación inválida");
        }

        return $data;
    }

    private function request(string $url): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer {$this->token}",
                "Accept: application/json",
            ],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new RuntimeException("Error de conexión con IOL: {$error}");
        }

        // Si el token expiró, intentar refresh y reintentar 1 vez
        if ($httpCode === 401 && !$this->retried) {
            $this->retried = true;
            require_once __DIR__ . '/config.php';
            try {
                $this->token = getToken();
                return $this->request($url);
            } catch (RuntimeException $e) {
                throw new RuntimeException("Token de IOL inválido y no se pudo renovar: {$e->getMessage()}");
            }
        }

        if ($httpCode === 401) {
            throw new RuntimeException("Token de IOL inválido o vencido");
        }

        if ($httpCode === 404) {
            throw new RuntimeException("Ticker no encontrado en el mercado indicado");
        }

        if ($httpCode >= 400) {
            throw new RuntimeException("Error de API IOL (HTTP {$httpCode})");
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException("Respuesta inválida de IOL");
        }

        return $data;
    }
}
