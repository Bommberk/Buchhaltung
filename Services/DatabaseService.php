<?php

namespace Accounting\Service;

use PDO;
use Accounting\Config\GlobalConfig;

class Database
{
    protected GlobalConfig $globalConfig;
    protected Notifications $notifications;

    public function __construct()
    {
        $this->globalConfig = new GlobalConfig();
        $this->notifications = new Notifications();
    }

    public function sqlConnect()
    {
        $authentication = $this->globalConfig->get()["db"]["authentication"];
        $servername = $authentication["host"];
        $username = $authentication["username"];
        $password = $authentication["password"];
        $dbname = $authentication["database"];

        try {
            $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (\Exception $e) {
            $this->notifications->errorMessage("<strong>Database connection failed.</strong><br>" . $e->getMessage());
            return null;
        }

        return $conn;
    }
}
