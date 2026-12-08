<?php
require_once __DIR__ . '/src/helpers.php';
verify_csrf();
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'dashboard';
if ($page === 'logout') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Location: index.php');
        exit;
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', (time() - 42000), $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: index.php?page=login');
    exit;
}
if ($page === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(post_str('name'));
    $email = strtolower(trim(post_str('email')));
    $pass = post_str('password');
    if ($name !== '' && strlen($name) <= 120 && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($pass) >= 12 && strlen($pass) <= 4096) {
        try {
            $q = db()->prepare("INSERT INTO users(full_name,email,password_hash) VALUES(?,?,?)");
            $q->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
            header('Location: index.php?page=login&created=1');
            exit;
        } catch (PDOException $e) {
            $error = 'Email is already registered or registration failed.';
        }
    } else
        $error = 'Enter a name (max 120 characters), a valid email, and a password with at least 12 characters.';
}
if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $q = db()->prepare("SELECT id,full_name,email,password_hash,role FROM users WHERE email=?");
    $q->execute([strtolower(trim(post_str('email')))]);
    $u = $q->fetch();
    $submittedPassword = post_str('password');
    $passwordOk = $u ? password_verify($submittedPassword, $u['password_hash']) : password_verify($submittedPassword, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
    if ($u && $passwordOk) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $u['id'], 'name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role']];
        audit_log((int) $u['id'], 'login_success');
        header('Location: index.php');
        exit;
    }
    $error = 'Invalid email or password.';
}
if (in_array($page, ['login', 'register'], true)) {
    layout_header($page === 'login' ? 'Sign in' : 'Create account');
    if (!empty($_GET['created']))
        echo '<div class="notice">Account created. Please sign in.</div>';
    if (!empty($_GET['deleted']))
        echo '<div class="notice">Your account and associated data were removed.</div>';
    if (!empty($error))
        echo '<div class="error">' . e($error) . '</div>';
    ?>
    <form method="post" class="panel auth"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <?php if ($page === 'register'): ?><label>Full name<input name="name" required></label><?php endif; ?>
        <label>Email<input type="email" name="email" required></label><label>Password<input type="password" name="password"
                minlength="<?= $page === 'register' ? 12 : 1 ?>" required></label>
        <button><?= $page === 'login' ? 'Sign in' : 'Register' ?></button>
        <p id="create-acc"><a
                href="index.php?page=<?= $page === 'login' ? 'register' : 'login' ?>"><?= $page === 'login' ? 'Create an account' : 'Already registered? Sign in' ?></a>
        </p>
    </form><?php layout_footer();
    exit;
}
require_login();
$uid = current_user()['id'];
if ($page === 'transactions' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = post_str('type');
    $db = db();
    $db->beginTransaction();
    try {
        save_transaction($uid, (int) post_str('category_id', '0'), $type, (float) post_str('amount', '0'), post_str('date'), trim(post_str('description')));
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        $error = 'Transaction was not saved. Check the amount, date, type and category.';
    }
    if (!empty($error)) { /* Re-render the form with a safe message below. */
    } else {
        header('Location: index.php?page=transactions');
        exit;
    }
}
if ($page === 'integration' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post_str('action');
    if ($action === 'create_token') {
        $scope = post_str('scope', 'read');
        $days = (int) post_str('valid_days', '90');
        $label = trim(post_str('label', 'Integration token'));
        if (!in_array($scope, ['read', 'write', 'read_write'], true) || !in_array($days, [30, 90, 365], true)) {
            header('Location: index.php?page=integration');
            exit;
        }
        if (strlen($label) > 80) {
            header('Location: index.php?page=integration&error=label');
            exit;
        }
        $plain = 'mts_' . bin2hex(random_bytes(32));
        $db = db();
        $db->beginTransaction();
        $q = $db->prepare('INSERT INTO api_tokens(user_id,token_hash,label) VALUES(?,?,?)');
        $q->execute([$uid, hash('sha256', $plain), $label ?: 'Integration token']);
        $tokenId = (int) $db->lastInsertId();
        $expiresAt = date('Y-m-d H:i:s', time() + $days * 86400);
        $q = $db->prepare('INSERT INTO api_token_policies(token_id,scope,expires_at) VALUES(?,?,?)');
        $q->execute([$tokenId, $scope, $expiresAt]);
        $db->commit();
        audit_log((int) $uid, 'api_token_created');
        $_SESSION['new_api_token'] = $plain;
    } elseif ($action === 'revoke_token') {
        $q = db()->prepare('UPDATE api_tokens SET revoked_at=NOW() WHERE id=? AND user_id=? AND revoked_at IS NULL');
        $q->execute([(int) post_str('token_id', '0'), $uid]);
        if ($q->rowCount())
            audit_log((int) $uid, 'api_token_revoked');
    }
    header('Location: index.php?page=integration');
    exit;
}
if ($page === 'import' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK || (int) ($_FILES['csv']['size'] ?? 0) > 2 * 1024 * 1024)
        $error = 'Choose a readable CSV file smaller than 2 MB.';
    else {
        $fileHash = hash_file('sha256', $_FILES['csv']['tmp_name']);
        $q = db()->prepare('SELECT id FROM import_batches WHERE user_id=? AND file_hash=?');
        $q->execute([$uid, $fileHash]);
        if ($q->fetchColumn())
            $error = 'This exact file was already imported for this account.';
        $fh = fopen($_FILES['csv']['tmp_name'], 'r');
        $head = $fh ? fgetcsv($fh, null, ',', '"', '') : false;
        if ($head && isset($head[0]))
            $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
        $head = $head ? array_map(fn($v) => strtolower(trim((string) $v)), $head) : false;
        $expected = ['date', 'type', 'category', 'amount', 'description'];
        if (!empty($error)) {
            if ($fh)
                fclose($fh);
        } elseif ($head !== $expected)
            $error = 'CSV columns must be: date,type,category,amount,description.';
        else {
            $db = db();
            $db->beginTransaction();
            $count = 0;
            $line = 1;
            try {
                while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
                    $line++;
                    if ($line > 5001)
                        throw new RuntimeException('Row limit exceeded.');
                    if (count($row) === 1 && trim((string) $row[0]) === '')
                        continue;
                    if (count($row) !== 5 || !in_array(strtolower(trim((string) $row[1])), ['income', 'expense'], true) || !is_numeric($row[3]) || !is_finite((float) $row[3]) || (float) $row[3] <= 0 || (float) $row[3] > MTS_MAX_AMOUNT)
                        throw new RuntimeException('Invalid row.');
                    $type = strtolower(trim((string) $row[1]));
                    $date = trim((string) $row[0]);
                    if (!valid_iso_date($date)) {
                        $parsed = DateTimeImmutable::createFromFormat('!m/d/Y', $date);
                        $dateErrors = DateTimeImmutable::getLastErrors();
                        if ($parsed && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)))
                            $date = $parsed->format('Y-m-d');
                    }
                    if (!valid_iso_date($date))
                        throw new RuntimeException('Invalid row date.');
                    $q = $db->prepare('SELECT id FROM categories WHERE LOWER(TRIM(name))=LOWER(TRIM(?)) AND type=? AND (user_id=? OR user_id IS NULL) ORDER BY user_id DESC LIMIT 1');
                    $q->execute([trim((string) $row[2]), $type, $uid]);
                    $cat = $q->fetchColumn();
                    if (!$cat)
                        throw new RuntimeException('Unknown category: ' . $row[2]);
                    save_transaction($uid, (int) $cat, $type, (float) $row[3], $date, (string) $row[4]);
                    $count++;
                }
                $q = $db->prepare('INSERT INTO import_batches(user_id,file_hash,original_name,imported_rows) VALUES(?,?,?,?)');
                $q->execute([$uid, $fileHash, substr(basename($_FILES['csv']['name']), 0, 255), $count]);
                $db->commit();
                $notice = "Imported $count transactions.";
                audit_log((int) $uid, 'transactions_imported');
            } catch (Throwable $e) {
                $db->rollBack();
                $error = 'Import stopped; no rows were saved. Check the CSV format, dates, amounts, row limit and category names.';
            }
            if ($fh)
                fclose($fh);
        }
    }
}
if ($page === 'budgets' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cat = (int) post_str('category_id', '0');
    $month = filter_var($_POST['month'] ?? null, FILTER_VALIDATE_INT);
    $year = filter_var($_POST['year'] ?? null, FILTER_VALIDATE_INT);
    $amount = post_str('amount');
    $amountValue = is_numeric($amount) ? (float) $amount : null;
    $check = db()->prepare("SELECT id FROM categories WHERE id=? AND type='expense' AND (user_id IS NULL OR user_id=?)");
    $check->execute([$cat, $uid]);
    if (!$check->fetchColumn() || !$month || $month < 1 || $month > 12 || !$year || $year < 2000 || $year > 2100 || $amountValue === null || !is_finite($amountValue) || $amountValue <= 0 || $amountValue > MTS_MAX_AMOUNT)
        $error = 'Choose an expense category, valid month/year, and positive budget amount.';
    else {
        $q = db()->prepare("INSERT INTO budgets(user_id,category_id,month,year,amount) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)");
        $q->execute([$uid, $cat, $month, $year, $amountValue]);
        header('Location: index.php?page=budgets');
        exit;
    }
}
if ($page === 'savings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(post_str('name'));
    $target = post_str('target');
    $current = post_str('current', '0');
    $date = post_str('target_date');
    $targetValue = is_numeric($target) ? (float) $target : null;
    $currentValue = is_numeric($current) ? (float) $current : null;
    if ($name === '' || strlen($name) > 120 || $targetValue === null || !is_finite($targetValue) || $targetValue <= 0 || $targetValue > MTS_MAX_AMOUNT || $currentValue === null || !is_finite($currentValue) || $currentValue < 0 || $currentValue > MTS_MAX_AMOUNT || ($date !== '' && !valid_iso_date($date)))
        $error = 'Enter a goal name (max 120 characters), positive target, non-negative saved amount, and valid target date.';
    else {
        $q = db()->prepare("INSERT INTO savings_goals(user_id,name,target_amount,current_amount,target_date) VALUES(?,?,?,?,?)");
        $q->execute([$uid, $name, $targetValue, $currentValue, $date ?: null]);
        header('Location: index.php?page=savings');
        exit;
    }
}
if ($page === 'ai' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        if (($_POST['ai_consent'] ?? '') !== '1')
            throw new RuntimeException('Please review and accept the AI data notice before sending.');
        $summary = user_summary($uid);
        $question = trim(post_str('question'));
        if ($question === '')
            throw new RuntimeException('Please enter a question.');
        if (strlen($question) > 4000)
            throw new RuntimeException('Please shorten your question to 4,000 characters or fewer.');
        $answer = ai_response("You are MTS, a careful personal-finance tracking assistant. Use only the provided user summary. Do not invent transactions or claim to access bank accounts. Give general budgeting education, not regulated financial, tax, or investment advice. If data is missing, say so. Be concise.", "User financial summary:\n" . json_encode($summary) . "\n\nQuestion: " . $question);
        echo json_encode(['ok' => true, 'answer' => $answer]);
    } catch (Throwable $e) {
        error_log('MTS assistant request failed: ' . $e->getMessage());
        http_response_code(400);
        $safe = in_array($e->getMessage(), ['Please review and accept the AI data notice before sending.', 'Please enter a question.', 'Please shorten your question to 4,000 characters or fewer.', 'AI is not configured. Set OPENAI_API_KEY in .env or the PHP server environment.'], true) ? $e->getMessage() : 'The assistant could not complete this request.';
        echo json_encode(['ok' => false, 'error' => $safe]);
    }
    exit;
}
if ($page === 'report' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        if (($_POST['ai_consent'] ?? '') !== '1')
            throw new RuntimeException('Please review and accept the AI data notice before sending.');
        $rawMonth = post_str('month');
        $month = (preg_match('/^\d{4}-\d{2}$/', $rawMonth) && valid_iso_date($rawMonth . '-01')) ? $rawMonth : date('Y-m');
        $summary = user_summary($uid, $month);
        $report = ai_response("Write a structured monthly personal-finance report with headings: Overview, Spending observations, Budget suggestions, Next-month actions. Use only supplied figures. Do not invent facts. Mention that this is informational, not professional financial advice.", "Create a report for " . $month . " using these verified calculations:\n" . json_encode($summary));
        echo json_encode(['ok' => true, 'report' => $report, 'summary' => $summary]);
    } catch (Throwable $e) {
        error_log('MTS report request failed: ' . $e->getMessage());
        http_response_code(400);
        $safe = in_array($e->getMessage(), ['Please review and accept the AI data notice before sending.', 'AI is not configured. Set OPENAI_API_KEY in .env or the PHP server environment.'], true) ? $e->getMessage() : 'The report could not be generated.';
        echo json_encode(['ok' => false, 'error' => $safe]);
    }
    exit;
}
if ($page === 'transactions') {
    $q = db()->prepare("SELECT id,name,type FROM categories WHERE user_id IS NULL OR user_id=? ORDER BY name");
    $q->execute([$uid]);
    $cats = $q->fetchAll();
    $q = db()->prepare("SELECT t.*,c.name category FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? ORDER BY transaction_date DESC,id DESC LIMIT 100");
    $q->execute([$uid]);
    $rows = $q->fetchAll();
    layout_header('Transactions'); ?>
    <?php if (!empty($error)): ?>
        <div class="error"><?= e($error) ?></div><?php endif; ?>
    <section class="panel">
        <h2>Add transaction</h2>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <div class="grid"><label>Type<select name="type">
                        <option value="expense">Expense</option>
                        <option value="income">Income</option>
                    </select></label>
                <label>Category<select name="category_id"><?php foreach ($cats as $c): ?>
                            <option value="<?= $c['id'] ?>" data-type="<?= e($c['type']) ?>"><?= e($c['name']) ?> (<?= e($c['type']) ?>)</option>
                        <?php endforeach; ?>
                    </select></label>
                <label>Amount (₱)<input type="number" name="amount" step=".01" min=".01" required></label><label>Date<input
                        type="date" name="date" value="<?= date('Y-m-d') ?>" required></label>
            </div>
            <label>Description<input name="description" maxlength="255"></label><button>Save transaction</button>
        </form>
    </section>
    <section class="panel">
        <h2>Recent transactions</h2>
        <div class="tablewrap">
            <table>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Amount</th>
                </tr><?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e($r['transaction_date']) ?></td>
                        <td><?= e($r['transaction_type']) ?></td>
                        <td><?= e($r['category']) ?></td>
                        <td><?= e($r['description']) ?></td>
                        <td><?= money((float) $r['amount']) ?></td>
                    </tr><?php endforeach; ?>
            </table>
        </div>
    </section>
    <script src="assets/app.js"></script><?php layout_footer();
    exit;
}
if ($page === 'integration') {
    $q = db()->prepare("SELECT t.id,t.label,t.created_at,t.revoked_at,COALESCE(p.scope,'none') scope,p.expires_at FROM api_tokens t LEFT JOIN api_token_policies p ON p.token_id=t.id WHERE t.user_id=? ORDER BY t.id DESC");
    $q->execute([$uid]);
    $tokens = $q->fetchAll();
    $q = db()->prepare("SELECT id,event_type,status,attempts,created_at FROM integration_events WHERE user_id=? ORDER BY id DESC LIMIT 20");
    $q->execute([$uid]);
    $events = $q->fetchAll();
    layout_header('Integration tools');
    if (($_GET['error'] ?? '') === 'label')
        echo '<div class="error">Token labels must be 80 characters or fewer.</div>';
    if (!empty($_SESSION['new_api_token'])) {
        echo '<div class="notice">Copy this token now; it will not be shown again: <code>' . e($_SESSION['new_api_token']) . '</code></div>';
        unset($_SESSION['new_api_token']);
    } ?>
    <section class="panel">
        <h2>API tokens</h2>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden"
                name="action" value="create_token"><label>Token label<input name="label" maxlength="80"
                    required></label><label>Access<select name="scope">
                    <option value="read">Read only</option>
                    <option value="write">Write only</option>
                    <option value="read_write">Read and write</option>
                </select></label><label>Expires after<select name="valid_days">
                    <option value="30">30 days</option>
                    <option value="90" selected>90 days</option>
                    <option value="365">365 days</option>
                </select></label><button>Create token</button></form>
        <?php foreach ($tokens as $t): ?>
            <p><?= e($t['label']) ?> · <?= e($t['scope']) ?> · <?= e($t['expires_at'] ?? 'Legacy token: no expiry') ?> ·
                <?= $t['revoked_at'] ? 'Revoked' : 'Active' ?>         <?php if (!$t['revoked_at']): ?>
                <form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input
                        type="hidden" name="action" value="revoke_token"><input type="hidden" name="token_id"
                        value="<?= $t['id'] ?>"><button>Revoke</button></form><?php endif; ?></p><?php endforeach; ?>
    </section>
    <section class="panel">
        <h2>Recent integration events</h2><?php foreach ($events as $ev): ?>
            <p>#<?= $ev['id'] ?>         <?= e($ev['event_type']) ?> · <?= e($ev['status']) ?> · <?= e($ev['created_at']) ?></p>
        <?php endforeach; ?>
        <p class="muted">Process queued events with php worker.php. Production deployments should use RabbitMQ or Kafka.</p>
    </section>
    <?php layout_footer();
    exit;
}
if ($page === 'import') {
    $q = db()->prepare('SELECT original_name,imported_rows,created_at FROM import_batches WHERE user_id=? ORDER BY id DESC LIMIT 20');
    $q->execute([$uid]);
    $batches = $q->fetchAll();
    layout_header('Import transactions');
    if (!empty($error))
        echo '<div class="error">' . e($error) . '</div>';
    if (!empty($notice))
        echo '<div class="notice">' . e($notice) . '</div>'; ?>
    <section class="panel">
        <p>CSV headers: date,type,category,amount,description. Dates: YYYY-MM-DD or M/D/YYYY. Import is all-or-nothing;
            files are limited to 2 MB and 5,000 rows. Re-uploading the same file is blocked.</p>
        <form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf"
                value="<?= e(csrf_token()) ?>"><label>CSV file<input type="file" name="csv" accept=".csv,text/csv"
                    required></label><button>Import</button></form>
        <p><a href="transactions.csv.php">Download your transactions as CSV</a></p>
    </section>
    <section class="panel">
        <h2>Recent imports</h2><?php foreach ($batches as $b): ?>
            <p><?= e($b['original_name']) ?> · <?= $b['imported_rows'] ?> rows · <?= e($b['created_at']) ?></p>
        <?php endforeach; ?>
    </section><?php layout_footer();
    exit;
}
if ($page === 'privacy') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_account') {
        $check = db()->prepare('SELECT password_hash FROM users WHERE id=?');
        $check->execute([$uid]);
        $passwordHash = $check->fetchColumn();
        if (post_str('confirm_text') !== 'DELETE' || !$passwordHash || !password_verify(post_str('password'), $passwordHash))
            $error = 'Type DELETE and enter your password to confirm account removal.';
        else {
            $db = db();
            $db->beginTransaction();
            try {
                // Remove rows that reference categories/accounts before deleting the user.
                // transactions and budgets must go before user-owned categories.
                foreach ([
                    'integration_metrics',
                    'integration_events',
                    'import_batches',
                    'audit_logs',
                    'budgets',
                    'transactions',
                    'savings_goals',
                    'api_tokens',
                    'categories',
                ] as $table) {
                    $q = $db->prepare("DELETE FROM $table WHERE user_id=?");
                    $q->execute([$uid]);
                }
                $q = $db->prepare('DELETE FROM users WHERE id=?');
                $q->execute([$uid]);
                $db->commit();
                $_SESSION = [];
                if (ini_get('session.use_cookies')) {
                    $p = session_get_cookie_params();
                    setcookie(session_name(), '', (time() - 42000), $p['path'], $p['domain'], $p['secure'], $p['httponly']);
                }
                session_destroy();
                header('Location: index.php?page=login&deleted=1');
                exit;
            } catch (Throwable $e) {
                $db->rollBack();
                $error = 'Account removal could not be completed.';
            }
        }
    }
    layout_header('Privacy and account data');
    if (!empty($error))
        echo '<div class="error">' . e($error) . '</div>'; ?>
    <section class="panel">
        <h2>Data use</h2>
        <p>This local application stores your profile, transactions, budgets, savings goals, and integration history in its
            MySQL database. AI features send a summary of your financial records and your prompt to the AI provider
            configured by the server only after you check the consent box for that request. Do not enter bank credentials or
            other secrets. Your account data is retained until you remove it or an administrator deletes the database.</p>
        <p><a href="privacy_export.php">Download a JSON copy of your personal data</a></p>
    </section>
    <section class="panel">
        <h2>Remove account and associated records</h2>
        <p>This permanently removes your account and related transactions, budgets, savings goals, tokens, import history,
            queued events, metrics and audit entries.</p>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden"
                name="action" value="delete_account"><label>Type DELETE to confirm<input name="confirm_text" required
                    autocomplete="off"></label><label>Confirm your password<input type="password" name="password" required
                    autocomplete="current-password"></label><button class="danger">Delete my account and data</button>
        </form>
    </section><?php layout_footer();
    exit;
}
if ($page === 'budgets') {
    $q = db()->prepare("SELECT id,name FROM categories WHERE type='expense' AND (user_id IS NULL OR user_id=?) ORDER BY name");
    $q->execute([$uid]);
    $cats = $q->fetchAll();
    $q = db()->prepare("SELECT b.*,c.name FROM budgets b JOIN categories c ON c.id=b.category_id WHERE b.user_id=? ORDER BY year DESC,month DESC");
    $q->execute([$uid]);
    $rows = $q->fetchAll();
    layout_header('Budgets');
    if (!empty($error))
        echo '<div class="error">' . e($error) . '</div>'; ?>
    <section class="panel">
        <h2>Set monthly budget</h2>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <div class="grid"><label>Category<select name="category_id"><?php foreach ($cats as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                    </select></label><label>Month<input type="number" name="month" min="1" max="12"
                        value="<?= date('n') ?>"></label><label>Year<input type="number" name="year"
                        value="<?= date('Y') ?>"></label><label>Amount<input type="number" step=".01" min=".01"
                        name="amount" required></label></div><button>Save budget</button>
        </form>
    </section>
    <section class="panel">
        <h2>Existing budgets</h2><?php foreach ($rows as $r): ?>
            <p><?= e($r['name']) ?> — <?= sprintf('%04d-%02d', $r['year'], $r['month']) ?> — <?= money((float) $r['amount']) ?>
            </p>
        <?php endforeach; ?>
    </section><?php layout_footer();
    exit;
}
if ($page === 'savings') {
    $q = db()->prepare("SELECT * FROM savings_goals WHERE user_id=? ORDER BY id DESC");
    $q->execute([$uid]);
    $rows = $q->fetchAll();
    layout_header('Savings goals');
    if (!empty($error))
        echo '<div class="error">' . e($error) . '</div>'; ?>
    <section class="panel">
        <h2>Create savings goal</h2>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Goal name<input
                    name="name" required></label>
            <div class="grid"><label>Target amount<input name="target" type="number" min=".01" step=".01"
                        required></label><label>Already saved<input name="current" type="number" min="0" step=".01"
                        value="0"></label><label>Target date<input name="target_date" type="date"></label></div>
            <button>Create goal</button>
        </form>
    </section>
    <section class="panel">
        <h2>Your goals</h2>
        <?php foreach ($rows as $r):
            $pct = $r['target_amount'] > 0 ? min(100, 100 * $r['current_amount'] / $r['target_amount']) : 0; ?>
            <p><b><?= e($r['name']) ?></b> — <?= money((float) $r['current_amount']) ?> /
                <?= money((float) $r['target_amount']) ?>
            </p>
            <div class="progress"><span style="width:<?= $pct ?>%"></span></div><?php endforeach; ?>
    </section><?php layout_footer();
    exit;
}
if ($page === 'ai') {
    layout_header('AI Financial Assistant'); ?>
    <section class="panel">
        <p>Ask questions about your recorded income, expenses, budgets, and savings. If you continue, a summary of your
            financial records and your question will be sent to the configured AI provider to generate a reply. Do not
            include account credentials or other secrets.</p>
        <div id="chat" class="chat"></div>
        <form id="ask"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Your question<textarea
                    name="question" required
                    placeholder="Where did I spend the most this month?"></textarea></label><label><input type="checkbox"
                    name="ai_consent" value="1" required> I understand the summary and question will be sent to the
                configured AI provider.</label><button>Ask assistant</button>
        </form>
        <p class="muted">AI output may be inaccurate and is informational, not financial advice.</p>
    </section>
    <script src="assets/app.js"></script><?php layout_footer();
    exit;
}
if ($page === 'report') {
    layout_header('Generative Financial Report'); ?>
    <section class="panel">
        <p>Generate an AI-written report based on calculated totals from your transactions. If you continue, those totals
            will be sent to the configured AI provider.</p>
        <form id="reportForm"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Report month<input
                    type="month" name="month" value="<?= date('Y-m') ?>"></label><label><input type="checkbox"
                    name="ai_consent" value="1" required> I understand these totals will be sent to the configured AI
                provider.</label><button>Generate report</button></form>
        <article id="report" class="report"></article>
        <p class="muted">AI report is informational. Verify all figures against your transaction records.</p>
    </section>
    <script src="assets/app.js"></script><?php layout_footer();
    exit;
}
$summary = user_summary($uid);
$q = db()->prepare("SELECT transaction_date,transaction_type,amount,description FROM transactions WHERE user_id=? ORDER BY transaction_date DESC,id DESC LIMIT 6");
$q->execute([$uid]);
$recent = $q->fetchAll();
layout_header('Dashboard'); ?>
<p>Welcome, <?= e(current_user()['name']) ?>. Here is your financial overview for <?= e(date('F Y')) ?>.</p>
<div class="cards">
    <div class="card"><small>Income</small><strong><?= money($summary['income']) ?></strong></div>
    <div class="card"><small>Expenses</small><strong><?= money($summary['expenses']) ?></strong></div>
    <div class="card"><small>Net cash flow</small><strong><?= money($summary['net']) ?></strong></div>
    <div class="card"><small>Savings goals</small><strong><?= money($summary['savings_total']) ?></strong></div>
</div>
<section class="panel">
    <h2>Top expense categories</h2><?php if (!$summary['expense_categories']): ?>
        <p>No expenses recorded this month yet.</p><?php else:
        foreach ($summary['expense_categories'] as $c): ?>
            <div class="barrow"><span><?= e($c['name']) ?></span><b><?= money((float) $c['total']) ?></b></div>
        <?php endforeach; endif; ?>
</section>
<section class="panel">
    <h2>Recent activity</h2><?php if (!$recent): ?>
        <p>No transactions recorded yet.</p><?php else:
        foreach ($recent as $r): ?>
            <div class="barrow">
                <span><?= e($r['transaction_date']) ?> ·
                    <?= e($r['transaction_type']) ?>         <?= !empty($r['description']) ? ' · ' . e($r['description']) : '' ?></span>
                <b><?= money((float) $r['amount']) ?></b>
            </div>
        <?php endforeach; endif; ?>
</section>
<?php layout_footer(); ?>