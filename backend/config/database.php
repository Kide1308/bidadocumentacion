<?php
// backend/config/database.php
// Las credenciales se definen en: backend/config/app.php
require_once __DIR__ . '/app.php';

class Database
{
    private $host     = DB_HOST;
    private $db_name  = DB_NAME;
    private $username = DB_USER;
    private $password = DB_PASS;
    private $charset  = DB_CHARSET;
    public  $conn;

    public function getConnection()
    {
        $this->conn = null;
        try {
            $dsn = "mysql:host={$this->host};dbname={$this->db_name};charset={$this->charset}";
            $this->conn = new PDO($dsn, $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            error_log("Error de conexion BD: " . $exception->getMessage());
            return null;
        }
        return $this->conn;
    }
}
