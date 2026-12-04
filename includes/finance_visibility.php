<?php
/** Student-facing finance release gate: fail closed when database migration is unavailable. */
declare(strict_types=1);
function finance_student_enabled(PDO $pdo): bool
{
    try {
        $stmt=$pdo->query('SELECT enabled FROM finance_settings WHERE id=1');
        return (int)$stmt->fetchColumn()===1;
    } catch (PDOException $e) {
        return false;
    }
}
