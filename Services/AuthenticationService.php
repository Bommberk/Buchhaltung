<?php

namespace Accounting\Service;

use PDO;

/**
 * Class handling user authentication.
 */
class Authenticate
{
    const TABLE_NAME = "user";

    private PDO $conn;
    private Notifications $notifications;
    private Database $database;
    private Functions $functions;

    public function __construct()
    {
        $this->database = new Database();
        $this->conn = $this->database->sqlConnect();
        $this->notifications = new Notifications();
        $this->functions = new Functions();
    }
    
    /**
     * Logs in a user with the provided username and password.
     *
     * @param string $username The username of the user.
     * @param string $password The password of the user.
     * @return void
     */
    public function login(string $username, string $password)
    {
        try{
            $sql = "SELECT * FROM `".self::TABLE_NAME."` WHERE username = :username";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindParam(':username', $username);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }catch(\Exception $e){
            $this->notifications->errorMessage("<strong>An error occurred during login.</strong><br>".$e->getMessage());
        }
        
        if(!empty($result)){
            if(password_verify($password, $result[0]['password'])){
                setcookie("loggedin", "true", time() + (86400 * 30), "/"); // 86400 = 1 day
                setcookie("currentUser", $result[0]['id'], time() + (86400 * 30), "/"); // 86400 = 1 day
                $this->notifications->successMessage("Login successful!");
                header("Location: ../");
            } else {
                $this->notifications->errorMessage("Wrong Password.");
            }
        } else {
            $this->notifications->errorMessage("Username not found.");
            $this->addUser();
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

    private function addUser()
    {
        $password = $_POST['password'];
        $password = password_hash($password, PASSWORD_BCRYPT);
        $username = $_POST['username'];
        $email = "jim.s.mohncke@gmail.com";
        $id = $this->functions->getUuidv4();
        $token = "testtoken123";
        $role = "user"; // Set a default role for new users
        try{
            $sql = "INSERT INTO `".self::TABLE_NAME."` (id, username, password,email,api_key,role) VALUES (:id, :username, :password, :email, :api_key, :role)";
            $stmt = $this->conn->prepare($sql);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':password', $password);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':api_key', $token);
            $stmt->bindParam(':role', $role);
            $stmt->execute();
        }catch(\Exception $e){
            $this->notifications->errorMessage("<strong>An error occurred during user creation.</strong><br>".$e->getMessage());
            return;
        }
        $this->notifications->successMessage("User created successfully. You can now log in.");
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