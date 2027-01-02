<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$route = basename(rtrim($path, '/'));

$routes = [
    'Buchhaltung' => ['IndexController', 'indexAction', 'withoutAuth' => false],
    'login' => ['LoginController', 'indexAction', 'withoutAuth' => true],
    'logout' => ['LoginController', 'logoutAction', 'withoutAuth' => false],
    'registration' => ['RegistrationController', 'indexAction', 'withoutAuth' => true],
];

if (!isset($routes[$route])) {
    http_response_code(404);
    exit;
}


// Load configuration
require_once __DIR__ . '/config/config.php';
$config = (new \Accounting\Config\GlobalConfig())->get();

// require header
require_once __DIR__ . '/view/header.php';

// require notifications service
require_once __DIR__ . '/Services/NotificationService.php';

// check authentication
require_once __DIR__ . '/Services/AuthenticationService.php';

$auth = new \Accounting\Service\AuthenticationService();
if (!$routes[$route]['withoutAuth'] && (!$auth->isLoggedIn() || !isset($_COOKIE['currentUser']) || $_COOKIE['currentUser'] === '')) {
    header("Location: $base/login");
    exit;
}elseif($routes[$route]['withoutAuth'] && $auth->isLoggedIn() && isset($_COOKIE['currentUser']) && $_COOKIE['currentUser'] !== ''){
    header("Location: $base");
    exit;
}

// Require Controller
$controllerName = $routes[$route][0];
$actionName = $routes[$route][1];

require_once __DIR__ . '/Controller/' . $controllerName . '.php';

$className = '\\Accounting\\Controller\\' . $controllerName;
$controller = new $className();
$result = $controller->$actionName();

return $result;
