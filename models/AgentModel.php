<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class AgentModel
{
    public static function start(int $cafe, int $user, string $prompt): int
    {
        $q = Database::pdo()->prepare("INSERT INTO agent_runs (id_cafe, id_user, prompt, status) VALUES (?, ?, ?, 'running')");
        $q->execute([$cafe, $user, $prompt]); return (int) Database::pdo()->lastInsertId();
    }

    public static function show(int $cafe, int $id): ?array
    {
        $q = Database::pdo()->prepare('SELECT id_run, id_user, prompt, status, hasil, created_at FROM agent_runs WHERE id_run = ? AND id_cafe = ?');
        $q->execute([$id, $cafe]); $row = $q->fetch();
        if (!$row) return null;
        $logs = Database::pdo()->prepare('SELECT id_log, nama_tool, input, output, status, created_at FROM agent_tool_logs WHERE id_run = ? ORDER BY id_log');
        $logs->execute([$id]); $row['logs'] = $logs->fetchAll(); return $row;
    }

    public static function log(int $cafe, int $run, string $tool, ?string $input, ?string $output, string $status): bool
    {
        $pdo = Database::pdo(); $pdo->beginTransaction();
        try {
            $q = $pdo->prepare("SELECT id_run FROM agent_runs WHERE id_run = ? AND id_cafe = ? AND status IN ('running','waiting_approval') FOR UPDATE");
            $q->execute([$run, $cafe]);
            if (!$q->fetchColumn()) { $pdo->rollBack(); return false; }
            $insert = $pdo->prepare('INSERT INTO agent_tool_logs (id_run, nama_tool, input, output, status) VALUES (?, ?, ?, ?, ?)');
            $insert->execute([$run, $tool, $input, $output, $status]); $pdo->commit(); return true;
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function finish(int $cafe, int $run, string $status, ?string $result): bool
    {
        $q = Database::pdo()->prepare("UPDATE agent_runs SET status = ?, hasil = ? WHERE id_run = ? AND id_cafe = ? AND status IN ('running','waiting_approval')");
        $q->execute([$status, $result, $run, $cafe]);
        if ($q->rowCount() > 0) return true;
        $check = Database::pdo()->prepare("SELECT 1 FROM agent_runs WHERE id_run = ? AND id_cafe = ? AND status IN ('running','waiting_approval')");
        $check->execute([$run, $cafe]); return (bool) $check->fetchColumn();
    }

    public static function stockSummary(int $cafe): array { return ReportModel::stock($cafe); }

    public static function salesSummary(int $cafe, string $from, string $to): array
    {
        return ReportModel::summary($cafe, $from, $to) + ['penjualan_harian' => ReportModel::sales($cafe, $from, $to)];
    }
}
