<?php
// Conexión a BD - USAR BASE DE DATOS EXISTENTE
function getDB() {
    try {
        $pdo = new PDO(
            'mysql:host=localhost;dbname=eytsrl_laguardia;charset=utf8mb4',  // ← CAMBIAR AQUÍ
            'eytsrl_laguardia_admin',  // ← Tu usuario de MySQL
            'Guardia123456',      // ← Tu contraseña de MySQL
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        die('Error de conexión: ' . $e->getMessage());
    }
}
?>