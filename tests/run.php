<?php
declare(strict_types=1);

putenv('LOYALTY_DB_PATH=:memory:');
putenv('LOYALTY_APP_KEY=' . str_repeat('t', 64));
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib.php';

$passed = 0;

function check(bool $condition, string $message): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "PASS: {$message}\n";
}

function expect_app_error(callable $work, int $status, string $message): void
{
    try {
        $work();
    } catch (AppError $error) {
        check($error->status === $status, $message);
        return;
    }
    throw new RuntimeException('FAIL: ' . $message . ' (no error was raised)');
}

try {
    $customer = create_customer('Avery Member', 'avery@example.test', 'correct horse battery staple');
    check($customer['points'] === 0, 'new accounts start with no points');
    check(authenticate_customer('AVERY@example.test', 'correct horse battery staple')['id'] === $customer['id'], 'customer sign-in is case-insensitive for email');
    check(authenticate_customer('avery@example.test', 'not-the-password') === null, 'incorrect passwords do not authenticate');
    expect_app_error(
        fn() => create_customer('Avery Member', 'avery@example.test', 'correct horse battery staple'),
        409,
        'duplicate customer emails are rejected'
    );

    $codes = make_code_batch('Sunday candle', 2, 75);
    check(count(array_unique($codes)) === 2, 'each generated box code is unique');
    check((bool) preg_match('/^BOX(?:-[A-F0-9]{4}){8}$/', $codes[0]), 'box codes use a long, random printable format');
    $storedHash = database()->query('SELECT code_hash FROM box_codes ORDER BY id LIMIT 1')->fetchColumn();
    check($storedHash === hash('sha256', normalize_box_code($codes[0])) && $storedHash !== $codes[0], 'the database stores only a hash of each box code');

    $claim = claim_box_code((int) $customer['id'], strtolower($codes[0]));
    check($claim['points_earned'] === 75 && $claim['customer']['points'] === 75, 'a valid box code credits its configured points');
    expect_app_error(
        fn() => claim_box_code((int) $customer['id'], $codes[0]),
        409,
        'a box code cannot be claimed a second time'
    );
    expect_app_error(
        fn() => claim_box_code((int) $customer['id'], 'BOX-0000-0000-0000-0000-0000-0000-0000-0000'),
        409,
        'unknown box codes cannot earn points'
    );
    check(customer_by_id((int) $customer['id'])['points'] === 75, 'rejected code claims never change the points balance');

    expect_app_error(
        fn() => redeem_reward((int) $customer['id'], 1),
        409,
        'members cannot spend more points than they own'
    );
    check(customer_by_id((int) $customer['id'])['points'] === 75, 'a failed redemption does not debit points');

    $bonus = make_code_batch('Welcome bundle', 1, 500);
    claim_box_code((int) $customer['id'], $bonus[0]);
    $redemption = redeem_reward((int) $customer['id'], 1);
    check($redemption['points_spent'] === 500 && strlen($redemption['voucher_code']) >= 16, 'a valid reward redemption issues a voucher');
    check($redemption['customer']['points'] === 75, 'a successful reward redemption atomically deducts its cost');
    check((int) database()->query('SELECT COUNT(*) FROM point_ledger WHERE customer_id = ' . (int) $customer['id'])->fetchColumn() === 3, 'each earn and redemption is recorded in the points ledger');

    set_reward_active(1, false);
    expect_app_error(
        fn() => redeem_reward((int) $customer['id'], 1),
        404,
        'paused rewards cannot be redeemed'
    );
    expect_app_error(
        fn() => make_code_batch('Sunday candle', 101, 75),
        400,
        'code batch size is capped'
    );
    expect_app_error(
        fn() => create_customer('Avery Member', 'bad-email', 'correct horse battery staple'),
        400,
        'invalid email addresses are rejected'
    );
    expect_app_error(
        fn() => create_customer('Long Password', 'long@example.test', str_repeat('x', 73)),
        400,
        'passwords longer than the supported hashing limit are rejected'
    );

    $summary = admin_summary();
    check($summary['stats']['customers'] === 1 && $summary['stats']['points_awarded'] === 575, 'owner totals reflect earned points and registered members');
    check($summary['stats']['codes_ready'] === 1 && $summary['stats']['rewards_claimed'] === 1, 'owner totals distinguish claimed codes and issued rewards');
    check(count(customer_summary((int) $customer['id'])['vouchers']) === 1, 'members can retrieve their voucher history');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}

echo "\n{$passed} checks passed.\n";
