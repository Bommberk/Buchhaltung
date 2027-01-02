<?php

namespace Accounting\Service;

require_once __DIR__ . '/../Services/DatabaseService.php';
require_once __DIR__ . '/../Services/FunctionsService.php';
use PDO;

/**
 * Class handling user authentication.
 */
class AuthenticationService
{
    const TABLE_NAME = "user";

    private PDO $conn;
    private NotificationService $notifications;
    private DatabaseService $databaseService;
    private FunctionsService $functionService;

    public function __construct()
    {
        $this->databaseService = new DatabaseService();
        $this->conn = $this->databaseService->sqlConnect();
        $this->notifications = new NotificationService();
        $this->functionService = new FunctionsService();
    }
    
    /**
     * Logs in a user with the provided username and password.
     *
     * @param string $username The username of the user.
     * @param string $password The password of the user.
     * @return array{success: bool, message?: string}
     */
    public function login(string $username, string $password): array
    {
        try{
            $sql = "SELECT * FROM `".self::TABLE_NAME."` WHERE username = :username";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindParam(':username', $username);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }catch(\Exception $e){
            $this->notifications->errorMessage("<strong>An error occurred during login.</strong><br>".$e->getMessage());
            return ["success" => false, "message" => "An error occurred during login."];
        }
        
        if(!empty($result)){
            if(password_verify($password, $result[0]['password'])){
                $this->setSession($result[0]['id']);
                return ["success" => true];
            } else {
                return ["success" => false, "message" => "Wrong password."];
            }
        }else{
            $this->notifications->errorMessage("Username or password is incorrect.");
            return ["success" => false, "message" => "Username or password is incorrect."];
        }
    }

    /**
     * Logs out the current user.
     *
     * @return void
     */
    public function logout()
    {
        setcookie("loggedin", "", time() - 3600, "/");
        setcookie("currentUser", "", time() - 3600, "/");
        unset($_COOKIE["loggedin"]);
        unset($_COOKIE["currentUser"]);
        $this->notifications->infoMessage("You have been logged out.");
        header("Location: ../");
    }

    public function isLoggedIn(): bool
    {
        return isset($_COOKIE["loggedin"]) && $_COOKIE["loggedin"] === "true";
    }

    public function addUser(string $username, string $password):array
    {
        $password = password_hash($password, PASSWORD_BCRYPT);
        $id = $this->functionService->getUuidv4();
        $role = "user"; // Set a default role for new users
        try{
            $sql = "INSERT INTO `".self::TABLE_NAME."` (id, username, password, role) VALUES (:id, :username, :password, :role)";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':password', $password);
            $stmt->bindParam(':role', $role);
            $stmt->execute();
        }catch(\Exception $e){
            $this->notifications->errorMessage("<strong>An error occurred during user creation.</strong><br>".$e->getMessage());
            return ["success" => false, "message" => "An error occurred during user creation."];
        }
        $this->notifications->successMessage("User created successfully. You can now log in.");
        $this->setSession($id);
        return ["success" => true];
    }

    private function setSession(string $userId):void
    {
        setcookie("loggedin", "true", time() + 3600, "/");
        setcookie("currentUser", $userId, time() + 3600, "/");
    }

    public function getCurrentUser()
    {
        $userId = $_COOKIE["currentUser"] ?? null;
        if($userId === null){
            header("location: ./login");
        }

        try{
            $sql = "SELECT id,username,email,role FROM `".self::TABLE_NAME."` WHERE id = :id";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindParam(':id', $userId);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }catch(\Exception $e){
            $this->notifications->errorMessage("<strong>An error occurred while fetching user data.</strong><br>".$e->getMessage());
            header("location: ./login");
        }

        if(!empty($result)){
            return $result[0];
        }else{
            header("location: ./login");
        }
    }
}

class twoFactor
{

}