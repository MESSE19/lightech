<?php
/**
 * A small stand-in for the parts of Moodle the plugin's rule classes use, backed by SQLite.
 * Tables are created from the plugin's real db/install.xml. For fast tests only: tests/competency_test.php
 * runs the same workflow inside a real Moodle.
 */
namespace {
    define('MOODLE_INTERNAL', true);
    define('PARAM_TEXT', 'text');
    define('PARAM_URL', 'url');
    define('MUST_EXIST', 2);
    define('DAYSECS', 86400);
    define('SEPARATEGROUPS', 1);

    class moodle_exception extends Exception {
        public function __construct(string $code, string $module = '', string $link = '', $a = null) {
            parent::__construct($code === 'portalmessage' ? (string)$a : $code);
        }
    }
    class required_capability_exception extends moodle_exception {
        public function __construct($context, string $capability, string $code, string $x) {
            parent::__construct('nopermissions: ' . $capability);
        }
    }
    class context { public function __construct(public int $courseid) {} }
    class context_system extends context { public static function instance() { return new self(0); } }
    class context_course extends context { public static function instance(int $id) { return new self($id); } }
    class core_text {
        public static function substr($s, $a, $b = null) { return mb_substr($s, $a, $b); }
        public static function strtolower($s) { return mb_strtolower($s); }
        public static function strlen($s) { return mb_strlen($s); }
    }
    function clean_param($v, $type) {
        return $type === PARAM_URL ? (filter_var($v, FILTER_VALIDATE_URL) ?: '') : strip_tags((string)$v);
    }

    /** Test world: who is enrolled, who holds which permission, who is in which group. */
    final class world {
        public static array $caps = [];
        public static array $enrolled = [];
        public static array $groups = [];
        public static array $separate = [];
    }
    function has_capability(string $cap, $ctx, $userid = null): bool {
        global $USER;
        $name = str_replace('local/lightyears:', '', $cap);
        $held = world::$caps[$userid ?? $USER->id] ?? [];
        return in_array($name, $held[0] ?? [], true) || in_array($name, $held[$ctx->courseid] ?? [], true);
    }
    function require_capability(string $cap, $ctx): void {
        if (!has_capability($cap, $ctx)) {
            throw new required_capability_exception($ctx, $cap, 'nopermissions', '');
        }
    }
    function is_enrolled($ctx, $userid, $cap = '', $active = false): bool {
        $role = world::$enrolled[$ctx->courseid][$userid] ?? null;
        return $cap === 'mod/assign:submit' ? $role === 'student' : $role !== null;
    }
    function get_course(int $id) { return (object)['id' => $id]; }
    function groups_get_course_groupmode($course) { return in_array($course->id, world::$separate, true) ? SEPARATEGROUPS : 0; }
    function groups_get_all_groups(int $courseid, int $userid): array {
        return array_fill_keys(world::$groups[$courseid][$userid] ?? [], true);
    }

    final class sqlite_moodle {
        private PDO $pdo;
        private int $depth = 0;
        public function __construct(string $xml) {
            $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ]);
            foreach (simplexml_load_file($xml)->TABLES->TABLE as $t) {
                $cols = [];
                foreach ($t->FIELDS->FIELD as $f) {
                    $default = isset($f['DEFAULT']) ? " DEFAULT '" . $f['DEFAULT'] . "'" : '';
                    $check = $f['TYPE'] == 'char' ? " CHECK(length({$f['NAME']}) <= {$f['LENGTH']})" : '';
                    $cols[] = $f['NAME'] == 'id' ? 'id INTEGER PRIMARY KEY AUTOINCREMENT'
                        : $f['NAME'] . ' ' . ($f['TYPE'] == 'int' ? 'INTEGER' : 'TEXT') . ($f['NOTNULL'] == 'true' ? ' NOT NULL' : '') . $default . $check;
                }
                $this->pdo->exec("CREATE TABLE {$t['NAME']} (" . implode(', ', $cols) . ')');
                foreach ($t->INDEXES->INDEX ?? [] as $i) {
                    $this->pdo->exec('CREATE ' . ($i['UNIQUE'] == 'true' ? 'UNIQUE ' : '') . "INDEX {$t['NAME']}_{$i['NAME']} ON {$t['NAME']} ({$i['FIELDS']})");
                }
            }
        }
        private function run(string $sql, array $params = []): PDOStatement {
            $st = $this->pdo->prepare(preg_replace('/\{(\w+)\}/', '$1', $sql));
            $st->execute(array_values($params));
            return $st;
        }
        private function where(?array $c): array {
            return $c ? [' WHERE ' . implode(' AND ', array_map(fn($k) => "$k = ?", array_keys($c))), array_values($c)] : ['', []];
        }
        private function index(array $rows): array {
            $out = [];
            foreach ($rows as $r) { $out[current((array)$r)] = $r; }
            return $out;
        }
        public function insert_record(string $t, object $o): int {
            $a = (array)$o;
            $this->run("INSERT INTO $t (" . implode(',', array_keys($a)) . ') VALUES (' . rtrim(str_repeat('?,', count($a)), ',') . ')', $a);
            return (int)$this->pdo->lastInsertId();
        }
        public function update_record(string $t, object $o): void {
            $a = (array)$o; $id = $a['id']; unset($a['id']);
            $this->run("UPDATE $t SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($a))) . ' WHERE id = ?', [...array_values($a), $id]);
        }
        public function set_field(string $t, string $f, $v, array $c): void { [$w, $p] = $this->where($c); $this->run("UPDATE $t SET $f = ?$w", [$v, ...$p]); }
        public function delete_records(string $t, array $c): void { [$w, $p] = $this->where($c); $this->run("DELETE FROM $t$w", $p); }
        public function get_records(string $t, ?array $c = null, string $sort = '', string $fields = '*', int $from = 0, int $n = 0): array {
            [$w, $p] = $this->where($c);
            return $this->index($this->run("SELECT $fields FROM $t$w" . ($sort ? " ORDER BY $sort" : '') . ($n ? " LIMIT $n OFFSET $from" : ''), $p)->fetchAll());
        }
        public function get_records_select(string $t, string $w, array $p = [], string $sort = '', string $fields = '*', int $from = 0, int $n = 0): array {
            return $this->index($this->run("SELECT $fields FROM $t WHERE $w" . ($sort ? " ORDER BY $sort" : '') . ($n ? " LIMIT $n OFFSET $from" : ''), $p)->fetchAll());
        }
        public function get_records_sql(string $sql, array $p = []): array { return $this->index($this->run($sql, $p)->fetchAll()); }
        public function get_field_sql(string $sql, array $p = []) { return $this->run($sql, $p)->fetchColumn(); }
        public function get_record(string $t, array $c, string $fields = '*', int $strict = 0) {
            $r = $this->get_records($t, $c, '', $fields);
            if (!$r && $strict === MUST_EXIST) { throw new moodle_exception('invalidrecord'); }
            return $r ? reset($r) : false;
        }
        public function record_exists(string $t, array $c): bool { return (bool)$this->get_records($t, $c, '', 'id', 0, 1); }
        public function record_exists_select(string $t, string $w, array $p): bool { return (bool)$this->get_records_select($t, $w, $p, '', 'id', 0, 1); }
        public function count_records(string $t, array $c = []): int { return count($this->get_records($t, $c, '', 'id')); }
        public function get_recordset(string $t, ?array $c = null, string $sort = '') {
            return new class($this->get_records($t, $c, $sort)) extends ArrayIterator { public function close(): void {} };
        }
        public function start_delegated_transaction() {
            $this->pdo->exec('SAVEPOINT s' . ++$this->depth);
            return new class($this) {
                public function __construct(private sqlite_moodle $db) {}
                public function allow_commit(): void { $this->db->finish(true); }
                public function rollback(Throwable $e): void { $this->db->finish(false); throw $e; }
            };
        }
        public function finish(bool $ok): void {
            $s = 's' . $this->depth--;
            $this->pdo->exec(($ok ? '' : "ROLLBACK TO $s; ") . "RELEASE $s");
        }
    }
}
namespace core\lock {
    final class lock_config {
        public static function get_lock_factory(string $x) {
            return new class { public function get_lock(string $k, int $t) { return new class { public function release(): void {} }; } };
        }
    }
}
