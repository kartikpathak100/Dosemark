<?php
declare(strict_types=1);
require __DIR__.'/../app/database.php';

/** Split SQL text on semicolons outside quotes, backticks, and comments. */
function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $quote = null;
    $length = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $sql[$i + 1] ?? '';

        if ($quote !== null) {
            $buffer .= $char;
            if ($quote !== '`' && $char === '\\' && $i + 1 < $length) {
                $buffer .= $sql[++$i];
                continue;
            }
            if ($char === $quote) {
                if ($next === $quote) {
                    $buffer .= $sql[++$i];
                } else {
                    $quote = null;
                }
            }
            continue;
        }

        // MySQL line comments: '#' or '--' followed by whitespace, control char, or EOF.
        $isDashComment = $char === '-' && $next === '-' && (!isset($sql[$i + 2]) || ctype_space($sql[$i + 2]) || ctype_cntrl($sql[$i + 2]));
        if ($char === '#' || $isDashComment) {
            while ($i < $length && $sql[$i] !== "\n") {
                $i++;
            }
            $buffer .= "\n";
            continue;
        }

        // Block comments: /* ... */
        if ($char === '/' && $next === '*') {
            $i += 2;
            while ($i < $length - 1 && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                $i++;
            }
            $i++;
            $buffer .= ' ';
            continue;
        }

        if ($char === "'" || $char === '"' || $char === '`') {
            $quote = $char;
            $buffer .= $char;
            continue;
        }
        if ($char === ';') {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
            continue;
        }
        $buffer .= $char;
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }
    return $statements;
}

$lock = one("SELECT GET_LOCK('dosemark_migrate', 30) AS acquired");
if ((int)($lock['acquired'] ?? 0) !== 1) {
    fwrite(STDERR, "Could not acquire migration lock.\n");
    exit(1);
}

try {
    db()->exec('CREATE TABLE IF NOT EXISTS migrations (file VARCHAR(100) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)');
    $files = glob(__DIR__.'/../database/*.sql');
    if ($files === false) {
        throw new RuntimeException('Could not list migration files.');
    }
    sort($files, SORT_STRING);

    foreach ($files as $file) {
        $name = basename($file);
        if (one('SELECT file FROM migrations WHERE file = ?', [$name])) {
            continue;
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('Could not read migration file: '.$name);
        }
        foreach (splitSqlStatements($contents) as $statement) {
            db()->exec($statement);
        }
        run('INSERT INTO migrations (file) VALUES (?)', [$name]);
        echo 'Applied '.$name.PHP_EOL;
    }
} finally {
    try {
        db()->query("SELECT RELEASE_LOCK('dosemark_migrate')");
    } catch (Throwable) {
        // Preserve any original migration exception if the DB connection dropped.
    }
}
