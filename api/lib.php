<?php
// LastDance API · funções comuns (ligação à base de dados, login, conversão de dados).
declare(strict_types=1);
date_default_timezone_set('Europe/Lisbon');

/** Tipos de cada coluna: s texto, n número, b sim/não, j lista/objeto (JSON), pw palavra-passe (nunca sai do servidor). */
const SPEC = [
  'users' => ['id' => 's', 'name' => 's', 'email' => 's', 'password' => 'pw', 'role' => 's', 'isPartner' => 'b', 'eventId' => 's', 'staffEventIds' => 'j', 'phone' => 's', 'birth' => 's', 'studentId' => 's'],
  'events' => [
    'id' => 's', 'name' => 's', 'code' => 's', 'venueId' => 's', 'location' => 's', 'category' => 's', 'date' => 's', 'start' => 's', 'end' => 's',
    'hasClasses' => 'b', 'classes' => 'j', 'installments' => 'j', 'commission' => 'n', 'capacity' => 'n', 'partners' => 'j',
    'comercial1' => 's', 'comercial2' => 's', 'share1' => 'n', 'archived' => 'b', 'votingMode' => 's', 'awards' => 'j', 'announced' => 'b', 'tables' => 'j',
    'modalities' => 'j', 'extras' => 'j', 'signupTypes' => 'j',
  ],
  'participants' => [
    'id' => 's', 'eventId' => 's', 'name' => 's', 'birth' => 's', 'phone' => 's', 'email' => 's', 'password' => 'pw', 'type' => 's', 'turma' => 's',
    'diet' => 's', 'health' => 's', 'consent' => 'b', 'createdAt' => 's', 'offer' => 'b', 'tableId' => 's', 'enteredAt' => 's', 'enteredBy' => 's', 'qr' => 's',
    'guardianName' => 's', 'guardianPhone' => 's', 'modalityId' => 's', 'extras' => 'j', 'customAmounts' => 'j', 'cancelledAt' => 's', 'cancelReason' => 's',
    'refundDue' => 'n', 'addedBy' => 's', 'hostId' => 's', 'payFull' => 'b',
  ],
  'payments' => ['id' => 's', 'participantId' => 's', 'installment' => 'n', 'amount' => 'n', 'receivedBy' => 's', 'at' => 's', 'kind' => 's'],
  'votes' => ['id' => 's', 'eventId' => 's', 'awardId' => 's', 'voterId' => 's', 'candidateId' => 's'],
  'venues' => ['id' => 's', 'name' => 's', 'costPerPerson' => 'n', 'costDinner' => 'n', 'costCocktail' => 'n', 'costParty' => 'n', 'minimum' => 'n', 'capacity' => 'n', 'payments' => 'j'],
  'partners' => ['id' => 's', 'type' => 's', 'name' => 's', 'baseCost' => 'n'],
  'expenses' => ['id' => 's', 'description' => 's', 'category' => 's', 'amount' => 'n', 'date' => 's', 'paidBy' => 's', 'reimbursed' => 'b'],
  'photos' => ['id' => 's', 'eventId' => 's', 'authorId' => 's', 'authorName' => 's', 'src' => 's', 'caption' => 's', 'emoji' => 's', 'createdAt' => 's', 'reported' => 'b'],
];

function cfg(): array
{
  static $c = null;
  if ($c === null) {
    // Preferimos o ficheiro FORA do public_html (não fica acessível pela internet nem é apagado ao publicar).
    foreach ([dirname(__DIR__, 2) . '/lastdance-config.php', dirname(__DIR__) . '/lastdance-config.php', __DIR__ . '/config.php'] as $p) {
      if (is_file($p)) {
        $c = require $p;
        break;
      }
    }
    if (!is_array($c)) fail(500, 'Falta o ficheiro de configuração lastdance-config.php (vê o GUIA-HOSTINGER.md).');
  }
  return $c;
}

function db(): PDO
{
  static $pdo = null;
  if ($pdo === null) {
    $c = cfg();
    if (($c['driver'] ?? 'mysql') === 'sqlite') {
      $pdo = new PDO('sqlite:' . $c['sqlite_path']);
    } else {
      $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'] ?? 'localhost', (int)($c['db_port'] ?? 3306), $c['db_name']);
      $pdo = new PDO($dsn, $c['db_user'], $c['db_pass']);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
  }
  return $pdo;
}

function q(string $sql, array $args = []): PDOStatement
{
  $st = db()->prepare($sql);
  $st->execute(array_values($args));
  return $st;
}
function one(string $sql, array $args = []): ?array
{
  $r = q($sql, $args)->fetch();
  return $r === false ? null : $r;
}
function all(string $sql, array $args = []): array
{
  return q($sql, $args)->fetchAll();
}
function in_list(array $ids): string
{
  return $ids ? implode(',', array_fill(0, count($ids), '?')) : "''";
}

// ---------- Respostas ----------

function out($data, int $code = 200): void
{
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  echo json_encode($data, JSON_UNESCAPED_UNICODE);
  exit;
}
function fail(int $code, string $msg): void
{
  out(['error' => $msg], $code);
}
function body(): array
{
  $b = json_decode(file_get_contents('php://input') ?: '[]', true);
  return is_array($b) ? $b : [];
}
function now_iso(): string
{
  return (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
}
function new_id(string $prefix): string
{
  return $prefix . bin2hex(random_bytes(6));
}

// ---------- Conversão entre a base de dados e o site ----------

/** Linha da base de dados → objeto do site (sem palavra-passe). */
function decode_row(string $t, array $r): array
{
  $o = [];
  foreach (SPEC[$t] as $k => $type) {
    if ($type === 'pw' || !array_key_exists($k, $r) || $r[$k] === null) continue;
    $v = $r[$k];
    if ($type === 'b') $o[$k] = (bool)(int)$v;
    elseif ($type === 'n') $o[$k] = $v + 0;
    elseif ($type === 'j') $o[$k] = json_decode((string)$v, true);
    else $o[$k] = (string)$v;
  }
  return $o;
}

/** Objeto do site → valores para a base de dados (todas as colunas, sem palavra-passe). */
function encode_row(string $t, array $o): array
{
  $r = [];
  foreach (SPEC[$t] as $k => $type) {
    if ($type === 'pw') continue;
    $v = $o[$k] ?? null;
    if ($v === null) $r[$k] = null;
    elseif ($type === 'b') $r[$k] = $v ? 1 : 0;
    elseif ($type === 'n') $r[$k] = is_numeric($v) ? $v + 0 : null;
    elseif ($type === 'j') $r[$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
    else $r[$k] = mb_substr((string)$v, 0, 2000);
  }
  return $r;
}

/** Colunas que mudaram entre a linha guardada e a nova. */
function changed_fields(string $t, ?array $old, array $new): array
{
  if (!$old) return array_keys(array_filter($new, fn($v) => $v !== null));
  $ch = [];
  foreach ($new as $k => $v) {
    if ($k === 'id') continue;
    $a = $old[$k] ?? null;
    $type = SPEC[$t][$k];
    if ($a === null && $v === null) continue;
    if ($a === null || $v === null) {
      $ch[] = $k;
      continue;
    }
    if ($type === 'n' || $type === 'b') {
      if (abs((float)$a - (float)$v) > 0.0001) $ch[] = $k;
    } elseif ($type === 'j') {
      if (json_decode((string)$a, true) != json_decode((string)$v, true)) $ch[] = $k;
    } elseif ((string)$a !== (string)$v) $ch[] = $k;
  }
  return $ch;
}

function fetch_row(string $t, string $id): ?array
{
  return one("SELECT * FROM `$t` WHERE `id` = ?", [$id]);
}

const SCHEMA_VERSION = 9;

/** Acrescenta colunas que faltem (instalações feitas com uma versão anterior). Corre uma vez por versão. */
function migrate(): void
{
  try {
    $v = one("SELECT `v` FROM `meta` WHERE `k` = 'schema'");
  } catch (PDOException $e) {
    return; // ainda não instalado
  }
  if ($v && (int)$v['v'] >= SCHEMA_VERSION) return;
  $sqlite = (cfg()['driver'] ?? 'mysql') === 'sqlite';
  // Tabelas novas (versão 3: fotos da app)
  db()->exec('CREATE TABLE IF NOT EXISTS `photos` (`id` VARCHAR(40) NOT NULL PRIMARY KEY, `eventId` VARCHAR(40) NOT NULL, `authorId` VARCHAR(40) NULL)' . ($sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));
  $types = ['s' => 'TEXT NULL', 'n' => 'DECIMAL(10,2) NULL', 'b' => 'TINYINT(1) NULL', 'j' => 'MEDIUMTEXT NULL', 'pw' => 'VARCHAR(255) NULL'];
  foreach (SPEC as $t => $cols) {
    $have = $sqlite ? array_column(all("PRAGMA table_info(`$t`)"), 'name') : array_column(all("SHOW COLUMNS FROM `$t`"), 'Field');
    foreach ($cols as $c => $type) {
      if (!in_array($c, $have, true)) db()->exec("ALTER TABLE `$t` ADD COLUMN `$c` " . ($sqlite && $type === 'j' ? 'TEXT NULL' : $types[$type]));
    }
  }
  if ($v) q("UPDATE `meta` SET `v` = ? WHERE `k` = 'schema'", [(string)SCHEMA_VERSION]);
  else q("INSERT INTO `meta` (`k`, `v`) VALUES ('schema', ?)", [(string)SCHEMA_VERSION]);
}

function bump_version(): void
{
  q("UPDATE `meta` SET `v` = CAST(`v` AS UNSIGNED) + 1 WHERE `k` = 'version'");
}
function version(): string
{
  return one("SELECT `v` FROM `meta` WHERE `k` = 'version'")['v'] ?? '1';
}

// ---------- Sessões ----------

function issue_token(string $kind, string $id): string
{
  $raw = bin2hex(random_bytes(32));
  q('DELETE FROM `tokens` WHERE `expiresAt` < ?', [time()]);
  q('INSERT INTO `tokens` (`token`, `kind`, `subjectId`, `expiresAt`) VALUES (?, ?, ?, ?)', [hash('sha256', $raw), $kind, $id, time() + 60 * 60 * 24 * 30]);
  return $raw;
}

function raw_token(): string
{
  $h = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
  if (!$h && isset($_SERVER['HTTP_AUTHORIZATION']) && str_starts_with($_SERVER['HTTP_AUTHORIZATION'], 'Bearer ')) $h = substr($_SERVER['HTTP_AUTHORIZATION'], 7);
  return preg_match('/^[a-f0-9]{64}$/', $h) ? $h : '';
}

/** Quem está a fazer o pedido: ['kind','id','role','eventId', ...] ou null. */
function me(): ?array
{
  static $me = false;
  if ($me !== false) return $me;
  $me = null;
  $raw = raw_token();
  if (!$raw) return null;
  $t = one('SELECT * FROM `tokens` WHERE `token` = ? AND `expiresAt` > ?', [hash('sha256', $raw), time()]);
  if (!$t) return null;
  if ($t['kind'] === 'user') {
    $u = fetch_row('users', $t['subjectId']);
    if ($u) $me = ['kind' => 'user', 'id' => $u['id'], 'role' => $u['role'], 'eventId' => $u['eventId'], 'staffEventIds' => json_decode((string)($u['staffEventIds'] ?? '[]'), true) ?: []];
  } else {
    $p = fetch_row('participants', $t['subjectId']);
    if ($p) $me = ['kind' => 'participant', 'id' => $p['id'], 'role' => 'participante', 'eventId' => $p['eventId']];
  }
  return $me;
}

function require_me(): array
{
  $m = me();
  if (!$m) fail(401, 'Sessão terminada. Faz log-in outra vez.');
  return $m;
}

/**
 * Palavra-passe mestra (opcional): definida só no lastdance-config.php, fora do site público.
 * Entra em contas de ADMINISTRADOR (nunca de alunos, promotores ou staff) e cada uso fica registado
 * no ficheiro lastdance-master-login.log, ao lado da configuração. Fica desligada se não existir
 * ou tiver menos de 12 caracteres.
 */
function master_password_ok(array $u, string $pass): bool
{
  if (($u['role'] ?? '') !== 'admin') return false;
  $c = cfg();
  $plain = (string)($c['master_password'] ?? '');
  $hash = (string)($c['master_password_hash'] ?? '');
  $ok = false;
  if ($hash !== '') $ok = password_verify($pass, $hash);
  elseif (strlen($plain) >= 12) $ok = hash_equals($plain, $pass);
  if ($ok) {
    $line = date('c') . ' · entrada com palavra-passe mestra na conta ' . $u['email'] . ' · IP ' . ($_SERVER['REMOTE_ADDR'] ?? '?') . PHP_EOL;
    @file_put_contents(dirname(__DIR__, 2) . '/lastdance-master-login.log', $line, FILE_APPEND | LOCK_EX);
  }
  return $ok;
}

function too_many_attempts(): bool
{
  $ip = $_SERVER['REMOTE_ADDR'] ?? '?';
  q('DELETE FROM `login_attempts` WHERE `at` < ?', [time() - 900]);
  return (int)one('SELECT COUNT(*) AS n FROM `login_attempts` WHERE `ip` = ?', [$ip])['n'] >= 10;
}
function record_attempt(): void
{
  q('INSERT INTO `login_attempts` (`ip`, `at`) VALUES (?, ?)', [$_SERVER['REMOTE_ADDR'] ?? '?', time()]);
}

// ---------- Regras do negócio (iguais às de src/data/logic.ts) ----------

function event_obj(string $id): ?array
{
  $r = fetch_row('events', $id);
  return $r ? decode_row('events', $r) : null;
}

function payments_of(array $participantIds): array
{
  $by = [];
  if (!$participantIds) return $by;
  foreach (array_chunk($participantIds, 800) as $chunk) {
    foreach (all('SELECT * FROM `payments` WHERE `participantId` IN (' . in_list($chunk) . ')', $chunk) as $r) {
      $by[$r['participantId']][] = decode_row('payments', $r);
    }
  }
  return $by;
}

/** Valor da prestação i para esta pessoa (modalidade/extras podem mudar o plano do evento). */
function inst_amount(array $p, array $ev, int $i): float
{
  $c = $p['customAmounts'] ?? null;
  return (float)(is_array($c) && isset($c[$i]) ? $c[$i] : ($ev['installments'][$i]['amount'] ?? 0));
}

function paid_for(array $payments, int $i): float
{
  $s = 0.0;
  foreach ($payments as $x) if ((int)$x['installment'] === $i && ($x['kind'] ?? 'payment') !== 'refund') $s += (float)$x['amount'];
  return $s;
}

/**
 * Tem tudo pago: o total pago cobre o preço da pessoa. As prestações reajustam-se sozinhas
 * (quem paga menos numa prestação paga o resto nas seguintes), por isso conta o total e não cada prestação.
 */
function fully_paid(array $p, array $ev, array $payments): bool
{
  if (!empty($p['cancelledAt'])) return false;
  if (!empty($p['offer'])) return true;
  $due = 0.0; $paid = 0.0;
  foreach ($ev['installments'] ?? [] as $i => $inst) $due += inst_amount($p, $ev, $i);
  foreach ($payments as $x) if (($x['kind'] ?? 'payment') !== 'refund') $paid += (float)$x['amount'];
  return $paid >= $due - 0.001;
}

function person_price(array $ev, ?string $modalityId, array $extras): float
{
  $base = 0.0;
  foreach ($ev['installments'] ?? [] as $inst) $base += (float)$inst['amount'];
  foreach ($ev['modalities'] ?? [] as $m) if ($m['id'] === $modalityId) $base = (float)$m['price'];
  foreach ($ev['extras'] ?? [] as $x) if (in_array($x['id'], $extras, true)) $base += (float)$x['price'];
  return $base;
}

/**
 * Fração do preço de um acompanhante pela idade no dia do evento (igual a guestFactor em src/data/logic.ts):
 * até aos 5 anos (inclusive) não paga, dos 6 aos 8 paga metade, a partir dos 9 paga tudo.
 */
/** Idade no dia do evento (null se faltar a data). */
function guest_age(array $ev, ?string $birth): ?int
{
  if (!$birth || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birth, $b) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)($ev['date'] ?? ''), $d)) return null;
  return (int)$d[1] - (int)$b[1] - (((int)$d[2] < (int)$b[2] || ((int)$d[2] === (int)$b[2] && (int)$d[3] < (int)$b[3])) ? 1 : 0);
}

/** Acompanhante com menos de 16 anos no dia do baile: só pode ir ao cocktail (igual a src/data/logic.ts → guestModOk). */
function cocktail_only_error(array $ev, ?string $birth, $modalityId): ?string
{
  // «Só jantar» não está disponível para acompanhantes
  foreach ($ev['modalities'] ?? [] as $m) if ($m['id'] === $modalityId && preg_match('/s[óo]\s+jantar/iu', (string)$m['name'])) return 'O «Só jantar» não está disponível para acompanhantes.';
  $age = guest_age($ev, $birth);
  if ($age === null || $age >= 16) return null;
  foreach ($ev['modalities'] ?? [] as $m) if ($m['id'] === $modalityId && stripos((string)$m['name'], 'cocktail') !== false) return null;
  return 'Menores de 16 anos (no dia do baile) só podem ir ao cocktail.';
}

function guest_factor(array $ev, ?string $birth): float
{
  if (!$birth || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birth, $b) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)($ev['date'] ?? ''), $d)) return 1.0;
  $age = (int)$d[1] - (int)$b[1] - (((int)$d[2] < (int)$b[2] || ((int)$d[2] === (int)$b[2] && (int)$d[3] < (int)$b[3])) ? 1 : 0);
  return $age <= 5 ? 0.0 : ($age <= 8 ? 0.5 : 1.0);
}

/** Igual a recalcAmounts em src/data/logic.ts: as prestações com pagamentos ficam; a diferença reparte-se pelas outras. */
function recalc_amounts(array $p, array $ev, array $payments, ?string $modalityId, array $extras): ?array
{
  $inst = $ev['installments'] ?? [];
  $n = count($inst);
  if (!$n) return null;
  $target = round(person_price($ev, $modalityId, $extras) * (!empty($p['hostId']) ? guest_factor($ev, $p['birth'] ?? null) : 1.0), 2);
  $cur = [];
  $open = [];
  for ($i = 0; $i < $n; $i++) {
    $cur[$i] = inst_amount($p, $ev, $i);
    if (paid_for($payments, $i) <= 0.001) $open[] = $i;
  }
  $locked = 0.0;
  for ($i = 0; $i < $n; $i++) if (!in_array($i, $open, true)) $locked += $cur[$i];
  $out = $cur;
  if (!$open) {
    $out[$n - 1] = round($out[$n - 1] + $target - $locked, 2);
  } elseif (!empty($p['payFull'])) {
    // Paga tudo de uma vez: o que falta fica numa só prestação (a primeira ainda dentro do prazo)
    $one = end($open);
    foreach ($open as $i) if (empty($inst[$i]['due']) || $inst[$i]['due'] >= date('Y-m-d')) { $one = $i; break; }
    foreach ($open as $i) $out[$i] = $i === $one ? round(max(0, $target - $locked), 2) : 0.0;
  } else {
    $rest = max(0, $target - $locked);
    $w = array_map(fn($i) => (float)$inst[$i]['amount'] ?: 1.0, $open);
    $wsum = array_sum($w);
    $acc = 0.0;
    foreach ($open as $k => $i) {
      $v = $k === count($open) - 1 ? round($rest - $acc, 2) : floor(($rest * $w[$k] / $wsum) * 100) / 100;
      $out[$i] = $v;
      $acc += $v;
    }
  }
  $same = true;
  for ($i = 0; $i < $n; $i++) if (abs($out[$i] - (float)$inst[$i]['amount']) >= 0.001) $same = false;
  return $same ? null : array_values($out);
}

/** Valida modalidade/extras contra o evento (ignora o que não existe). */
function clean_choices(array $ev, $modalityId, $extras): array
{
  $mod = null;
  foreach ($ev['modalities'] ?? [] as $m) if ($m['id'] === $modalityId) $mod = $m['id'];
  $valid = array_column($ev['extras'] ?? [], 'id');
  $ext = array_values(array_unique(array_filter(is_array($extras) ? $extras : [], fn($x) => in_array($x, $valid, true))));
  return [$mod, $ext];
}

function voting_open(array $ev): bool
{
  if (!empty($ev['announced'])) return false;
  $mode = $ev['votingMode'] ?? 'auto';
  if ($mode === 'open') return true;
  if ($mode !== 'auto') return false;
  $start = strtotime($ev['date'] . ' ' . ($ev['start'] ?? '20:00'));
  $end = strtotime($ev['date'] . ' ' . ($ev['end'] ?? '04:00'));
  if ($end <= $start) $end += 86400;
  return time() >= $start && time() <= $end;
}

/** Pasta das fotos: FORA do public_html, para não ser apagada quando o site é publicado outra vez. */
function uploads_dir(): string
{
  $dir = cfg()['uploads_dir'] ?? dirname(__DIR__, 2) . '/lastdance-uploads';
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) fail(500, 'Não foi possível criar a pasta das fotos no servidor.');
  return $dir;
}

/** Nome do ficheiro guardado no endereço da foto (…?r=photo&f=NOME). */
function photo_file(?string $src): ?string
{
  return $src && preg_match('/[?&]f=([a-f0-9]{32}\.(?:jpg|png|webp))$/', $src, $m) ? $m[1] : null;
}

/** Mantém os vencedores guardados (quem não é staff/administração não os vê nem os escolhe). */
function keep_winners(?string $oldJson, ?string $newJson): ?string
{
  $new = json_decode((string)$newJson, true);
  if (!is_array($new)) return $newJson;
  $won = [];
  foreach (json_decode((string)$oldJson, true) ?: [] as $a) if (!empty($a['winnerId'])) $won[$a['id']] = $a['winnerId'];
  foreach ($new as &$a) {
    if (!is_array($a)) continue;
    unset($a['winnerId']);
    if (isset($a['id'], $won[$a['id']])) $a['winnerId'] = $won[$a['id']];
  }
  return json_encode($new, JSON_UNESCAPED_UNICODE);
}

/** Máximo de acompanhantes por aluno (igual a MAX_GUESTS no site). */
const MAX_GUESTS = 10;

/**
 * Um aluno quer adicionar um acompanhante na sua área. Devolve o erro, ou null se pode.
 * Só quem se inscreveu sozinho com o código do evento, ou quem recebeu a inscrição como oferta (não acompanhante, não cancelado).
 */
function guest_create_error(array $me, array $new, array $changed): ?string
{
  $host = fetch_row('participants', $me['id']);
  // Exceção: quem recebeu a inscrição como oferta (adicionado pelo promotor-chefe) também pode
  if (!$host || !empty($host['hostId']) || (!empty($host['addedBy']) && empty($host['offer'])) || !empty($host['cancelledAt']))
    return 'Só quem se inscreveu com o código do evento pode adicionar acompanhantes.';
  $ev = event_obj((string)$host['eventId']);
  if (!$ev || !empty($ev['archived'])) return 'Este evento já não aceita inscrições.';
  $n = (int)one("SELECT COUNT(*) AS n FROM `participants` WHERE `hostId` = ? AND (`cancelledAt` IS NULL OR `cancelledAt` = '')", [$host['id']])['n'];
  if ($n >= MAX_GUESTS) return 'Já tens ' . MAX_GUESTS . ' acompanhantes, que é o máximo.';
  if (!empty($ev['capacity'])) {
    $count = (int)one("SELECT COUNT(*) AS n FROM `participants` WHERE `eventId` = ? AND (`cancelledAt` IS NULL OR `cancelledAt` = '')", [$ev['id']])['n'];
    if ($count >= (int)$ev['capacity']) return 'O evento está lotado: já não é possível adicionar acompanhantes.';
  }
  if (mb_strlen(trim((string)$new['name'])) < 3) return 'Indica o nome completo do acompanhante.';
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$new['birth'])) return 'Indica a data de nascimento do acompanhante.';
  return only($changed, ['id', 'eventId', 'name', 'birth', 'phone', 'type', 'diet', 'health', 'consent', 'createdAt', 'offer', 'tableId', 'qr', 'modalityId', 'extras', 'customAmounts', 'hostId', 'payFull']);
}

function staff_can(array $me, string $eventId): bool
{
  return empty($me['staffEventIds']) || in_array($eventId, $me['staffEventIds'], true);
}
