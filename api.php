<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib.php';

load_environment();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $secure,
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function respond(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function request_data(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new AppError('Request body must be valid JSON.');
    }
    return $data;
}

function require_csrf(): void
{
    $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals((string) $_SESSION['csrf'], $token)) {
        throw new AppError('Your session expired. Refresh the page and try again.', 403);
    }
}

function require_customer(): int
{
    if (($_SESSION['role'] ?? '') !== 'customer' || (int) ($_SESSION['customer_id'] ?? 0) < 1) {
        throw new AppError('Please sign in to continue.', 401);
    }
    return (int) $_SESSION['customer_id'];
}

function require_admin(): void
{
    if (($_SESSION['role'] ?? '') !== 'admin') {
        throw new AppError('Please sign in as the factory owner.', 401);
    }
}

try {
    $appKey = (string) config_value('LOYALTY_APP_KEY', '');
    $ownerPassword = (string) config_value('LOYALTY_ADMIN_PASSWORD', '');
    if (strlen($appKey) < 32 || str_starts_with($appKey, 'replace-') || strlen($ownerPassword) < 16 || str_starts_with($ownerPassword, 'replace-')) {
        throw new AppError('Set a private app key and owner password in your .env file before using the app.', 503);
    }

    $action = (string) ($_GET['action'] ?? '');
    $data = $_SERVER['REQUEST_METHOD'] === 'POST' ? request_data() : [];

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'state') {
        $state = ['csrf' => $_SESSION['csrf'], 'role' => $_SESSION['role'] ?? null];
        if ($state['role'] === 'admin') {
            $state['admin'] = admin_summary();
        } elseif ($state['role'] === 'customer') {
            $state['customer_state'] = customer_summary(require_customer());
        } else {
            $state['rewards'] = database()->query('SELECT id, name, description, cost_points FROM rewards WHERE active = 1 ORDER BY cost_points')->fetchAll();
        }
        respond(['ok' => true, 'state' => $state]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new AppError('Method not allowed.', 405);
    }
    require_csrf();

    switch ($action) {
        case 'register':
            enforce_rate_limit('register', 8, 900);
            $customer = create_customer((string) ($data['name'] ?? ''), (string) ($data['email'] ?? ''), (string) ($data['password'] ?? ''));
            session_regenerate_id(true);
            $_SESSION['role'] = 'customer';
            $_SESSION['customer_id'] = (int) $customer['id'];
            respond(['ok' => true, 'customer_state' => customer_summary((int) $customer['id'])], 201);

        case 'login':
            enforce_rate_limit('customer-login', 10, 900);
            $customer = authenticate_customer((string) ($data['email'] ?? ''), (string) ($data['password'] ?? ''));
            if (!$customer) {
                throw new AppError('Email or password is incorrect.', 401);
            }
            session_regenerate_id(true);
            $_SESSION['role'] = 'customer';
            $_SESSION['customer_id'] = (int) $customer['id'];
            respond(['ok' => true, 'customer_state' => customer_summary((int) $customer['id'])]);

        case 'admin-login':
            enforce_rate_limit('owner-login', 8, 900);
            $password = config_value('LOYALTY_ADMIN_PASSWORD');
            if (!$password || strlen($password) < 16 || !hash_equals($password, (string) ($data['password'] ?? ''))) {
                throw new AppError('Owner password is incorrect, or owner access is not configured.', 401);
            }
            session_regenerate_id(true);
            $_SESSION['role'] = 'admin';
            unset($_SESSION['customer_id']);
            respond(['ok' => true, 'admin' => admin_summary()]);

        case 'logout':
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            respond(['ok' => true]);

        case 'claim':
            enforce_rate_limit('claim-code', 10, 900);
            $result = claim_box_code(require_customer(), (string) ($data['code'] ?? ''));
            respond(['ok' => true] + $result);

        case 'redeem':
            $result = redeem_reward(require_customer(), (int) ($data['reward_id'] ?? 0));
            respond(['ok' => true] + $result);

        case 'create-codes':
            require_admin();
            $codes = make_code_batch(
                (string) ($data['product_name'] ?? ''),
                (int) ($data['quantity'] ?? 0),
                (int) ($data['points'] ?? 0)
            );
            respond(['ok' => true, 'codes' => $codes, 'admin' => admin_summary()], 201);

        case 'create-reward':
            require_admin();
            create_reward((string) ($data['name'] ?? ''), (string) ($data['description'] ?? ''), (int) ($data['cost_points'] ?? 0));
            respond(['ok' => true, 'admin' => admin_summary()], 201);

        case 'toggle-reward':
            require_admin();
            set_reward_active((int) ($data['reward_id'] ?? 0), (bool) ($data['active'] ?? false));
            respond(['ok' => true, 'admin' => admin_summary()]);

        default:
            throw new AppError('Unknown action.', 404);
    }
} catch (AppError $error) {
    respond(['ok' => false, 'error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('BoxLoyalty error: ' . $error->getMessage());
    respond(['ok' => false, 'error' => 'Something went wrong. Please try again.'], 500);
}
