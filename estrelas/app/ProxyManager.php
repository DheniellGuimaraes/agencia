<?php
// app/ProxyManager.php

require_once __DIR__.'/core.php';

class ProxyManager {
    private PDO $db;
    private int $cooldownSeconds = 3600; // Cooldown de 1 hora entre usos do mesmo proxy

    public function __construct() {
        $this->db = db();
    }

    /**
     * Obtém um proxy residencial aleatório disponível para a região especificada.
     * 
     * @param string $region A região geográfica desejada (ex: 'São Paulo, SP')
     * @return array|null Retorna o proxy ou null se não houver disponíveis
     */
    public function getRandomProxy(string $region): ?array {
        // Busca um proxy ativo que não foi usado nos últimos X segundos
        $now = time();
        $cutoff = $now - $this->cooldownSeconds;

        $stmt = $this->db->prepare("
            SELECT id, ip, port, username, password, region 
            FROM proxies 
            WHERE is_active = 1 
            AND (last_used_at IS NULL OR UNIX_TIMESTAMP(last_used_at) < ?)
            AND region LIKE ?
            ORDER BY RAND() 
            LIMIT 1
        ");
        
        $stmt->execute([$cutoff, "%{$region}%"]);
        $proxy = $stmt->fetch();

        if ($proxy) {
            // Atualiza o timestamp de uso para evitar reuso imediato
            $this->updateLastUsed($proxy['id']);
            return $proxy;
        }

        return null;
    }

    /**
     * Atualiza o timestamp de uso do proxy
     */
    private function updateLastUsed(int $id): void {
        $this->db->exec("UPDATE proxies SET last_used_at = NOW() WHERE id = {$id}");
    }

    /**
     * Adiciona um novo proxy ao pool
     */
    public function addProxy(string $ip, int $port, string $username, string $password, string $region): bool {
        try {
            $this->db->exec("
                INSERT INTO proxies (ip, port, username, password, region, is_active) 
                VALUES ('{$ip}', {$port}, '{$username}', '{$password}', '{$region}', 1)
                ON DUPLICATE KEY UPDATE 
                    port = VALUES(port), 
                    username = VALUES(username), 
                    password = VALUES(password), 
                    region = VALUES(region)
            ");
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao adicionar proxy: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove um proxy do pool
     */
    public function removeProxy(int $id): bool {
        $this->db->exec("UPDATE proxies SET is_active = 0 WHERE id = {$id}");
        return true;
    }
}