<?php

namespace Accounting\Controller;

require_once __DIR__ . '/../Services/AuthenticationService.php';
use Accounting\Service\AuthenticationService;
use Accounting\Service\NotificationService;

class RegistrationController {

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
                $registerResult = $auth->addUser($username, $password);
                if($registerResult["success"]) {
                    header("Location: ../");
                    exit;
                } else {
                    $this->notifications->errorMessage($registerResult["message"]); 
                }
            }

        }
    }
}