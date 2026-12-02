<?php

require_once __DIR__ . "/../config/database.php";

class Disaster {
    private $conn;

    public function __construct($dbConnection) {
        $this->conn = $dbConnection;
    }

    public function create($title, $type, $description, $location, $district, $priority) {
        try {
            $this->conn->beginTransaction();

            // 1. Insert into active disaster table (uses default 'Ongoing' status)
            $stmt = $this->conn->prepare("
                INSERT INTO disaster (title, disaster_type, description, location, district, priority) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$title, $type, $description, $location, $district, $priority]);

            $disasterId = $this->conn->lastInsertId();

            // 2. Insert into persistent disaster_history table
            $historyStmt = $this->conn->prepare("
                INSERT INTO disaster_history (disaster_id, title, disaster_type, description, location, district, priority, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Ongoing')
            ");
            $historyStmt->execute([$disasterId, $title, $type, $description, $location, $district, $priority]);

            $this->conn->commit();
            return true;

        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }
}
?>