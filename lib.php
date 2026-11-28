<?php
declare(strict_types=1);

final class AppError extends RuntimeException
{
    public int $status;

    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function load_environment(): void
{
    $file = __DIR__ . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($file)) {
        return;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && $value[-1] === '"') || ($value[0] === "'" && $value[-1] === "'"))) {
            $value = substr($value, 1, -1);
        }
        if ($name !== '' && getenv($name) === false) {
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
        }
    }
}

function config_value(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

function database(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = config_value('LOYALTY_DB_PATH', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'boxloyalty-' . substr(hash('sha256', __DIR__), 0, 12) . '.sqlite');
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the database directory.');
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS customers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL COLLATE NOCASE UNIQUE,
            password_hash TEXT NOT NULL,
            points INTEGER NOT NULL DEFAULT 0 CHECK (points >= 0),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS box_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code_hash TEXT NOT NULL UNIQUE,
            product_name TEXT NOT NULL,
            points INTEGER NOT NULL CHECK (points > 0),
            used_by INTEGER REFERENCES customers(id),
            used_at TEXT,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS rewards (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NOT NULL,
            cost_points INTEGER NOT NULL CHECK (cost_points > 0),
            active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS point_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL REFERENCES customers(id),
            kind TEXT NOT NULL CHECK (kind IN (\'earn\', \'redeem\')),
            points INTEGER NOT NULL CHECK (points <> 0),
            description TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS redemptions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL REFERENCES customers(id),
            reward_id INTEGER NOT NULL REFERENCES rewards(id),
            points_spent INTEGER NOT NULL CHECK (points_spent > 0),
            voucher_code TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS rate_limits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            bucket TEXT NOT NULL,
            ip_hash TEXT NOT NULL,
            happened_at INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_ledger_customer ON point_ledger(customer_id, id DESC);
        CREATE INDEX IF NOT EXISTS idx_codes_unused ON box_codes(used_at);
        CREATE INDEX IF NOT EXISTS idx_rate_limits_lookup ON rate_limits(bucket, ip_hash, happened_at)'
    );

    $count = (int) $pdo->query('SELECT COUNT(*) FROM rewards')->fetchColumn();
    if ($count === 0) {
        $insert = $pdo->prepare('INSERT INTO rewards (name, description, cost_points) VALUES (?, ?, ?)');
        foreach ([
            ['Free sample pack', 'A little something from our latest collection.', 500],
            ['10% off your next order', 'A single-use discount voucher for your next purchase.', 1000],
            ['Factory favourites bundle', 'A curated bundle of customer-loved products.', 2000],
        ] as [$name, $description, $cost]) {
            $insert->execute([$name, $description, $cost]);
        }
    }

    return $pdo;
}

function transaction(callable $work): mixed
{
    $pdo = database();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $work($pdo);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $error) {
        $pdo->exec('ROLLBACK');
        throw $error;
    }
}

function normalize_box_code(string $code): string
{
    return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($code)));
}

function code_hash(string $code): string
{
    return hash('sha256', normalize_box_code($code));
}

function generated_code(): string
{
    $hex = strtoupper(bin2hex(random_bytes(16)));
    return 'BOX-' . implode('-', str_split($hex, 4));
}

function create_customer(string $name, string $email, string $password): array
{
    $name = trim($name);
    $email = strtolower(trim($email));
    if (strlen($name) < 2 || strlen($name) > 80) {
        throw new AppError('Please enter a name between 2 and 80 characters.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        throw new AppError('Please enter a valid email address.');
    }
    if (mb_strlen($password, 'UTF-8') < 12 || strlen($password) > 72) {
        throw new AppError('Choose a password with at least 12 characters and no more than 72 bytes.');
    }

    try {
        $statement = database()->prepare('INSERT INTO customers (name, email, password_hash) VALUES (?, ?, ?)');
        $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            throw new AppError('An account with that email already exists.', 409);
        }
        throw $error;
    }

    return customer_by_id((int) database()->lastInsertId());
}

function customer_by_id(int $id): array
{
    $statement = database()->prepare('SELECT id, name, email, points FROM customers WHERE id = ?');
    $statement->execute([$id]);
    $customer = $statement->fetch();
    if (!$customer) {
        throw new AppError('Customer account not found.', 404);
    }
    return [
        'id' => (int) $customer['id'],
        'name' => $customer['name'],
        'email' => $customer['email'],
        'points' => (int) $customer['points'],
    ];
}

function authenticate_customer(string $email, string $password): ?array
{
    $statement = database()->prepare('SELECT id, name, email, password_hash, points FROM customers WHERE email = ? COLLATE NOCASE');
    $statement->execute([trim($email)]);
    $customer = $statement->fetch();
    if (!$customer || !password_verify($password, $customer['password_hash'])) {
        return null;
    }
    return [
        'id' => (int) $customer['id'],
        'name' => $customer['name'],
        'email' => $customer['email'],
        'points' => (int) $customer['points'],
    ];
}

function claim_box_code(int $customerId, string $rawCode): array
{
    $normalized = normalize_box_code($rawCode);
    if (strlen($normalized) < 20 || strlen($normalized) > 40) {
        throw new AppError('That box code is not valid. Check the code inside your box and try again.', 404);
    }
    return transaction(function (PDO $pdo) use ($customerId, $normalized): array {
        $find = $pdo->prepare('SELECT id, points, product_name, used_at FROM box_codes WHERE code_hash = ?');
        $find->execute([hash('sha256', $normalized)]);
        $code = $find->fetch();
        if (!$code || $code['used_at'] !== null) {
            throw new AppError('That box code is invalid or has already been claimed.', 409);
        }

        $mark = $pdo->prepare('UPDATE box_codes SET used_by = ?, used_at = CURRENT_TIMESTAMP WHERE id = ? AND used_at IS NULL');
        $mark->execute([$customerId, $code['id']]);
        if ($mark->rowCount() !== 1) {
            throw new AppError('That box code is invalid or has already been claimed.', 409);
        }

        $credit = $pdo->prepare('UPDATE customers SET points = points + ? WHERE id = ?');
        $credit->execute([$code['points'], $customerId]);
        if ($credit->rowCount() !== 1) {
            throw new AppError('Customer account not found.', 404);
        }
        $ledger = $pdo->prepare('INSERT INTO point_ledger (customer_id, kind, points, description) VALUES (?, \'earn\', ?, ?)');
        $ledger->execute([$customerId, $code['points'], 'Box code · ' . $code['product_name']]);

        return ['points_earned' => (int) $code['points'], 'customer' => customer_by_id($customerId)];
    });
}

function make_code_batch(string $productName, int $quantity, int $points): array
{
    $productName = trim($productName);
    if (strlen($productName) < 2 || strlen($productName) > 100) {
        throw new AppError('Product name must be between 2 and 100 characters.');
    }
    if ($quantity < 1 || $quantity > 100) {
        throw new AppError('Choose a batch size between 1 and 100.');
    }
    if ($points < 1 || $points > 100000) {
        throw new AppError('Points per box must be between 1 and 100,000.');
    }

    return transaction(function (PDO $pdo) use ($productName, $quantity, $points): array {
        $insert = $pdo->prepare('INSERT INTO box_codes (code_hash, product_name, points) VALUES (?, ?, ?)');
        $codes = [];
        for ($i = 0; $i < $quantity; $i++) {
            $code = generated_code();
            $insert->execute([code_hash($code), $productName, $points]);
            $codes[] = $code;
        }
        return $codes;
    });
}

function create_reward(string $name, string $description, int $cost): void
{
    $name = trim($name);
    $description = trim($description);
    if (strlen($name) < 2 || strlen($name) > 100) {
        throw new AppError('Reward name must be between 2 and 100 characters.');
    }
    if (strlen($description) > 240) {
        throw new AppError('Reward description must be 240 characters or fewer.');
    }
    if ($cost < 1 || $cost > 1000000) {
        throw new AppError('Reward cost must be between 1 and 1,000,000 points.');
    }
    $statement = database()->prepare('INSERT INTO rewards (name, description, cost_points) VALUES (?, ?, ?)');
    $statement->execute([$name, $description, $cost]);
}

function set_reward_active(int $rewardId, bool $active): void
{
    $statement = database()->prepare('UPDATE rewards SET active = ? WHERE id = ?');
    $statement->execute([$active ? 1 : 0, $rewardId]);
    if ($statement->rowCount() !== 1) {
        throw new AppError('Reward not found.', 404);
    }
}

function redeem_reward(int $customerId, int $rewardId): array
{
    return transaction(function (PDO $pdo) use ($customerId, $rewardId): array {
        $rewardQuery = $pdo->prepare('SELECT id, name, cost_points FROM rewards WHERE id = ? AND active = 1');
        $rewardQuery->execute([$rewardId]);
        $reward = $rewardQuery->fetch();
        if (!$reward) {
            throw new AppError('This reward is no longer available.', 404);
        }

        $debit = $pdo->prepare('UPDATE customers SET points = points - ? WHERE id = ? AND points >= ?');
        $debit->execute([$reward['cost_points'], $customerId, $reward['cost_points']]);
        if ($debit->rowCount() !== 1) {
            $exists = $pdo->prepare('SELECT 1 FROM customers WHERE id = ?');
            $exists->execute([$customerId]);
            if (!$exists->fetchColumn()) {
                throw new AppError('Customer account not found.', 404);
            }
            throw new AppError('You need more points to redeem this reward.', 409);
        }

        $voucher = 'V-' . strtoupper(bin2hex(random_bytes(8)));
        $redemption = $pdo->prepare('INSERT INTO redemptions (customer_id, reward_id, points_spent, voucher_code) VALUES (?, ?, ?, ?)');
        $redemption->execute([$customerId, $reward['id'], $reward['cost_points'], $voucher]);
        $ledger = $pdo->prepare('INSERT INTO point_ledger (customer_id, kind, points, description) VALUES (?, \'redeem\', ?, ?)');
        $ledger->execute([$customerId, -$reward['cost_points'], 'Reward · ' . $reward['name']]);

        return [
            'voucher_code' => $voucher,
            'reward_name' => $reward['name'],
            'points_spent' => (int) $reward['cost_points'],
            'customer' => customer_by_id($customerId),
        ];
    });
}

function customer_summary(int $customerId): array
{
    $customer = customer_by_id($customerId);
    $rewards = database()->query('SELECT id, name, description, cost_points, active FROM rewards ORDER BY cost_points')->fetchAll();

    $ledger = database()->prepare('SELECT kind, points, description, created_at FROM point_ledger WHERE customer_id = ? ORDER BY id DESC LIMIT 10');
    $ledger->execute([$customerId]);
    $redemptions = database()->prepare('SELECT r.voucher_code, r.created_at, rw.name AS reward_name FROM redemptions r JOIN rewards rw ON rw.id = r.reward_id WHERE r.customer_id = ? ORDER BY r.id DESC LIMIT 10');
    $redemptions->execute([$customerId]);

    return [
        'customer' => $customer,
        'rewards' => $rewards,
        'activity' => $ledger->fetchAll(),
        'vouchers' => $redemptions->fetchAll(),
    ];
}

function admin_summary(): array
{
    $pdo = database();
    $stats = [
        'customers' => (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn(),
        'points_awarded' => (int) $pdo->query('SELECT COALESCE(SUM(points), 0) FROM point_ledger WHERE kind = \'earn\'')->fetchColumn(),
        'codes_ready' => (int) $pdo->query('SELECT COUNT(*) FROM box_codes WHERE used_at IS NULL')->fetchColumn(),
        'rewards_claimed' => (int) $pdo->query('SELECT COUNT(*) FROM redemptions')->fetchColumn(),
    ];
    $codes = $pdo->query(
        'SELECT b.product_name, b.points, b.created_at, b.used_at, c.email AS claimed_by
         FROM box_codes b LEFT JOIN customers c ON c.id = b.used_by
         ORDER BY b.id DESC LIMIT 12'
    )->fetchAll();
    $rewards = $pdo->query('SELECT id, name, description, cost_points, active FROM rewards ORDER BY id DESC')->fetchAll();
    $activity = $pdo->query(
        'SELECT l.kind, l.points, l.description, l.created_at, c.name, c.email
         FROM point_ledger l JOIN customers c ON c.id = l.customer_id
         ORDER BY l.id DESC LIMIT 12'
    )->fetchAll();

    return compact('stats', 'codes', 'rewards', 'activity');
}

function enforce_rate_limit(string $bucket, int $limit, int $windowSeconds): void
{
    $secret = (string) config_value('LOYALTY_APP_KEY', '');
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'local');
    $ipHash = hash_hmac('sha256', $ip, $secret);
    $now = time();
    $pdo = database();
    $expire = $pdo->prepare('DELETE FROM rate_limits WHERE happened_at < ?');
    $expire->execute([$now - 86400]);
    $delete = $pdo->prepare('DELETE FROM rate_limits WHERE bucket = ? AND ip_hash = ? AND happened_at < ?');
    $delete->execute([$bucket, $ipHash, $now - $windowSeconds]);
    $count = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND ip_hash = ? AND happened_at >= ?');
    $count->execute([$bucket, $ipHash, $now - $windowSeconds]);
    if ((int) $count->fetchColumn() >= $limit) {
        throw new AppError('Too many attempts. Please wait a little before trying again.', 429);
    }
    $insert = $pdo->prepare('INSERT INTO rate_limits (bucket, ip_hash, happened_at) VALUES (?, ?, ?)');
    $insert->execute([$bucket, $ipHash, $now]);
}
