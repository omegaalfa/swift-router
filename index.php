<?php

declare(strict_types=1);

use Omegaalfa\SwiftRouter\Middleware\AuthMiddleware;
use Omegaalfa\SwiftRouter\Middleware\JsonMiddleware;
use Omegaalfa\SwiftRouter\Middleware\TimerMiddleware;
use Omegaalfa\SwiftRouter\Middleware\ValidationMiddleware;
use Omegaalfa\SwiftRouter\Router\RequestContext;
use Omegaalfa\SwiftRouter\Router\Response;
use Omegaalfa\SwiftRouter\Router\SwiftRouter;

require_once __DIR__ . "/vendor/autoload.php";

// Criar router com namespaces permitidos para controllers (segurança)
$router = new SwiftRouter([
    // 'App\\Controllers\\',
    // 'App\\Api\\Controllers\\',
]);

// Configurações de segurança
$router->setMaxParamLength(255); // Limite de tamanho de parâmetros
$router->setCacheLimit(2048);    // Limite de cache

// Middlewares globais
$router->use(new TimerMiddleware());
$router->use(new JsonMiddleware());

// Rota pública
$router->get('/', function(RequestContext $ctx, Response $res) {
    return $res->withBody(['message' => 'Welcome to Swift Router', 'version' => '2.0']);
});

// Grupo de rotas protegidas
$router->group('/api', function(SwiftRouter $r) {
    $r->get('/status', function(RequestContext $ctx, Response $res) {
        return ['status' => 'ok', 'timestamp' => time()];
    });

    $r->get('/users/:id', function(RequestContext $ctx, Response $res) {
        $userId = $ctx->params['id'];
        return [
            'user' => [
                'id' => $userId,
                'name' => 'User ' . $userId,
                'authenticated' => $ctx->get('user_id') !== null
            ]
        ];
    }, [new ValidationMiddleware(['id' => 'numeric'])]);

    $r->post('/users', function(RequestContext $ctx, Response $res) {
        return $res->withStatus(201)->withBody([
            'message' => 'User created',
            'user_id' => rand(1000, 9999)
        ]);
    });

}, [new AuthMiddleware()]);

// Grupo público
$router->group('/public', function(SwiftRouter $r) {
    $r->get('/health', function() {
        return ['health' => 'healthy', 'uptime' => time()];
    });
});

// Despachar requisição com tratamento de erros
try {
    // Validar método HTTP (pode vir de $_SERVER['REQUEST_METHOD'])
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    // Normalizar path
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

    // Dados iniciais do contexto
    $initialData = [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
        'token' => $_SERVER['HTTP_AUTHORIZATION'] ?? $_GET['token'] ?? null,
    ];

    // Dispatch
    $response = $router->dispatch($method, $path, $initialData);

    // Enviar resposta
        http_response_code($response->statusCode);

    foreach ($response->headers as $name => $value) {
        header("{$name}: {$value}");
    }

    echo is_string($response->body) ? $response->body : json_encode($response->body);
    echo "\n";

} catch (\InvalidArgumentException $e) {
    // Erro de validação (método inválido, etc)
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'Bad Request',
        'message' => $e->getMessage()
    ]);

} catch (\RuntimeException $e) {
    // Rota não encontrada
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'Not Found',
        'message' => $e->getMessage()
    ]);

} catch (\Throwable $e) {
    // Erro interno
    error_log("Internal error: " . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'error' => 'Internal Server Error',
        'message' => 'An unexpected error occurred'
    ]);
}
