<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$route = basename(rtrim($path, '/'));

$routes = [
    'Buchhaltung' => ['IndexController', 'indexAction'],
    'login' => ['LoginController', 'indexAction'],
    'register' => ['RegistrationController', 'indexAction'],
];

if (!isset($routes[$route])) {
    http_response_code(404);
    exit;
}

$controllerName = $routes[$route][0];
$actionName = $routes[$route][1];

require_once __DIR__ . '/Controller/' . $controllerName . '.php';

$className = '\\Accounting\\Controller\\' . $controllerName;
$controller = new $className();
$result = $controller->$actionName();

return $result;