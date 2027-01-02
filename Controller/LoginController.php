<?php

namespace Accounting\Controller;

use Accounting\Service\AuthenticationService;
use Accounting\Service\NotificationService;

class LoginController {

    private NotificationService $notifications;

    public function __construct()
    {
        $this->notifications = new NotificationService();
    }

    public function indexAction() 
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';

            if($username !== '' && $password !== '') {
                $auth = new AuthenticationService();
                $loginResult = $auth->login($username, $password);
                if($loginResult["success"]) {
                    header("Location: ../");
                    exit;
                } else {
                    $this->notifications->errorMessage($loginResult["message"]); 
                }
            }

        }
    }

    public function logoutAction()
    {
        $auth = new AuthenticationService();
        $auth->logout();
        header("Location: ../login");
        exit;
    }
}