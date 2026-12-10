<?php
// Central Hybrid Database Configuration for PCB Barcode Print Desktop (MySQL & PostgreSQL)

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

if (!defined('MYSQLI_NUM')) {
    define('MYSQLI_NUM', 2);
}
if (!defined('MYSQLI_ASSOC')) {
    define('MYSQLI_ASSOC', 1);
}
if (!defined('MYSQLI_BOTH')) {
    define('MYSQLI_BOTH', 3);
}
if (!defined('MYSQLI_STORE_RESULT')) {
    define('MYSQLI_STORE_RESULT', 0);
}

class DummyDbResult {
    public $num_rows = 0;
    public function fetch_assoc() { return null; }
    public function fetch_row() { return null; }
    public function fetch_all($mode = MYSQLI_NUM) { return []; }
    public function data_seek($offset = 0) { return true; }
    public function free() {}
    public function close() {}
}

class DummyDb {
    public $connect_errno = 0;
    public $connect_error = '';
    public $errno = 0;
    public $error = '';
    public $insert_id = 0;
    public $affected_rows = 0;

    public function __construct() {}

    public function getDriver() {
        return 'offline';
    }
    public function isPostgres() {
        return false;
    }
    public function query($sql, $resultmode = MYSQLI_STORE_RESULT) {
        return new DummyDbResult();
    }
    public function insertAndGetId($sql) {
        return 0;
    }
    public function prepare($sql) {
        return null;
    }
    public function real_escape_string($str) {
        return addslashes((string)$str);
    }
    public function escape_string($str) {
        return addslashes((string)$str);
    }
    public function set_charset($charset) {
        return true;
    }
    public function close() {
        return true;
    }
}

class PgWireResult {
    public $rows = [];
    public $columns = [];
    public $num_rows = 0;
    public $affected_rows = 0;
    private $cursor = 0;

    public function __construct(array $rows = [], array $columns = [], $affectedRows = 0) {
        $this->rows = $rows;
        $this->columns = $columns;
        $this->num_rows = count($rows);
        $this->affected_rows = (int) $affectedRows;
    }

    public function fetch_assoc() {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_row() {
        $assoc = $this->fetch_assoc();
        return $assoc === null ? null : array_values($assoc);
    }

    public function fetch_all($mode = MYSQLI_NUM) {
        if ($mode === MYSQLI_ASSOC) {
            return $this->rows;
        }
        $out = [];
        foreach ($this->rows as $row) {
            $out[] = array_values($row);
        }
        return $out;
    }

    public function data_seek($offset = 0) {
        $offset = (int) $offset;
        if ($offset < 0 || ($this->num_rows > 0 && $offset >= $this->num_rows) || ($this->num_rows === 0 && $offset > 0)) {
            return false;
        }
        $this->cursor = $offset;
        return true;
    }
}

class PgWireClient {
    private $sock = null;
    public $lastError = '';
    public $affectedRows = 0;
    public $txStatus = 'I';
    public $standardConformingStrings = true;

    public static function connect($host, $port, $db, $user, $password, $timeout = 3, &$errorMsg = '') {
        $client = new self();
        if (!$client->open($host, $port, $db, $user, $password, $timeout)) {
            $errorMsg = $client->lastError;
            return false;
        }
        return $client;
    }

    private function open($host, $port, $db, $user, $password, $timeout) {
        $timeout = max(1, (int) $timeout);
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ]);

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            $this->lastError = $errstr !== '' ? "Tidak dapat terhubung ke PostgreSQL ($host:$port): $errstr" : "Tidak dapat terhubung ke PostgreSQL ($host:$port)";
            return false;
        }

        stream_set_timeout($sock, max(15, $timeout));
        $this->sock = $sock;

        // Negotiate SSL if server supports it
        $sslReq = pack('N2', 8, 80877103);
        if (!$this->writeAll($sslReq)) {
            $this->lastError = "Gagal mengirim SSLRequest ke PostgreSQL";
            $this->close();
            return false;
        }
        $sslResp = $this->readExact(1);
        if ($sslResp === false) {
            $this->lastError = "Koneksi terputus saat negosiasi SSL PostgreSQL";
            $this->close();
            return false;
        }
        if ($sslResp === 'S') {
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (!@stream_socket_enable_crypto($this->sock, true, $cryptoMethod)) {
                $this->lastError = "Gagal mengaktifkan enkripsi TLS ke PostgreSQL";
                $this->close();
                return false;
            }
        } elseif ($sslResp !== 'N') {
            $this->lastError = "Respons SSL PostgreSQL tidak dikenali";
            $this->close();
            return false;
        }

        // Send StartupMessage (Protocol 3.0 = 196608)
        $startupBody = pack('N', 196608)
            . "user\0" . $user . "\0"
            . "database\0" . $db . "\0"
            . "client_encoding\0UTF8\0"
            . "\0";
        $startupPacket = pack('N', strlen($startupBody) + 4) . $startupBody;
        if (!$this->writeAll($startupPacket)) {
            $this->lastError = "Gagal mengirim StartupMessage ke PostgreSQL";
            $this->close();
            return false;
        }

        // Authentication & startup loop
        $scramState = null;
        while (true) {
            $msg = $this->readMessage();
            if ($msg === false) {
                if ($this->lastError === '') {
                    $this->lastError = "Koneksi terputus saat autentikasi PostgreSQL";
                }
                $this->close();
                return false;
            }

            $type = $msg['type'];
            $payload = $msg['payload'];

            if ($type === 'E') {
                $this->lastError = $this->parseErrorPayload($payload);
                $this->close();
                return false;
            } elseif ($type === 'S') {
                $this->handleParameterStatus($payload);
            } elseif ($type === 'K' || $type === 'N') {
                // BackendKeyData / NoticeResponse
            } elseif ($type === 'Z') {
                $this->txStatus = strlen($payload) > 0 ? $payload[0] : 'I';
                return true;
            } elseif ($type === 'R') {
                $authArr = unpack('N', substr($payload, 0, 4));
                $authType = $authArr[1];
                if ($authType === 0) {
                    // AuthenticationOk, wait for ReadyForQuery ('Z')
                    continue;
                } elseif ($authType === 3) {
                    // Cleartext password
                    $this->sendPacket('p', $password . "\0");
                } elseif ($authType === 5) {
                    // MD5 password
                    $salt = substr($payload, 4, 4);
                    $hash = 'md5' . md5(md5($password . $user) . $salt);
                    $this->sendPacket('p', $hash . "\0");
                } elseif ($authType === 10) {
                    // SASL
                    $mechs = explode("\0", substr($payload, 4));
                    if (!in_array('SCRAM-SHA-256', $mechs, true)) {
                        $this->lastError = "Mekanisme autentikasi SASL tidak didukung (" . implode(', ', array_filter($mechs)) . ")";
                        $this->close();
                        return false;
                    }
                    $clientNonce = base64_encode(random_bytes(18));
                    $gs2Header = 'n,,';
                    $clientFirstBare = 'n=,r=' . $clientNonce;
                    $initialResp = $gs2Header . $clientFirstBare;
                    $scramState = [
                        'clientNonce' => $clientNonce,
                        'gs2Header' => $gs2Header,
                        'clientFirstBare' => $clientFirstBare,
                        'saltedPassword' => '',
                        'authMessage' => ''
                    ];
                    $saslInit = "SCRAM-SHA-256\0" . pack('N', strlen($initialResp)) . $initialResp;
                    $this->sendPacket('p', $saslInit);
                } elseif ($authType === 11) {
                    // SASLContinue (server-first-message)
                    if (!$scramState) {
                        $this->lastError = "State SCRAM-SHA-256 tidak valid";
                        $this->close();
                        return false;
                    }
                    $serverFirst = substr($payload, 4);
                    $parts = [];
                    foreach (explode(',', $serverFirst) as $kv) {
                        $eqPos = strpos($kv, '=');
                        if ($eqPos !== false) {
                            $parts[substr($kv, 0, $eqPos)] = substr($kv, $eqPos + 1);
                        }
                    }
                    $serverNonce = $parts['r'] ?? '';
                    $saltB64 = $parts['s'] ?? '';
                    $iter = (int) ($parts['i'] ?? 0);
                    if ($serverNonce === '' || strpos($serverNonce, $scramState['clientNonce']) !== 0 || $saltB64 === '' || $iter <= 0) {
                        $this->lastError = "Challenge SCRAM-SHA-256 dari server tidak valid";
                        $this->close();
                        return false;
                    }
                    $salt = base64_decode($saltB64, true);
                    if ($salt === false) {
                        $this->lastError = "Salt SCRAM-SHA-256 tidak valid";
                        $this->close();
                        return false;
                    }
                    $saltedPassword = hash_pbkdf2('sha256', (string) $password, $salt, $iter, 32, true);
                    $clientKey = hash_hmac('sha256', 'Client Key', $saltedPassword, true);
                    $storedKey = hash('sha256', $clientKey, true);
                    $clientFinalWithoutProof = 'c=' . base64_encode($scramState['gs2Header']) . ',r=' . $serverNonce;
                    $authMessage = $scramState['clientFirstBare'] . ',' . $serverFirst . ',' . $clientFinalWithoutProof;
                    $clientSignature = hash_hmac('sha256', $authMessage, $storedKey, true);
                    $clientProof = $clientKey ^ $clientSignature;
                    $clientFinal = $clientFinalWithoutProof . ',p=' . base64_encode($clientProof);

                    $scramState['saltedPassword'] = $saltedPassword;
                    $scramState['authMessage'] = $authMessage;
                    $this->sendPacket('p', $clientFinal);
                } elseif ($authType === 12) {
                    // SASLFinal
                    if (!$scramState || $scramState['saltedPassword'] === '') {
                        $this->lastError = "Verifikasi akhir SCRAM-SHA-256 gagal";
                        $this->close();
                        return false;
                    }
                    $serverFinal = substr($payload, 4);
                    $serverKey = hash_hmac('sha256', 'Server Key', $scramState['saltedPassword'], true);
                    $expectedSig = 'v=' . base64_encode(hash_hmac('sha256', $scramState['authMessage'], $serverKey, true));
                    if (!hash_equals($expectedSig, $serverFinal)) {
                        $this->lastError = "Signature server SCRAM-SHA-256 tidak cocok";
                        $this->close();
                        return false;
                    }
                } else {
                    $this->lastError = "Tipe autentikasi PostgreSQL tidak didukung (kode: {$authType})";
                    $this->close();
                    return false;
                }
            }
        }
    }

    public function escapeString($str) {
        $clean = str_replace("\0", '', (string) $str);
        if ($this->standardConformingStrings) {
            return str_replace("'", "''", $clean);
        }
        return str_replace(["\\", "'"], ["\\\\", "''"], $clean);
    }

    public function query($sql) {
        $this->lastError = '';
        $this->affectedRows = 0;
        if (!$this->sock) {
            $this->lastError = "Koneksi PostgreSQL tidak aktif";
            return false;
        }
        if (!$this->sendPacket('Q', (string) $sql . "\0")) {
            $this->lastError = "Gagal mengirim query ke PostgreSQL";
            return false;
        }
        return $this->collectQueryResponse();
    }

    public function queryParams($sql, array $params) {
        $this->lastError = '';
        $this->affectedRows = 0;
        if (!$this->sock) {
            $this->lastError = "Koneksi PostgreSQL tidak aktif";
            return false;
        }

        $parsePayload = "\0" . (string) $sql . "\0" . pack('n', 0);
        $bindPayload = "\0\0" . pack('n', 0) . pack('n', count($params));
        foreach ($params as $val) {
            if ($val === null) {
                $bindPayload .= pack('N', -1);
            } else {
                $s = (string) $val;
                $bindPayload .= pack('N', strlen($s)) . $s;
            }
        }
        $bindPayload .= pack('n', 0);
        $descPayload = "P\0";
        $execPayload = "\0" . pack('N', 0);

        $pipeline = $this->buildPacket('P', $parsePayload)
            . $this->buildPacket('B', $bindPayload)
            . $this->buildPacket('D', $descPayload)
            . $this->buildPacket('E', $execPayload)
            . $this->buildPacket('S', '');

        if (!$this->writeAll($pipeline)) {
            $this->lastError = "Gagal mengirim prepared query ke PostgreSQL";
            return false;
        }
        return $this->collectQueryResponse();
    }

    private function collectQueryResponse() {
        $columns = null;
        $rows = [];
        $hasError = false;
        $errMsg = '';
        $affected = 0;
        $hasResultSet = false;

        while (true) {
            $msg = $this->readMessage();
            if ($msg === false) {
                $this->lastError = $this->lastError !== '' ? $this->lastError : "Koneksi PostgreSQL terputus saat membaca hasil query";
                return false;
            }
            $type = $msg['type'];
            $payload = $msg['payload'];

            if ($type === 'T') {
                $hasResultSet = true;
                $columns = $this->parseRowDescription($payload);
                $rows = [];
            } elseif ($type === 'D') {
                if ($columns !== null) {
                    $rows[] = $this->parseDataRow($payload, $columns);
                }
            } elseif ($type === 'C') {
                $tag = rtrim($payload, "\0");
                if (preg_match('/^INSERT\s+\d+\s+(\d+)$/i', $tag, $m)) {
                    $affected = (int) $m[1];
                } elseif (preg_match('/^(?:UPDATE|DELETE|MOVE|FETCH|COPY)\s+(\d+)$/i', $tag, $m)) {
                    $affected = (int) $m[1];
                } elseif (preg_match('/^SELECT\s+(\d+)$/i', $tag, $m)) {
                    $affected = (int) $m[1];
                }
            } elseif ($type === 'E') {
                $hasError = true;
                $errMsg = $this->parseErrorPayload($payload);
            } elseif ($type === 'S') {
                $this->handleParameterStatus($payload);
            } elseif ($type === 'Z') {
                $this->txStatus = strlen($payload) > 0 ? $payload[0] : 'I';
                break;
            }
        }

        if ($hasError) {
            $this->lastError = $errMsg;
            return false;
        }

        $this->affectedRows = $hasResultSet ? count($rows) : $affected;
        if ($hasResultSet) {
            return new PgWireResult($rows, $columns ?? [], $this->affectedRows);
        }
        return true;
    }

    private function parseRowDescription($payload) {
        $cntArr = unpack('n', substr($payload, 0, 2));
        $numFields = $cntArr[1];
        $offset = 2;
        $cols = [];
        for ($i = 0; $i < $numFields; $i++) {
            $nulPos = strpos($payload, "\0", $offset);
            if ($nulPos === false) {
                break;
            }
            $cols[] = substr($payload, $offset, $nulPos - $offset);
            $offset = $nulPos + 1 + 18;
        }
        return $cols;
    }

    private function parseDataRow($payload, array $columns) {
        $cntArr = unpack('n', substr($payload, 0, 2));
        $numCols = $cntArr[1];
        $offset = 2;
        $row = [];
        for ($i = 0; $i < $numCols; $i++) {
            $lenArr = unpack('N', substr($payload, $offset, 4));
            $colLen = $lenArr[1];
            $offset += 4;
            $colName = $columns[$i] ?? ('col_' . $i);
            if ($colLen < 0 || $colLen === 0xFFFFFFFF) {
                $row[$colName] = null;
            } else {
                $row[$colName] = substr($payload, $offset, $colLen);
                $offset += $colLen;
            }
        }
        return $row;
    }

    private function parseErrorPayload($payload) {
        $fields = [];
        $len = strlen($payload);
        $i = 0;
        while ($i < $len) {
            $code = $payload[$i];
            if ($code === "\0") {
                break;
            }
            $i++;
            $nulPos = strpos($payload, "\0", $i);
            if ($nulPos === false) {
                $fields[$code] = substr($payload, $i);
                break;
            }
            $fields[$code] = substr($payload, $i, $nulPos - $i);
            $i = $nulPos + 1;
        }
        $msg = $fields['M'] ?? 'PostgreSQL error';
        if (!empty($fields['D'])) {
            $msg .= ' (' . $fields['D'] . ')';
        }
        return $msg;
    }

    private function handleParameterStatus($payload) {
        $parts = explode("\0", $payload);
        if (isset($parts[0], $parts[1]) && $parts[0] === 'standard_conforming_strings') {
            $this->standardConformingStrings = (strtolower($parts[1]) === 'on');
        }
    }

    private function buildPacket($type, $payload) {
        return $type . pack('N', strlen($payload) + 4) . $payload;
    }

    private function sendPacket($type, $payload) {
        return $this->writeAll($this->buildPacket($type, $payload));
    }

    private function writeAll($data) {
        if (!$this->sock) {
            return false;
        }
        $total = strlen($data);
        $written = 0;
        while ($written < $total) {
            $n = @fwrite($this->sock, substr($data, $written));
            if ($n === false || $n === 0) {
                return false;
            }
            $written += $n;
        }
        return true;
    }

    private function readExact($len) {
        if ($len === 0) {
            return '';
        }
        $buf = '';
        while (strlen($buf) < $len) {
            $chunk = @fread($this->sock, $len - strlen($buf));
            if ($chunk === false || $chunk === '') {
                return false;
            }
            $buf .= $chunk;
        }
        return $buf;
    }

    private function readMessage() {
        $header = $this->readExact(5);
        if ($header === false) {
            return false;
        }
        $type = $header[0];
        $lenArr = unpack('N', substr($header, 1, 4));
        $len = $lenArr[1];
        $payloadLen = $len - 4;
        if ($payloadLen < 0) {
            return false;
        }
        $payload = $this->readExact($payloadLen);
        if ($payload === false) {
            return false;
        }
        return ['type' => $type, 'payload' => $payload];
    }

    public function close() {
        if ($this->sock) {
            @fwrite($this->sock, 'X' . pack('N', 4));
            @fclose($this->sock);
            $this->sock = null;
        }
        return true;
    }
}

class HybridDbResult {
    public $num_rows = 0;
    private $driver;
    private $mysqliRes = null;
    private $pgRes = null;
    private $pgWireRes = null;

    public function __construct($driver, $res) {
        $this->driver = $driver;
        if ($driver === 'mysql') {
            $this->mysqliRes = $res;
            $this->num_rows = $res ? (int) $res->num_rows : 0;
        } elseif ($res instanceof PgWireResult) {
            $this->pgWireRes = $res;
            $this->num_rows = $res->num_rows;
        } else {
            $this->pgRes = $res;
            $this->num_rows = $res ? (int) @pg_num_rows($res) : 0;
        }
    }

    public function fetch_assoc() {
        if ($this->driver === 'mysql') {
            return $this->mysqliRes ? $this->mysqliRes->fetch_assoc() : null;
        }
        if ($this->pgWireRes) {
            return $this->pgWireRes->fetch_assoc();
        }
        if (!$this->pgRes) {
            return null;
        }
        $row = @pg_fetch_assoc($this->pgRes);
        return ($row === false) ? null : $row;
    }

    public function fetch_row() {
        if ($this->driver === 'mysql') {
            return $this->mysqliRes ? $this->mysqliRes->fetch_row() : null;
        }
        if ($this->pgWireRes) {
            return $this->pgWireRes->fetch_row();
        }
        if (!$this->pgRes) {
            return null;
        }
        $row = @pg_fetch_row($this->pgRes);
        return ($row === false) ? null : $row;
    }

    public function fetch_all($mode = MYSQLI_NUM) {
        if ($this->driver === 'mysql') {
            return $this->mysqliRes ? $this->mysqliRes->fetch_all($mode) : [];
        }
        if ($this->pgWireRes) {
            return $this->pgWireRes->fetch_all($mode);
        }
        if (!$this->pgRes) {
            return [];
        }
        if ($mode === MYSQLI_ASSOC) {
            $all = @pg_fetch_all($this->pgRes, PGSQL_ASSOC);
            return is_array($all) ? $all : [];
        }
        $rows = [];
        @pg_result_seek($this->pgRes, 0);
        while ($row = @pg_fetch_row($this->pgRes)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function data_seek($offset = 0) {
        $offset = max(0, (int) $offset);
        if ($this->driver === 'mysql') {
            return $this->mysqliRes ? $this->mysqliRes->data_seek($offset) : false;
        }
        if ($this->pgWireRes) {
            return $this->pgWireRes->data_seek($offset);
        }
        if (!$this->pgRes) {
            return false;
        }
        if ($this->num_rows === 0 && $offset === 0) {
            return true;
        }
        return @pg_result_seek($this->pgRes, $offset);
    }

    public function free() {
        if ($this->driver === 'mysql') {
            if ($this->mysqliRes) {
                $this->mysqliRes->free();
                $this->mysqliRes = null;
            }
        } elseif ($this->pgWireRes) {
            $this->pgWireRes = null;
        } else {
            if ($this->pgRes) {
                @pg_free_result($this->pgRes);
                $this->pgRes = null;
            }
        }
    }

    public function close() {
        $this->free();
    }
}

class HybridStmt {
    private $driver;
    private $mysqliStmt = null;
    private $pgConn = null;
    private $sql = '';
    private $params = [];
    private $pgRes = null;
    private $pgWireRes = null;
    public $error = '';

    public function __construct($driver, $mysqliStmt = null, $pgConn = null, $sql = '') {
        $this->driver = $driver;
        $this->mysqliStmt = $mysqliStmt;
        $this->pgConn = $pgConn;
        $this->sql = (string) $sql;
    }

    public function bind_param($types, &...$vars) {
        if ($this->driver === 'mysql') {
            return $this->mysqliStmt ? $this->mysqliStmt->bind_param($types, ...$vars) : false;
        }
        $this->params = [];
        foreach ($vars as $v) {
            $this->params[] = $v;
        }
        return true;
    }

    public function execute() {
        if ($this->driver === 'mysql') {
            $ok = $this->mysqliStmt ? $this->mysqliStmt->execute() : false;
            if (!$ok && $this->mysqliStmt) {
                $this->error = (string) $this->mysqliStmt->error;
            }
            return $ok;
        }
        $pgSql = $this->convertPlaceholdersToPg($this->sql);
        if ($this->pgConn instanceof PgWireClient) {
            $res = $this->pgConn->queryParams($pgSql, $this->params);
            if ($res === false) {
                $this->error = $this->pgConn->lastError;
                $this->pgWireRes = null;
                return false;
            }
            $this->error = '';
            $this->pgWireRes = ($res instanceof PgWireResult) ? $res : null;
            return true;
        }
        $res = @pg_query_params($this->pgConn, $pgSql, $this->params);
        if ($res === false) {
            $this->error = (string) @pg_last_error($this->pgConn);
            $this->pgRes = null;
            return false;
        }
        $this->error = '';
        $this->pgRes = $res;
        return true;
    }

    public function get_result() {
        if ($this->driver === 'mysql') {
            $res = $this->mysqliStmt ? $this->mysqliStmt->get_result() : false;
            return $res ? new HybridDbResult('mysql', $res) : false;
        }
        if ($this->pgWireRes) {
            return new HybridDbResult('pgsql', $this->pgWireRes);
        }
        return $this->pgRes ? new HybridDbResult('pgsql', $this->pgRes) : false;
    }

    public function close() {
        if ($this->driver === 'mysql') {
            return $this->mysqliStmt ? $this->mysqliStmt->close() : true;
        }
        $this->pgWireRes = null;
        if ($this->pgRes) {
            @pg_free_result($this->pgRes);
            $this->pgRes = null;
        }
        return true;
    }

    private function convertPlaceholdersToPg($sql) {
        $out = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $paramIdx = 1;
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($ch === "'" && !$inDouble) {
                if ($inSingle && $i + 1 < $len && $sql[$i + 1] === "'") {
                    $out .= "''";
                    $i++;
                    continue;
                }
                $inSingle = !$inSingle;
                $out .= $ch;
            } elseif ($ch === '"' && !$inSingle) {
                $inDouble = !$inDouble;
                $out .= $ch;
            } elseif ($ch === '?' && !$inSingle && !$inDouble) {
                $out .= '$' . $paramIdx++;
            } else {
                $out .= $ch;
            }
        }
        return $out;
    }
}

class HybridDb {
    public $connect_errno = 0;
    public $connect_error = '';
    public $errno = 0;
    public $error = '';
    public $insert_id = 0;
    public $affected_rows = 0;

    private $driver;
    private $mysqli = null;
    private $pgConn = null;

    public function __construct($driver, $mysqli = null, $pgConn = null) {
        $this->driver = $driver;
        $this->mysqli = $mysqli;
        $this->pgConn = $pgConn;
    }

    public function getDriver() {
        return $this->driver;
    }

    public function isPostgres() {
        return $this->driver === 'pgsql';
    }

    public function getRawConnection() {
        return $this->driver === 'mysql' ? $this->mysqli : $this->pgConn;
    }

    public function real_escape_string($str) {
        if ($this->driver === 'mysql') {
            return $this->mysqli->real_escape_string((string) $str);
        }
        if ($this->pgConn instanceof PgWireClient) {
            return $this->pgConn->escapeString($str);
        }
        return pg_escape_string($this->pgConn, (string) $str);
    }

    public function escape_string($str) {
        return $this->real_escape_string($str);
    }

    public function set_charset($charset) {
        if ($this->driver === 'mysql') {
            return $this->mysqli->set_charset($charset);
        }
        if ($this->pgConn instanceof PgWireClient) {
            return true;
        }
        return @pg_set_client_encoding($this->pgConn, 'UTF8') === 0;
    }

    public function prepare($sql) {
        if ($this->driver === 'mysql') {
            $stmt = $this->mysqli->prepare($sql);
            if (!$stmt) {
                $this->errno = (int) $this->mysqli->errno;
                $this->error = (string) $this->mysqli->error;
                return false;
            }
            return new HybridStmt('mysql', $stmt);
        }
        return new HybridStmt('pgsql', null, $this->pgConn, $sql);
    }

    public function query($sql, $resultmode = MYSQLI_STORE_RESULT) {
        $this->errno = 0;
        $this->error = '';
        $this->insert_id = 0;
        $this->affected_rows = 0;

        if ($this->driver === 'mysql') {
            $res = $this->mysqli->query($sql, $resultmode);
            $this->errno = (int) $this->mysqli->errno;
            $this->error = (string) $this->mysqli->error;
            $this->insert_id = (int) $this->mysqli->insert_id;
            $this->affected_rows = (int) $this->mysqli->affected_rows;
            if ($res instanceof mysqli_result) {
                return new HybridDbResult('mysql', $res);
            }
            return $res;
        }

        $pgSql = $this->translateSqlForPg($sql);
        if ($this->pgConn instanceof PgWireClient) {
            $res = $this->pgConn->query($pgSql);
            if ($res === false) {
                $this->errno = 1;
                $this->error = $this->pgConn->lastError;
                return false;
            }
            $this->affected_rows = $this->pgConn->affectedRows;
            if ($res instanceof PgWireResult) {
                return new HybridDbResult('pgsql', $res);
            }
            if (preg_match('/^\s*INSERT\s+INTO\s+/i', $pgSql)
                && $this->affected_rows > 0
                && $this->pgConn->txStatus === 'I'
            ) {
                $idRes = $this->pgConn->query('SELECT LASTVAL() AS id');
                if ($idRes instanceof PgWireResult && $idRes->num_rows > 0) {
                    $idRow = $idRes->fetch_row();
                    $this->insert_id = (int) ($idRow[0] ?? 0);
                }
            }
            return true;
        }

        $res = @pg_query($this->pgConn, $pgSql);
        if ($res === false) {
            $this->errno = 1;
            $this->error = (string) @pg_last_error($this->pgConn);
            return false;
        }

        $this->affected_rows = (int) @pg_affected_rows($res);
        $numFields = (int) @pg_num_fields($res);

        if ($numFields > 0) {
            return new HybridDbResult('pgsql', $res);
        }

        if (preg_match('/^\s*INSERT\s+INTO\s+/i', $pgSql)
            && $this->affected_rows > 0
            && @pg_transaction_status($this->pgConn) === PGSQL_TRANSACTION_IDLE
        ) {
            $idRes = @pg_query($this->pgConn, 'SELECT LASTVAL()');
            if ($idRes !== false) {
                if (@pg_num_rows($idRes) > 0) {
                    $this->insert_id = (int) @pg_fetch_result($idRes, 0, 0);
                }
                @pg_free_result($idRes);
            }
        }

        @pg_free_result($res);
        return true;
    }

    public function insertAndGetId($sql) {
        if ($this->driver === 'mysql') {
            $ok = $this->query($sql);
            return $ok ? (int) $this->insert_id : 0;
        }

        $this->errno = 0;
        $this->error = '';
        $this->insert_id = 0;
        $this->affected_rows = 0;

        $pgSql = rtrim($this->translateSqlForPg($sql), " \t\n\r\0\x0B;");
        if (!preg_match('/\bRETURNING\b/i', $pgSql)) {
            $pgSql .= ' RETURNING id';
        }
        if ($this->pgConn instanceof PgWireClient) {
            $res = $this->pgConn->query($pgSql);
            if ($res === false) {
                $ok = $this->query($sql);
                return $ok ? (int) $this->insert_id : 0;
            }
            $this->affected_rows = $this->pgConn->affectedRows;
            if ($res instanceof PgWireResult && $res->num_rows > 0) {
                $row = $res->fetch_row();
                $this->insert_id = (int) ($row[0] ?? 0);
            }
            return (int) $this->insert_id;
        }

        $res = @pg_query($this->pgConn, $pgSql);
        if ($res === false) {
            // Fallback if table has no 'id' column
            $ok = $this->query($sql);
            return $ok ? (int) $this->insert_id : 0;
        }
        $this->affected_rows = (int) @pg_affected_rows($res);
        if (@pg_num_rows($res) > 0) {
            $this->insert_id = (int) @pg_fetch_result($res, 0, 0);
        }
        @pg_free_result($res);
        return (int) $this->insert_id;
    }

    public function multi_query($sql) {
        $this->errno = 0;
        $this->error = '';
        if ($this->driver === 'mysql') {
            $ok = $this->mysqli->multi_query($sql);
            $this->errno = (int) $this->mysqli->errno;
            $this->error = (string) $this->mysqli->error;
            return $ok;
        }
        if ($this->pgConn instanceof PgWireClient) {
            $res = $this->pgConn->query($sql);
            if ($res === false) {
                $this->errno = 1;
                $this->error = $this->pgConn->lastError;
                return false;
            }
            return true;
        }
        $res = @pg_query($this->pgConn, $sql);
        if ($res === false) {
            $this->errno = 1;
            $this->error = (string) @pg_last_error($this->pgConn);
            return false;
        }
        @pg_free_result($res);
        return true;
    }

    public function store_result() {
        if ($this->driver === 'mysql') {
            return $this->mysqli->store_result();
        }
        return false;
    }

    public function more_results() {
        if ($this->driver === 'mysql') {
            return $this->mysqli->more_results();
        }
        return false;
    }

    public function next_result() {
        if ($this->driver === 'mysql') {
            $ok = $this->mysqli->next_result();
            $this->errno = (int) $this->mysqli->errno;
            $this->error = (string) $this->mysqli->error;
            return $ok;
        }
        return false;
    }

    public function close() {
        if ($this->driver === 'mysql') {
            return $this->mysqli ? $this->mysqli->close() : true;
        }
        if ($this->pgConn instanceof PgWireClient) {
            $ok = $this->pgConn->close();
            $this->pgConn = null;
            return $ok;
        }
        if ($this->pgConn) {
            $ok = @pg_close($this->pgConn);
            $this->pgConn = null;
            return $ok;
        }
        return true;
    }

    private function translateSqlForPg($sql) {
        $trimmed = ltrim((string) $sql);
        if (preg_match('/^INSERT\s+IGNORE\s+INTO\s+/i', $trimmed)) {
            $pgSql = preg_replace('/^INSERT\s+IGNORE\s+INTO\s+/i', 'INSERT INTO ', $trimmed, 1);
            $pgSql = rtrim($pgSql, " \t\n\r\0\x0B;");
            if (!preg_match('/\bON\s+CONFLICT\b/i', $pgSql)) {
                $pgSql .= ' ON CONFLICT DO NOTHING';
            }
            return $pgSql;
        }
        return $sql;
    }
}

function isAppOfflineMode() {
    if (isset($_GET['mode'])) {
        return $_GET['mode'] === 'offline';
    }
    if (isset($_SESSION['app_mode'])) {
        return $_SESSION['app_mode'] === 'offline';
    }
    if (isset($_COOKIE['app_mode'])) {
        return $_COOKIE['app_mode'] === 'offline';
    }
    return false;
}

function getDbConfigFile() {
    return __DIR__ . DIRECTORY_SEPARATOR . 'db_config.json';
}

function getDefaultDbConfig() {
    return [
        'driver' => 'mysql',
        'host' => '192.168.88.254',
        'fallback_host' => '192.168.2.254',
        'port' => 3307,
        'username' => 'root',
        'password' => '',
        'database' => 'test',
        'timeout' => 3
    ];
}

function normalizeDbDriver($driver, $port = null) {
    $d = strtolower(trim((string) $driver));
    if ($d === 'pgsql' || $d === 'postgres' || $d === 'postgresql') {
        return 'pgsql';
    }
    if ($d === 'mysql' || $d === 'mysqli') {
        return 'mysql';
    }
    if ((int) $port === 5432) {
        return 'pgsql';
    }
    return 'mysql';
}

function getDbConfig() {
    $default = getDefaultDbConfig();

    $file = getDbConfigFile();
    if (file_exists($file)) {
        $content = @file_get_contents($file);
        $json = @json_decode($content, true);
        if (is_array($json)) {
            $merged = array_merge($default, $json);
            $driver = normalizeDbDriver($json['driver'] ?? '', $json['port'] ?? null);
            $merged['driver'] = $driver;

            if (empty($json['port'])) {
                $merged['port'] = ($driver === 'pgsql') ? 5432 : 3306;
            } else {
                $merged['port'] = (int) $json['port'];
            }

            // Preserve non-office configs from older db_config.json without injecting office fallback
            if (!array_key_exists('fallback_host', $json)) {
                $hostVal = trim((string)($merged['host'] ?? ''));
                if ($driver === 'mysql' && $hostVal === '192.168.88.254') {
                    $merged['fallback_host'] = '192.168.2.254';
                } elseif ($driver === 'mysql' && $hostVal === '192.168.2.254') {
                    $merged['fallback_host'] = '192.168.88.254';
                } else {
                    $merged['fallback_host'] = '';
                }
            }
            return $merged;
        }
    }
    return $default;
}

function getDbCandidateHosts(array $cfg) {
    $rawHosts = [];
    $primary = trim((string)($cfg['host'] ?? ''));
    $rawHosts[] = $primary !== '' ? $primary : '127.0.0.1';

    $fallback = $cfg['fallback_host'] ?? '';
    if (is_array($fallback)) {
        foreach ($fallback as $fb) {
            $fbTrim = trim((string)$fb);
            if ($fbTrim !== '') {
                $rawHosts[] = $fbTrim;
            }
        }
    } else {
        foreach (explode(',', (string)$fallback) as $fb) {
            $fbTrim = trim($fb);
            if ($fbTrim !== '') {
                $rawHosts[] = $fbTrim;
            }
        }
    }

    return array_values(array_unique($rawHosts));
}

function getDbConfigSignature(array $cfg) {
    $driver = normalizeDbDriver($cfg['driver'] ?? 'mysql', $cfg['port'] ?? null);
    $defaultPort = ($driver === 'pgsql') ? 5432 : 3306;
    return md5(json_encode([
        $driver,
        getDbCandidateHosts($cfg),
        !empty($cfg['port']) ? (int)$cfg['port'] : $defaultPort,
        isset($cfg['username']) ? (string)$cfg['username'] : 'root',
        isset($cfg['password']) ? (string)$cfg['password'] : '',
        isset($cfg['database']) ? (string)$cfg['database'] : 'test'
    ]));
}

function clearResolvedDbHostCache() {
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['resolved_db_key'], $_SESSION['resolved_db_host'], $_SESSION['app_schema_verified_key']);
    }
}

function cacheResolvedDbHost(array $cfg, $host) {
    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE && $host !== null && $host !== '') {
        $_SESSION['resolved_db_key'] = getDbConfigSignature($cfg);
        $_SESSION['resolved_db_host'] = $host;
    }
}

function saveDbConfig(array $config) {
    $file = getDbConfigFile();
    $current = getDbConfig();
    $merged = array_merge($current, $config);
    $merged['driver'] = normalizeDbDriver($merged['driver'] ?? 'mysql', $merged['port'] ?? null);
    clearResolvedDbHostCache();
    return (bool) @file_put_contents($file, json_encode($merged, JSON_PRETTY_PRINT));
}

function escapePgConnInfoValue($val) {
    $s = str_replace('\\', '\\\\', (string) $val);
    $s = str_replace("'", "\\'", $s);
    return "'" . $s . "'";
}

function tryConnectDbHost($host, $user, $pass, $db, $port, $timeout, &$errorMsg = '', $driver = 'mysql') {
    $driver = normalizeDbDriver($driver, $port);
    $timeout = max(1, (int) $timeout);

    if ($driver === 'pgsql') {
        $wireErr = '';
        $pgWire = PgWireClient::connect($host, (int) $port, $db, $user, $pass, $timeout, $wireErr);
        if ($pgWire !== false) {
            return new HybridDb('pgsql', null, $pgWire);
        }
        $errorMsg = $wireErr !== '' ? $wireErr : "Tidak dapat terhubung ke PostgreSQL ($host:$port)";
        return false;
    }

    $conn = mysqli_init();
    if (!$conn) {
        $errorMsg = "Gagal inisialisasi driver MySQLi";
        return false;
    }

    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, $timeout);

    $connected = @$conn->real_connect($host, $user, $pass, $db, $port);
    if (!$connected || $conn->connect_errno) {
        $errorMsg = $conn->connect_error ?: "Tidak dapat terhubung ke MySQL ($host:$port)";
        @$conn->close();
        return false;
    }

    $conn->set_charset('utf8mb4');
    return new HybridDb('mysql', $conn, null);
}

function connectDbWithConfig(array $cfg, $useSessionCache = true, $timeoutOverride = null, &$activeHost = null, &$errorMsg = '', &$usedFallback = false) {
    $driver = normalizeDbDriver($cfg['driver'] ?? 'mysql', $cfg['port'] ?? null);
    $defaultPort = ($driver === 'pgsql') ? 5432 : 3306;
    $candidates = getDbCandidateHosts($cfg);
    $primaryHost = $candidates[0];
    $port = !empty($cfg['port']) ? (int)$cfg['port'] : $defaultPort;
    $user = isset($cfg['username']) ? (string)$cfg['username'] : 'root';
    $pass = isset($cfg['password']) ? (string)$cfg['password'] : '';
    $db   = isset($cfg['database']) ? (string)$cfg['database'] : ($driver === 'pgsql' ? 'pcb_barcode' : 'test');
    $timeout = $timeoutOverride !== null
        ? max(1, (int)$timeoutOverride)
        : (!empty($cfg['timeout']) ? max(1, (int)$cfg['timeout']) : 3);

    $sig = getDbConfigSignature($cfg);
    $tryOrder = $candidates;

    if ($useSessionCache && php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        if (isset($_SESSION['resolved_db_key'], $_SESSION['resolved_db_host'])
            && $_SESSION['resolved_db_key'] === $sig
            && in_array($_SESSION['resolved_db_host'], $candidates, true)
        ) {
            $cached = $_SESSION['resolved_db_host'];
            if ($cached !== $candidates[0]) {
                $tryOrder = array_values(array_unique(array_merge([$cached], $candidates)));
            }
        }
    }

    $lastErr = '';
    foreach ($tryOrder as $candidate) {
        $hostErr = '';
        $conn = tryConnectDbHost($candidate, $user, $pass, $db, $port, $timeout, $hostErr, $driver);
        if ($conn !== false) {
            $activeHost = $candidate;
            $usedFallback = ($candidate !== $primaryHost);
            $errorMsg = '';
            if ($useSessionCache) {
                cacheResolvedDbHost($cfg, $candidate);
            }
            return $conn;
        }
        $lastErr = $hostErr;
    }

    if ($useSessionCache) {
        clearResolvedDbHostCache();
    }

    $activeHost = null;
    $usedFallback = false;
    $driverLabel = ($driver === 'pgsql') ? 'PostgreSQL' : 'MySQL';
    if (count($candidates) > 1) {
        $errorMsg = "Tidak dapat terhubung ke {$driverLabel} (" . implode(' / ', $candidates) . " port $port): " . $lastErr;
    } else {
        $errorMsg = $lastErr;
    }
    return false;
}

function getDbConnection($redirectOnError = true) {
    // If in Offline Mode, never connect to DB and return safe dummy object
    if (isAppOfflineMode()) {
        return new DummyDb();
    }

    $cfg = getDbConfig();
    $activeHost = null;
    $errMsg = '';
    $usedFallback = false;
    $conn = connectDbWithConfig($cfg, true, null, $activeHost, $errMsg, $usedFallback);
    if ($conn === false) {
        if ($redirectOnError && php_sapi_name() !== 'cli') {
            redirectToDbSetup($errMsg);
        }
        return false;
    }

    return $conn;
}

function redirectToDbSetup($error = '') {
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($script === 'db_setup.php') {
        return;
    }
    $url = 'db_setup.php' . ($error ? '?error=' . urlencode($error) : '');
    if (!headers_sent()) {
        header("Location: $url");
    } else {
        echo "<script>window.location.href = " . json_encode($url) . ";</script>";
    }
    exit;
}

// =========================================================================
// Hybrid Schema Introspection & Auto-Migration Helpers
// =========================================================================

function dbTableExists($conn, $tableName) {
    if (!$conn || $conn instanceof DummyDb) {
        return false;
    }
    $safe = $conn->real_escape_string((string) $tableName);
    if ($conn->isPostgres()) {
        $res = $conn->query("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = '$safe' LIMIT 1");
        return $res && $res->num_rows > 0;
    }
    $res = $conn->query("SHOW TABLES LIKE '$safe'");
    return $res && $res->num_rows > 0;
}

function dbGetColumns($conn, $tableName) {
    $cols = [];
    if (!$conn || $conn instanceof DummyDb) {
        return $cols;
    }
    $safeTbl = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $tableName);
    if ($safeTbl === '') {
        return $cols;
    }
    if ($conn->isPostgres()) {
        $res = $conn->query(
            "SELECT column_name AS field_name, data_type, character_maximum_length, is_nullable "
            . "FROM information_schema.columns "
            . "WHERE table_schema = 'public' AND table_name = '$safeTbl' "
            . "ORDER BY ordinal_position ASC"
        );
        while ($res && $row = $res->fetch_assoc()) {
            $typeStr = $row['data_type'];
            if (!empty($row['character_maximum_length'])) {
                $typeStr .= '(' . $row['character_maximum_length'] . ')';
            }
            $cols[] = [
                'Field' => $row['field_name'],
                'Type' => $typeStr,
                'Null' => $row['is_nullable']
            ];
        }
        return $cols;
    }

    $res = $conn->query("SHOW COLUMNS FROM `{$safeTbl}`");
    while ($res && $row = $res->fetch_assoc()) {
        $cols[] = $row;
    }
    return $cols;
}

function dbColumnExists($conn, $tableName, $columnName) {
    if (!$conn || $conn instanceof DummyDb) {
        return false;
    }
    $safeTbl = $conn->real_escape_string((string) $tableName);
    $safeCol = $conn->real_escape_string((string) $columnName);
    if ($conn->isPostgres()) {
        $res = $conn->query(
            "SELECT 1 FROM information_schema.columns "
            . "WHERE table_schema = 'public' AND table_name = '$safeTbl' AND column_name = '$safeCol' LIMIT 1"
        );
        return $res && $res->num_rows > 0;
    }
    $cleanTbl = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $tableName);
    $res = $conn->query("SHOW COLUMNS FROM `{$cleanTbl}` LIKE '$safeCol'");
    return $res && $res->num_rows > 0;
}

function dbListAppTables($conn) {
    $tables = [];
    if (!$conn || $conn instanceof DummyDb) {
        return $tables;
    }
    if ($conn->isPostgres()) {
        $res = $conn->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY table_name ASC");
        while ($res && $row = $res->fetch_assoc()) {
            $tables[] = $row['table_name'];
        }
        return $tables;
    }
    $res = $conn->query("SHOW TABLES");
    while ($res && $row = $res->fetch_row()) {
        $tables[] = $row[0];
    }
    return $tables;
}

function pgEnsureSerialIdColumn($conn, $tableName) {
    $safeTbl = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $tableName);
    if ($safeTbl === '') {
        return;
    }
    $colRes = $conn->query(
        "SELECT column_default FROM information_schema.columns "
        . "WHERE table_schema = 'public' AND table_name = '$safeTbl' AND column_name = 'id' LIMIT 1"
    );
    if (!$colRes || $colRes->num_rows === 0) {
        return;
    }
    $colRow = $colRes->fetch_assoc();
    $defaultVal = (string) ($colRow['column_default'] ?? '');
    if ($defaultVal === '' || stripos($defaultVal, 'nextval(') === false) {
        $seqName = $safeTbl . '_id_seq';
        $conn->query("CREATE SEQUENCE IF NOT EXISTS {$seqName}");
        $conn->query("ALTER TABLE {$safeTbl} ALTER COLUMN id SET DEFAULT nextval('{$seqName}')");
        $conn->query("ALTER SEQUENCE {$seqName} OWNED BY {$safeTbl}.id");
    }
    $conn->query(
        "SELECT setval(pg_get_serial_sequence('{$safeTbl}', 'id'), COALESCE((SELECT MAX(id) FROM {$safeTbl}), 1), (SELECT COUNT(*) > 0 FROM {$safeTbl}))"
    );
}

function ensureAppDbSchema($conn, $force = false) {
    if (!$conn || $conn instanceof DummyDb) {
        return;
    }

    $cfg = getDbConfig();
    $sig = getDbConfigSignature($cfg);
    if (!$force && php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        if (isset($_SESSION['app_schema_verified_key']) && $_SESSION['app_schema_verified_key'] === $sig) {
            return;
        }
    }

    if ($conn->isPostgres()) {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS users (
                id SERIAL PRIMARY KEY,
                username VARCHAR(50) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                role VARCHAR(50) DEFAULT NULL,
                plain_password VARCHAR(255) DEFAULT NULL
            )"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS batch (
                id SERIAL PRIMARY KEY,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL
            )"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nomor_barcode (
                id SERIAL PRIMARY KEY,
                nomor VARCHAR(100) NOT NULL,
                batch_id INT DEFAULT NULL,
                wo VARCHAR(100) DEFAULT NULL
            )"
        );
        $conn->query("CREATE INDEX IF NOT EXISTS idx_nomor_barcode_batch_id ON nomor_barcode (batch_id)");
        $conn->query("CREATE INDEX IF NOT EXISTS idx_nomor_barcode_wo ON nomor_barcode (wo)");
        $conn->query(
            "CREATE TABLE IF NOT EXISTS log_print (
                id SERIAL PRIMARY KEY,
                batch_id INT DEFAULT NULL,
                nama_batch VARCHAR(255) DEFAULT NULL,
                start_number VARCHAR(100) DEFAULT NULL,
                end_number VARCHAR(100) DEFAULT NULL,
                printed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL
            )"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_batch (
                id SERIAL PRIMARY KEY,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_nomor_barcode (
                id SERIAL PRIMARY KEY,
                nomor VARCHAR(100) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                batch_id INT DEFAULT NULL,
                is_printed SMALLINT NOT NULL DEFAULT 0,
                printed_at TIMESTAMP NULL DEFAULT NULL,
                printed_by VARCHAR(100) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uniq_ev_batch_nomor UNIQUE (batch_id, nomor)
            )"
        );
        $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_nomor_wo ON ev_charger_nomor_barcode (wo)");
        $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_nomor_batch_id ON ev_charger_nomor_barcode (batch_id)");
        $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_nomor_batch_printed ON ev_charger_nomor_barcode (batch_id, is_printed)");
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nameplate_batch (
                id SERIAL PRIMARY KEY,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nameplate_nomor_barcode (
                id SERIAL PRIMARY KEY,
                nomor VARCHAR(100) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                batch_id INT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $conn->query("CREATE INDEX IF NOT EXISTS idx_np_nomor_wo ON nameplate_nomor_barcode (wo)");
        $conn->query("CREATE INDEX IF NOT EXISTS idx_np_nomor_batch_id ON nameplate_nomor_barcode (batch_id)");
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nameplate_log_print (
                id SERIAL PRIMARY KEY,
                start_number VARCHAR(100) NOT NULL,
                end_number VARCHAR(100) NOT NULL,
                batch_id INT NOT NULL UNIQUE,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL
            )"
        );
        $conn->query("CREATE INDEX IF NOT EXISTS idx_np_log_wo ON nameplate_log_print (wo)");
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_log_print (
                id SERIAL PRIMARY KEY,
                start_number VARCHAR(100) NOT NULL,
                end_number VARCHAR(100) NOT NULL,
                batch_id INT NOT NULL,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                manual_wo VARCHAR(100) DEFAULT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL
            )"
        );
        $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_log_batch_id ON ev_charger_log_print (batch_id)");
        $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_log_wo ON ev_charger_log_print (wo)");
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_sn_log_print (
                id SERIAL PRIMARY KEY,
                total_printed INT NOT NULL,
                start_sn VARCHAR(100) DEFAULT NULL,
                end_sn VARCHAR(100) DEFAULT NULL,
                prod_date VARCHAR(100) DEFAULT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL
            )"
        );
        $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_sn_printed_at ON ev_charger_sn_log_print (printed_at)");
        $conn->query(
            "CREATE TABLE IF NOT EXISTS machine_id_log_print (
                id SERIAL PRIMARY KEY,
                total_printed INT NOT NULL,
                start_id VARCHAR(100) DEFAULT NULL,
                end_id VARCHAR(100) DEFAULT NULL,
                machine_type VARCHAR(150) DEFAULT NULL,
                machine_brand VARCHAR(150) DEFAULT NULL,
                prod_date VARCHAR(100) DEFAULT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL
            )"
        );
        $conn->query("CREATE INDEX IF NOT EXISTS idx_mch_printed_at ON machine_id_log_print (printed_at)");
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_type_option (
                id SERIAL PRIMARY KEY,
                option_name VARCHAR(190) NOT NULL UNIQUE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS type_meter_option (
                id SERIAL PRIMARY KEY,
                option_name VARCHAR(100) NOT NULL UNIQUE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )"
        );

        // Upgrades for existing / externally migrated PG tables
        if (!dbColumnExists($conn, 'users', 'plain_password')) {
            $conn->query("ALTER TABLE users ADD COLUMN plain_password VARCHAR(255) DEFAULT NULL");
        }
        foreach (['log_print', 'nameplate_log_print', 'ev_charger_log_print'] as $tbl) {
            if (dbTableExists($conn, $tbl) && !dbColumnExists($conn, $tbl, 'username')) {
                $conn->query("ALTER TABLE {$tbl} ADD COLUMN username VARCHAR(100) DEFAULT NULL");
            }
        }
        if (!dbColumnExists($conn, 'ev_charger_nomor_barcode', 'is_printed')) {
            $conn->query("ALTER TABLE ev_charger_nomor_barcode ADD COLUMN is_printed SMALLINT NOT NULL DEFAULT 0");
            $conn->query("ALTER TABLE ev_charger_nomor_barcode ADD COLUMN printed_at TIMESTAMP NULL DEFAULT NULL");
            $conn->query("ALTER TABLE ev_charger_nomor_barcode ADD COLUMN printed_by VARCHAR(100) DEFAULT NULL");
            $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_nomor_batch_printed ON ev_charger_nomor_barcode (batch_id, is_printed)");
        }
        if (!dbColumnExists($conn, 'ev_charger_log_print', 'manual_wo')) {
            $conn->query("ALTER TABLE ev_charger_log_print ADD COLUMN manual_wo VARCHAR(100) DEFAULT NULL");
        }
        // Drop unique constraint on ev_charger_log_print.batch_id if present
        $uniqCheck = $conn->query(
            "SELECT constraint_name FROM information_schema.table_constraints "
            . "WHERE table_schema = 'public' AND table_name = 'ev_charger_log_print' "
            . "AND constraint_type = 'UNIQUE' AND constraint_name = 'uniq_batch_id'"
        );
        if ($uniqCheck && $uniqCheck->num_rows > 0) {
            $conn->query("ALTER TABLE ev_charger_log_print DROP CONSTRAINT IF EXISTS uniq_batch_id");
            $conn->query("CREATE INDEX IF NOT EXISTS idx_ev_log_batch_id ON ev_charger_log_print (batch_id)");
        }
        $conn->query("DROP INDEX IF EXISTS uniq_batch_id");

        // Widen log_print.nama_batch / batch.nama_batch if migrated with varchar(20)/varchar(50)
        $lenCheck = $conn->query(
            "SELECT character_maximum_length FROM information_schema.columns "
            . "WHERE table_schema = 'public' AND table_name = 'log_print' AND column_name = 'nama_batch' LIMIT 1"
        );
        if ($lenCheck && $lenRow = $lenCheck->fetch_assoc()) {
            $maxLen = (int) ($lenRow['character_maximum_length'] ?? 255);
            if ($maxLen > 0 && $maxLen < 255) {
                $conn->query("ALTER TABLE log_print ALTER COLUMN nama_batch TYPE VARCHAR(255)");
            }
        }
        $logStartCheck = $conn->query(
            "SELECT data_type FROM information_schema.columns "
            . "WHERE table_schema = 'public' AND table_name = 'log_print' AND column_name = 'start_number' LIMIT 1"
        );
        if ($logStartCheck && $lsRow = $logStartCheck->fetch_assoc()) {
            if (stripos((string)$lsRow['data_type'], 'int') !== false) {
                // Allow alphanumeric or long serials without bigint overflow if needed, keep compatible
                $conn->query("ALTER TABLE log_print ALTER COLUMN start_number TYPE VARCHAR(100) USING start_number::varchar");
                $conn->query("ALTER TABLE log_print ALTER COLUMN end_number TYPE VARCHAR(100) USING end_number::varchar");
            }
        }

        // Ensure all SERIAL sequences exist & are synced (important after Navicat/external migration)
        $tablesWithId = [
            'users', 'batch', 'nomor_barcode', 'log_print',
            'ev_charger_batch', 'ev_charger_nomor_barcode', 'ev_charger_log_print',
            'nameplate_batch', 'nameplate_nomor_barcode', 'nameplate_log_print',
            'ev_charger_sn_log_print', 'machine_id_log_print',
            'ev_charger_type_option', 'type_meter_option'
        ];
        foreach ($tablesWithId as $tId) {
            if (dbTableExists($conn, $tId)) {
                pgEnsureSerialIdColumn($conn, $tId);
            }
        }
    } else {
        // MySQL Schema & Upgrades
        $conn->query(
            "CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL,
                password VARCHAR(255) NOT NULL,
                role VARCHAR(50) DEFAULT NULL,
                plain_password VARCHAR(255) DEFAULT NULL,
                UNIQUE KEY username (username)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS batch (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nomor_barcode (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nomor VARCHAR(100) NOT NULL,
                batch_id INT DEFAULT NULL,
                wo VARCHAR(100) DEFAULT NULL,
                INDEX batch_id (batch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS log_print (
                id INT AUTO_INCREMENT PRIMARY KEY,
                batch_id INT DEFAULT NULL,
                nama_batch VARCHAR(255) DEFAULT NULL,
                start_number BIGINT DEFAULT NULL,
                end_number BIGINT DEFAULT NULL,
                printed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_batch (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_nomor_barcode (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nomor VARCHAR(100) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                batch_id INT DEFAULT NULL,
                is_printed TINYINT(1) NOT NULL DEFAULT 0,
                printed_at TIMESTAMP NULL DEFAULT NULL,
                printed_by VARCHAR(100) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_wo (wo),
                INDEX idx_batch_id (batch_id),
                INDEX idx_batch_printed (batch_id, is_printed),
                UNIQUE KEY uniq_batch_nomor (batch_id, nomor)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nameplate_batch (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nameplate_nomor_barcode (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nomor VARCHAR(100) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                batch_id INT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_wo (wo),
                INDEX idx_batch_id (batch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS nameplate_log_print (
                id INT AUTO_INCREMENT PRIMARY KEY,
                start_number VARCHAR(100) NOT NULL,
                end_number VARCHAR(100) NOT NULL,
                batch_id INT NOT NULL,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL,
                UNIQUE KEY uniq_batch_id (batch_id),
                INDEX idx_wo (wo)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_log_print (
                id INT AUTO_INCREMENT PRIMARY KEY,
                start_number VARCHAR(100) NOT NULL,
                end_number VARCHAR(100) NOT NULL,
                batch_id INT NOT NULL,
                nama_batch VARCHAR(255) NOT NULL,
                wo VARCHAR(100) NOT NULL,
                manual_wo VARCHAR(100) DEFAULT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL,
                INDEX idx_batch_id (batch_id),
                INDEX idx_wo (wo)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_sn_log_print (
                id INT AUTO_INCREMENT PRIMARY KEY,
                total_printed INT NOT NULL,
                start_sn VARCHAR(100) DEFAULT NULL,
                end_sn VARCHAR(100) DEFAULT NULL,
                prod_date VARCHAR(100) DEFAULT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL,
                INDEX idx_printed_at (printed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS machine_id_log_print (
                id INT AUTO_INCREMENT PRIMARY KEY,
                total_printed INT NOT NULL,
                start_id VARCHAR(100) DEFAULT NULL,
                end_id VARCHAR(100) DEFAULT NULL,
                machine_type VARCHAR(150) DEFAULT NULL,
                machine_brand VARCHAR(150) DEFAULT NULL,
                prod_date VARCHAR(100) DEFAULT NULL,
                printed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                username VARCHAR(100) DEFAULT NULL,
                INDEX idx_printed_at (printed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS ev_charger_type_option (
                id INT AUTO_INCREMENT PRIMARY KEY,
                option_name VARCHAR(190) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_option_name (option_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS type_meter_option (
                id INT AUTO_INCREMENT PRIMARY KEY,
                option_name VARCHAR(100) NOT NULL UNIQUE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        // Upgrades
        if (!dbColumnExists($conn, 'users', 'plain_password')) {
            $conn->query("ALTER TABLE users ADD COLUMN plain_password VARCHAR(255) DEFAULT NULL");
        }
        foreach (['log_print', 'nameplate_log_print', 'ev_charger_log_print'] as $tbl) {
            if (dbTableExists($conn, $tbl) && !dbColumnExists($conn, $tbl, 'username')) {
                $conn->query("ALTER TABLE {$tbl} ADD COLUMN username VARCHAR(100) DEFAULT NULL");
            }
        }
        if (!dbColumnExists($conn, 'ev_charger_nomor_barcode', 'is_printed')) {
            $conn->query("ALTER TABLE ev_charger_nomor_barcode ADD COLUMN is_printed TINYINT(1) NOT NULL DEFAULT 0");
            $conn->query("ALTER TABLE ev_charger_nomor_barcode ADD COLUMN printed_at TIMESTAMP NULL DEFAULT NULL");
            $conn->query("ALTER TABLE ev_charger_nomor_barcode ADD COLUMN printed_by VARCHAR(100) DEFAULT NULL");
            $conn->query("ALTER TABLE ev_charger_nomor_barcode ADD INDEX idx_batch_printed (batch_id, is_printed)");
        }
        $evUniqIdxRes = $conn->query("SHOW INDEX FROM ev_charger_log_print WHERE Key_name = 'uniq_batch_id' AND Non_unique = 0");
        if ($evUniqIdxRes && $evUniqIdxRes->num_rows > 0) {
            $conn->query("ALTER TABLE ev_charger_log_print DROP INDEX uniq_batch_id");
            $conn->query("ALTER TABLE ev_charger_log_print ADD INDEX idx_batch_id (batch_id)");
        }
        if (!dbColumnExists($conn, 'ev_charger_log_print', 'manual_wo')) {
            $conn->query("ALTER TABLE ev_charger_log_print ADD COLUMN manual_wo VARCHAR(100) DEFAULT NULL AFTER wo");
        }
    }

    if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['app_schema_verified_key'] = $sig;
    }
}

function parseSqlTuplesForPg($valuesStr) {
    $rows = [];
    $len = strlen($valuesStr);
    $i = 0;

    while ($i < $len) {
        while ($i < $len && ($valuesStr[$i] !== '(')) {
            $i++;
        }
        if ($i >= $len) {
            break;
        }
        $i++; // skip '('
        $tuple = [];
        while ($i < $len) {
            while ($i < $len && ctype_space($valuesStr[$i])) {
                $i++;
            }
            if ($i >= $len) {
                break;
            }
            if ($valuesStr[$i] === ')') {
                $i++;
                break;
            }
            if ($valuesStr[$i] === "'") {
                $i++;
                $val = '';
                while ($i < $len) {
                    $c = $valuesStr[$i];
                    if ($c === '\\' && $i + 1 < $len) {
                        $next = $valuesStr[$i + 1];
                        if ($next === 'n') $val .= "\n";
                        elseif ($next === 'r') $val .= "\r";
                        elseif ($next === 't') $val .= "\t";
                        elseif ($next === '0') $val .= "\0";
                        else $val .= $next;
                        $i += 2;
                        continue;
                    }
                    if ($c === "'") {
                        if ($i + 1 < $len && $valuesStr[$i + 1] === "'") {
                            $val .= "'";
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $val .= $c;
                    $i++;
                }
                $tuple[] = ['type' => 'str', 'val' => $val];
            } else {
                $start = $i;
                while ($i < $len && $valuesStr[$i] !== ',' && $valuesStr[$i] !== ')') {
                    $i++;
                }
                $raw = trim(substr($valuesStr, $start, $i - $start));
                $tuple[] = ['type' => 'raw', 'val' => $raw];
            }
            while ($i < $len && ctype_space($valuesStr[$i])) {
                $i++;
            }
            if ($i < $len && $valuesStr[$i] === ',') {
                $i++;
            } elseif ($i < $len && $valuesStr[$i] === ')') {
                $i++;
                break;
            }
        }
        if (!empty($tuple)) {
            $rows[] = $tuple;
        }
    }
    return $rows;
}

function importTestSqlToDatabase($conn, $sqlFilePath, &$errorMsg = '') {
    if (!file_exists($sqlFilePath)) {
        $errorMsg = 'File test.sql tidak ditemukan.';
        return false;
    }

    if (!$conn->isPostgres()) {
        $sqlContent = file_get_contents($sqlFilePath);
        $importOk = $conn->multi_query($sqlContent);
        $importErr = $importOk ? '' : $conn->error;
        if ($importOk) {
            do {
                if ($res = $conn->store_result()) {
                    $res->free();
                }
                if ($conn->errno) {
                    $importOk = false;
                    $importErr = $conn->error;
                    break;
                }
            } while ($conn->more_results() && $conn->next_result());
        }
        if (!$importOk) {
            $errorMsg = $importErr;
            return false;
        }
        ensureAppDbSchema($conn, true);
        return true;
    }

    // PostgreSQL import: create schema cleanly first, then convert INSERT statements from test.sql
    ensureAppDbSchema($conn, true);

    $handle = @fopen($sqlFilePath, 'r');
    if (!$handle) {
        $errorMsg = 'Gagal membaca file test.sql.';
        return false;
    }

    $conn->query('BEGIN');
    $statement = '';
    $inInsert = false;
    $ok = true;

    while (($line = fgets($handle)) !== false) {
        $trimLine = trim($line);
        if (!$inInsert) {
            if ($trimLine === '' || strpos($trimLine, '--') === 0 || strpos($trimLine, '/*') === 0) {
                continue;
            }
            if (preg_match('/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)\s*VALUES/i', $trimLine)) {
                $inInsert = true;
                $statement = $line;
            } else {
                continue;
            }
        } else {
            $statement .= $line;
        }

        if ($inInsert && substr(rtrim($trimLine), -1) === ';') {
            $inInsert = false;
            if (preg_match('/^\s*INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)\s*VALUES\s*(.+);\s*$/is', $statement, $m)) {
                $table = strtolower($m[1]);
                $colsRaw = str_replace('`', '', $m[2]);
                $tuples = parseSqlTuplesForPg($m[3]);

                $chunkSize = 500;
                for ($offset = 0; $offset < count($tuples); $offset += $chunkSize) {
                    $slice = array_slice($tuples, $offset, $chunkSize);
                    $valueGroups = [];
                    foreach ($slice as $tuple) {
                        $vals = [];
                        foreach ($tuple as $item) {
                            if ($item['type'] === 'str') {
                                $vals[] = "'" . $conn->real_escape_string($item['val']) . "'";
                            } else {
                                $vals[] = $item['val'];
                            }
                        }
                        $valueGroups[] = '(' . implode(',', $vals) . ')';
                    }
                    $pgInsert = "INSERT INTO {$table} ({$colsRaw}) VALUES " . implode(',', $valueGroups) . " ON CONFLICT DO NOTHING";
                    if ($conn->query($pgInsert) === false) {
                        $errorMsg = "Error import ke {$table}: " . $conn->error;
                        $ok = false;
                        break 2;
                    }
                }
            }
            $statement = '';
        }
    }
    fclose($handle);

    if (!$ok) {
        $conn->query('ROLLBACK');
        return false;
    }

    if ($conn->query('COMMIT') === false) {
        $errorMsg = $conn->error;
        $conn->query('ROLLBACK');
        return false;
    }

    ensureAppDbSchema($conn, true);
    return true;
}

// =========================================================================
// Auth & Remember Cookie Helpers
// =========================================================================

function getAuthSecretKey() {
    $dataDir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
    $keyFile = $dataDir . DIRECTORY_SEPARATOR . 'auth_secret.key';
    if (file_exists($keyFile)) {
        $existing = trim((string) @file_get_contents($keyFile));
        if (strlen($existing) >= 32) {
            return $existing;
        }
    }
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0775, true);
    }
    $secret = bin2hex(random_bytes(32));
    @file_put_contents($keyFile, $secret);
    return $secret;
}

function getDashboardRedirectUrl() {
    if (isset($_SESSION['app_mode']) && $_SESSION['app_mode'] === 'offline') {
        return 'userview.php?menu=custom';
    }
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        return 'view.php';
    }
    return 'userview.php';
}

function clearRememberAuthCookies() {
    $past = time() - 3600;
    @setcookie('pcb_remember', '', $past, '/');
    @setcookie('app_mode', '', $past, '/');
    unset($_COOKIE['pcb_remember'], $_COOKIE['app_mode']);
}

function setRememberAuthCookie($username, $mode, $passwordHash = '') {
    $exp = time() + (86400 * 30);
    $payload = base64_encode(json_encode([
        'u' => (string) $username,
        'm' => (string) $mode,
        'e' => $exp
    ]));
    $sig = hash_hmac('sha256', $payload . '|' . (string) $passwordHash, getAuthSecretKey());
    $token = $payload . '.' . $sig;
    @setcookie('pcb_remember', $token, $exp, '/', '', false, true);
    $_COOKIE['pcb_remember'] = $token;
}

function tryAutoLoginFromRememberCookie() {
    $raw = (string) ($_COOKIE['pcb_remember'] ?? '');
    if ($raw === '' || strpos($raw, '.') === false) {
        return false;
    }

    list($payload, $sig) = explode('.', $raw, 2);
    $decoded = json_decode((string) base64_decode($payload, true), true);
    if (!is_array($decoded) || empty($decoded['m']) || empty($decoded['e']) || (int) $decoded['e'] < time()) {
        clearRememberAuthCookies();
        return false;
    }

    $mode = (string) $decoded['m'];
    $username = (string) ($decoded['u'] ?? '');

    if ($mode === 'offline') {
        $expectedSig = hash_hmac('sha256', $payload . '|', getAuthSecretKey());
        if (!hash_equals($expectedSig, $sig)) {
            clearRememberAuthCookies();
            return false;
        }
        $_SESSION['app_mode'] = 'offline';
        $_SESSION['username'] = 'Operator (Offline)';
        $_SESSION['role'] = 'user';
        return true;
    }

    if ($mode === 'database' && $username !== '') {
        $activeHost = null;
        $errMsg = '';
        $usedFallback = false;
        $conn = connectDbWithConfig(getDbConfig(), true, 2, $activeHost, $errMsg, $usedFallback);
        if ($conn === false) {
            return false;
        }

        $userRow = null;
        $stmt = $conn->prepare("SELECT username, password, role FROM users WHERE username = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('s', $username);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                $userRow = $res ? $res->fetch_assoc() : null;
            }
            $stmt->close();
        }
        $conn->close();

        if (!$userRow) {
            clearRememberAuthCookies();
            return false;
        }

        $expectedSig = hash_hmac('sha256', $payload . '|' . (string) $userRow['password'], getAuthSecretKey());
        if (!hash_equals($expectedSig, $sig)) {
            clearRememberAuthCookies();
            return false;
        }

        $_SESSION['app_mode'] = 'database';
        $_SESSION['username'] = $userRow['username'];
        $_SESSION['role'] = $userRow['role'];
        return true;
    }

    clearRememberAuthCookies();
    return false;
}

// Global variable for backward compatibility with existing code
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
if (!defined('SKIP_AUTO_DB_CONNECT') && $currentScript !== 'db_setup.php') {
    $koneksi = getDbConnection(true);
} else {
    $koneksi = null;
}
