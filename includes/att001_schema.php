<?php
declare(strict_types=1);

const ATT001_TARGET_SCHEMA = 'b45360f7bc36430f7186d5d9f5cb10ee97a540bc85a86bd773ab8c70f4c97dfa';

const ATT_R31_TARGET_SCHEMA = '13ab250bc4e23e49f909596de0323c2d870ced1c1d00749273202eaa16424be5';

function att001_schema_digest(PDO $pdo): string
{
    $definitions = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $quoted = str_replace('`','``',$table);
        $row = $pdo->query("SHOW CREATE TABLE `$quoted`")->fetch(PDO::FETCH_NUM);
        if (!is_string($row[1] ?? null)) throw new RuntimeException('Schema definition unavailable.');
        $definitions[$table] = preg_replace('/ AUTO_INCREMENT=\d+/','',$row[1]);
    }
    ksort($definitions);
    return hash('sha256',json_encode($definitions,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}
