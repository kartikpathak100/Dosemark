# Build a browser-only copy of the existing PHP project. Only include source templates.
from pathlib import Path
import json
import re
import sqlite3

root = Path('..')
schema_parts = []
for sql_file in sorted((root / 'database').glob('*.sql')):
    if sql_file.name == '003_hardening_indexes.sql':
        continue
    schema_parts.append(sql_file.read_text())

schema = '\n'.join(schema_parts)
schema = (
    schema.replace('BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT', 'INTEGER PRIMARY KEY AUTOINCREMENT')
    .replace(' ENGINE=InnoDB', '')
    .replace('COLLATE utf8mb4_bin', 'COLLATE BINARY')
)
schema = re.sub(r'\b(BIGINT|SMALLINT|INT) UNSIGNED\b', 'INTEGER', schema)
schema = re.sub(r'\b(ENUM|SET)\([^)]+\)', 'TEXT', schema)
schema = re.sub(r'^    INDEX .*,\n', '', schema, flags=re.M)
schema += """
CREATE INDEX IF NOT EXISTS alert_pair_latest ON alerts (workspace_id, purchase_id, notice_id, id);
CREATE INDEX IF NOT EXISTS alert_workspace_latest ON alerts (workspace_id, id);
CREATE INDEX IF NOT EXISTS started_at ON login_attempts (started);
CREATE INDEX IF NOT EXISTS guest_cleanup ON workspaces (username, touched_at);
"""
sqlite3.connect(':memory:').executescript(schema)

files = {'schema.sql': schema}
for folder in ['app', 'views', 'public']:
    for p in sorted((root / folder).glob('*.php')):
        if p.name in ('health.php', 'router.php'):
            continue
        source = p.read_text()
        if p.name == 'database.php':
            assert '        $host =' in source and '    }\n    return $db;' in source
            source = source[:source.index('        $host =')] + '''        $exists=file_exists('/data/store.sqlite');
        $db = new PDO('sqlite:/data/store.sqlite', null, null, [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES=>false
        ]);
        $db->exec('PRAGMA foreign_keys=ON');
        if (!$exists) {
            $db->exec(file_get_contents('/www/schema.sql'));
        }
''' + source[source.index('    }\n    return $db;'):]
        if p.name == 'demo.php':
            cleanup = "run('DELETE FROM workspaces WHERE username IS NULL AND touched_at < NOW() - INTERVAL 30 DAY LIMIT 5');"
            assert cleanup in source
            source = source.replace(
                cleanup,
                """run("DELETE FROM workspaces WHERE id IN (SELECT id FROM workspaces WHERE username IS NULL AND touched_at < datetime('now','-30 days') LIMIT 5)");""",
            )
        source = source.replace('INSERT INTO workspaces () VALUES ()', 'INSERT INTO workspaces DEFAULT VALUES')
        if p.name == 'domain.php':
            start = source.index('function newProduct(')
            end = source.index('\n}', start) + 2
            source = source[:start] + """function newProduct(int $workspaceId, string $name, string $maker, string $form, ?string $art = null): int
{
    validate($name !== '' && $maker !== '' && isset(FORMS[$form]), 'Please check the medicine name, company, and type.');
    run('INSERT INTO products (workspace_id, name, maker, form, art) VALUES (?,?,?,?,?)
        ON CONFLICT(workspace_id, name, maker, form) DO NOTHING', [$workspaceId, $name, $maker, $form, $art ?? FORMS[$form]]);
    return (int)one('SELECT id FROM products WHERE workspace_id=? AND name=? AND maker=? AND form=?', [$workspaceId, $name, $maker, $form])['id'];
}""" + source[end:]
        if p.name == 'http.php':
            start = source.index('function throttle(')
            end = source.index('function clearThrottle(', start)
            source = source[:start] + """function throttle(string $scope, string $identifier, int $limit = 8, int $windowMinutes = 10): string
{
    $bucket = hash('sha256', $scope.':'.$identifier);
    $windowMinutes = max(1, $windowMinutes);
    $pruneMinutes = max(15, $windowMinutes);
    $maxStored = max(100, $limit + 1);
    run("DELETE FROM login_attempts WHERE bucket IN (SELECT bucket FROM login_attempts WHERE started < datetime('now', '-' || ? || ' minutes') LIMIT 20)", [$pruneMinutes]);
    $attempts = atomic(function () use ($bucket, $windowMinutes, $maxStored): int {
        run("INSERT INTO login_attempts (bucket, attempts, started) VALUES (?, 1, CURRENT_TIMESTAMP)
            ON CONFLICT(bucket) DO UPDATE SET
                attempts = CASE WHEN started < datetime('now', '-' || ? || ' minutes') THEN 1 ELSE MIN(attempts + 1, ?) END,
                started = CASE WHEN started < datetime('now', '-' || ? || ' minutes') THEN CURRENT_TIMESTAMP ELSE started END",
            [$bucket, $windowMinutes, $maxStored, $windowMinutes]);
        return (int)one('SELECT attempts FROM login_attempts WHERE bucket=?', [$bucket])['attempts'];
    });
    validate($attempts <= $limit, 'Too many tries. Please wait '.$windowMinutes.' minutes and try again.');
    return $bucket;
}

""" + source[end:]
            assert "    session_name('dosemark');" in source
            source = source.replace(
                "    session_name('dosemark');",
                "    session_save_path('/state');\n    session_name('dosemark');",
            )
        source = source.replace('NOW()', 'CURRENT_TIMESTAMP').replace(' FOR UPDATE', '')
        if p.name == 'layout.php':
            footer_text = 'Practice demo · Sample medicines only (not real medical alerts)'
            about_btn = '        <button type="button" data-open="about">'
            about_intro = '<p>This is a practice app.'
            assert footer_text in source, f'Missing footer text in {p}'
            assert about_btn in source, f'Missing about button in {p}'
            assert about_intro in source, f'Missing about intro in {p}'
            source = source.replace(footer_text, 'Browser demo · Fictional data · Simulated alerts')
            source = source.replace(
                about_btn,
                '        <a class="offline" href="./index.html" download="Dosemark.html"><?=icon(\'download\',16)?>Save offline copy</a>\n' + about_btn,
            )
            source = source.replace(
                about_intro,
                '<p>This demo runs PHP <?=h(PHP_VERSION)?> with SQLite in your browser. It uses a pre-release browser build. Your sample records stay in this browser profile. This is a practice app.',
            )
        source = source.replace('on this server', 'in this browser profile')
        files[str(p.relative_to(root))] = source

Path('app.json').write_text(json.dumps(files))
