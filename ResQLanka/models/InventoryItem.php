<?php

require_once __DIR__ . "/../config/database.php";

class InventoryItem
{
    private PDO $conn;

    public function __construct()
    {
        $this->conn = (new Database())->connect();
    }

    public function search(
        string $district = "",
        string $search = "",
        string $category = "",
        string $status = "",
        string $sort = "name_asc"
    ): array {
        $where = [$status === "archived" ? "is_archived = 1" : "is_archived = 0"];
        $params = [];

        if ($district !== "") {
            $where[] = "district = :district";
            $params["district"] = $district;
        }

        if ($search !== "") {
            $where[] = "item_name LIKE :search";
            $params["search"] = "%{$search}%";
        }

        if ($category !== "") {
            $where[] = "category = :category";
            $params["category"] = $category;
        }

        if ($status === "expired") {
            $where[] = "expiry_date IS NOT NULL AND expiry_date < CURDATE()";
        }

        if ($status === "low") {
            $where[] = "
                (expiry_date IS NULL OR expiry_date >= CURDATE())
                AND quantity <= low_stock_threshold
            ";
        }

        if ($status === "stock") {
            $where[] = "
                (expiry_date IS NULL OR expiry_date >= CURDATE())
                AND quantity > low_stock_threshold
            ";
        }

        $orders = [
            "name_asc" => "item_name ASC",
            "name_desc" => "item_name DESC",
            "quantity_desc" => "quantity DESC",
            "quantity_asc" => "quantity ASC",
            "updated_desc" => "updated_at DESC",
            "expiry_asc" => "expiry_date IS NULL, expiry_date ASC"
        ];

        $order = $orders[$sort] ?? $orders["name_asc"];

        $sql = "
            SELECT *,
                CASE
                    WHEN is_archived = 1 THEN 'Archived'
                    WHEN expiry_date IS NOT NULL
                         AND expiry_date < CURDATE()
                        THEN 'Expired'
                    WHEN quantity <= low_stock_threshold
                        THEN 'Low stock'
                    ELSE 'In stock'
                END AS item_status
            FROM inventory_items
            WHERE " . implode(" AND ", $where) . "
            ORDER BY {$order}
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM inventory_items WHERE item_id = :id AND is_archived = 0"
        );

        $stmt->execute([
            "id" => $id
        ]);

        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function save(array $d, ?int $id = null, ?int $userId = null, string $notes = ""): int
    {
        $userId = $userId ?? (int) ($d["created_by"] ?? 0);
        if ($userId <= 0) {
            throw new RuntimeException("An administrator is required to save inventory.");
        }

        $this->conn->beginTransaction();
        try {
            $savedId = $this->saveItem($d, $id, $userId, trim($notes));
            $this->conn->commit();
            return $savedId;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $e;
        }
    }

    private function saveItem(array $d, ?int $id, int $userId, string $notes): int
    {
        if ($id) {
            $lock = $this->conn->prepare("SELECT quantity FROM inventory_items WHERE item_id = :id AND is_archived = 0 FOR UPDATE");
            $lock->execute(["id" => $id]);
            $previous = $lock->fetch();
            if (!$previous) {
                throw new RuntimeException("Inventory item not found.");
            }
            $before = (float) $previous["quantity"];
            $sql = "
                UPDATE inventory_items
                SET
                    item_name = :item_name,
                    category = :category,
                    district = :district,
                    quantity = :quantity,
                    unit = :unit,
                    low_stock_threshold = :low_stock_threshold,
                    expiry_date = :expiry_date
                WHERE item_id = :id
            ";

            $stmt = $this->conn->prepare($sql);

            $d["id"] = $id;

            $stmt->execute($d);

            $this->logSavedQuantity($id, $before, $userId, false, $notes);
            return $id;
        }

        $sql = "
            INSERT INTO inventory_items (
                item_name,
                category,
                district,
                quantity,
                unit,
                low_stock_threshold,
                expiry_date,
                created_by
            )
            VALUES (
                :item_name,
                :category,
                :district,
                :quantity,
                :unit,
                :low_stock_threshold,
                :expiry_date,
                :created_by
            )
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($d);

        $newId = (int) $this->conn->lastInsertId();
        $this->logSavedQuantity($newId, 0, $userId, true);
        return $newId;
    }

    private function logSavedQuantity(int $id, float $before, int $userId, bool $isNew, string $notes = ""): void
    {
        $stmt = $this->conn->prepare("SELECT quantity FROM inventory_items WHERE item_id = :id");
        $stmt->execute(["id" => $id]);
        $after = (float) $stmt->fetchColumn();

        if ($after < $before && $notes === "") {
            throw new RuntimeException("A reason is required when reducing stock.");
        }

        if ($before === $after) {
            return;
        }

        $stmt = $this->conn->prepare("
            INSERT INTO inventory_movements (
                item_id, movement_type, quantity, quantity_before,
                quantity_after, notes, performed_by
            ) VALUES (
                :id, :type, :quantity, :before, :after, :notes, :user
            )
        ");
        $stmt->execute([
            "id" => $id,
            "type" => $isNew ? "stock_in" : "adjustment",
            "quantity" => $after,
            "before" => $before,
            "after" => $after,
            "notes" => $isNew ? "Initial inventory quantity" : ($notes !== "" ? $notes : "Quantity changed through item edit"),
            "user" => $userId
        ]);
    }

    public function delete(int $id, ?string $district = null): bool
    {
        $sql = "
            UPDATE inventory_items SET is_archived = 1
            WHERE item_id = :id AND is_archived = 0 AND quantity = 0
        ";

        if ($district !== null) {
            $sql .= " AND district = :district";
        }

        $stmt = $this->conn->prepare($sql);

        $params = [
            "id" => $id
        ];

        if ($district !== null) {
            $params["district"] = $district;
        }

        $stmt->execute($params);

        return $stmt->rowCount() > 0;
    }

    public function restore(int $id, ?string $district = null): bool
    {
        $sql = "UPDATE inventory_items SET is_archived = 0 WHERE item_id = :id AND is_archived = 1";
        $params = ["id" => $id];
        if ($district !== null) {
            $sql .= " AND district = :district";
            $params["district"] = $district;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    public function categories(?string $district = null): array
    {
        $sql = "
            SELECT DISTINCT category
            FROM inventory_items
        ";

        if ($district) {
            $sql .= " WHERE district = :district";
        }

        $sql .= " ORDER BY category";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute(
            $district
                ? ["district" => $district]
                : []
        );

        return array_column(
            $stmt->fetchAll(),
            "category"
        );
    }

    public function stats(?string $district = null): array
    {
        $where = $district
            ? " WHERE is_archived = 0 AND district = :district"
            : " WHERE is_archived = 0";

        $sql = "
            SELECT
                COUNT(*) total_items,
                COALESCE(SUM(quantity), 0) total_quantity,

                SUM(
                    CASE
                        WHEN
                            (expiry_date IS NULL OR expiry_date >= CURDATE())
                            AND quantity <= low_stock_threshold
                        THEN 1
                        ELSE 0
                    END
                ) low_stock,

                SUM(
                    CASE
                        WHEN
                            expiry_date IS NOT NULL
                            AND expiry_date < CURDATE()
                        THEN 1
                        ELSE 0
                    END
                ) expired

            FROM inventory_items
            {$where}
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute(
            $district
                ? ["district" => $district]
                : []
        );

        return $stmt->fetch();
    }

    public function adjustStock(
        int $id,
        string $type,
        float $amount,
        string $notes,
        int $userId,
        ?string $district = null
    ): bool {
        $this->conn->beginTransaction();

        try {
            $sql = "
                SELECT *
                FROM inventory_items
                WHERE item_id = :id AND is_archived = 0
            ";

            if ($district !== null) {
                $sql .= " AND district = :district";
            }

            $sql .= " FOR UPDATE";

            $stmt = $this->conn->prepare($sql);

            $params = [
                "id" => $id
            ];

            if ($district !== null) {
                $params["district"] = $district;
            }

            $stmt->execute($params);

            $item = $stmt->fetch();

            if (!$item) {
                throw new RuntimeException(
                    "Inventory item not found."
                );
            }

            $writeOffs = ["damaged", "lost", "expired"];
            $isWriteOff = in_array($type, $writeOffs, true);
            if ($isWriteOff && (!is_finite($amount) || $amount <= 0 || trim($notes) === "")) {
                throw new RuntimeException("Enter a positive write-off quantity and reason.");
            }
            if ($type === "expired" && (empty($item["expiry_date"]) || $item["expiry_date"] >= date("Y-m-d"))) {
                throw new RuntimeException("Only expired items can be written off as expired.");
            }

            $before = (float) $item["quantity"];

            $after = $type === "stock_in"
                ? $before + $amount
                : (
                    ($type === "distribution" || $isWriteOff)
                        ? $before - $amount
                        : $amount
                );

            $notes = trim($notes);
            if (($type === "distribution" || $after < $before) && $notes === "") {
                throw new RuntimeException("A reason is required when reducing stock.");
            }

            if ($after < 0) {
                throw new RuntimeException(
                    "Not enough stock for this movement."
                );
            }

            $update = "
                UPDATE inventory_items
                SET quantity = :q
                WHERE item_id = :id
            ";

            $this->conn
                ->prepare($update)
                ->execute([
                    "q" => $after,
                    "id" => $id
                ]);

            $movement = "
                INSERT INTO inventory_movements (
                    item_id,
                    movement_type,
                    quantity,
                    quantity_before,
                    quantity_after,
                    notes,
                    performed_by
                )
                VALUES (
                    :item_id,
                    :type,
                    :quantity,
                    :before,
                    :after,
                    :notes,
                    :user
                )
            ";

            $this->conn
                ->prepare($movement)
                ->execute([
                    "item_id" => $id,
                    "type" => $isWriteOff ? "adjustment" : $type,
                    "quantity" => $isWriteOff ? $after : $amount,
                    "before" => $before,
                    "after" => $after,
                    "notes" => $isWriteOff ? "[Write-off: " . ucfirst($type) . "] " . $notes : ($notes ?: null),
                    "user" => $userId
                ]);

            $this->conn->commit();

            return true;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            throw $e;
        }
    }
}
