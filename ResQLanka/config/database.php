<?php

date_default_timezone_set("Asia/Colombo");

class Database
{
    private $host = "localhost";
    private $dbname = "resq_lanka";
    private $username = "root";
    private $password = "";

    public function connect()
    {
        try {
            $conn = new PDO(
                "mysql:host={$this->host};dbname={$this->dbname};charset=utf8mb4",
                $this->username,
                $this->password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );

            $conn->exec("SET time_zone = '+05:30'");
            return $conn;
        } catch (PDOException $e) {
            die("Database connection failed.");
        }
    }
}
?>
