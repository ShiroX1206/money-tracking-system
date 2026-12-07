<?php
require_once __DIR__ . '/helpers.php';
verify_csrf();
$page = $_GET['page'] ?? 'dashboard';
if ($page === 'logout') {
    session_destroy();
    header('Location: index.php?page=login');
    exit;
}
if ($page === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';
    if ($name && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($pass) >= 8) {
        try {
            $q = db()->prepare("INSERT INTO users(full_name,email,password_hash) VALUES(?,?,?)");
            $q->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
            header('Location: index.php?page=login&created=1');
            exit;
        } catch (PDOException $e) {
            $error = 'Email is already registered or registration failed.';
        }
    } else
        $error = 'Enter a name, valid email, and password with at least 8 characters.';
}
if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $q = db()->prepare("SELECT id,full_name,email,password_hash,role FROM users WHERE email=?");
    $q->execute([strtolower(trim($_POST['email'] ?? ''))]);
    $u = $q->fetch();
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $u['id'], 'name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role']];
        header('Location: index.php');
        exit;
    }
    $error = 'Invalid email or password.';
}
if (in_array($page, ['login', 'register'], true)) {
    layout_header($page === 'login' ? 'Sign in' : 'Create account');
    if (!empty($_GET['created']))
        echo '<div class="notice">Account created. Please sign in.</div>';
    if (!empty($error))
        echo '<div class="error">' . e($error) . '</div>';
    ?>
    <form method="post" class="panel"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <?php if ($page === 'register'): ?><label>Full name<input name="name" required></label><?php endif; ?>
        <label>Email<input type="email" name="email" required></label><label>Password<input type="password" name="password"
                minlength="8" required></label>
        <button><?= $page === 'login' ? 'Sign in' : 'Register' ?></button>
        <p><a
                href="index.php?page=<?= $page === 'login' ? 'register' : 'login' ?>"><?= $page === 'login' ? 'Create an account' : 'Already registered? Sign in' ?></a>
        </p>
    </form><?php layout_footer();
    exit;
}
require_login();
$uid = current_user()['id'];
if ($page === 'transactions' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'] === 'income' ? 'income' : 'expense';
    $q = db()->prepare("INSERT INTO transactions(user_id,category_id,transaction_type,amount,description,transaction_date) VALUES(?,?,?,?,?,?)");
    $q->execute([$uid, (int) $_POST['category_id'], $type, (float) $_POST['amount'], trim($_POST['description'] ?? ''), $_POST['date']]);
    header('Location: index.php?page=transactions');
    exit;
}
if ($page === 'budgets' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $q = db()->prepare("INSERT INTO budgets(user_id,category_id,month,year,amount) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)");
    $q->execute([$uid, (int) $_POST['category_id'], (int) $_POST['month'], (int) $_POST['year'], (float) $_POST['amount']]);
    header('Location: index.php?page=budgets');
    exit;
}
if ($page === 'savings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $q = db()->prepare("INSERT INTO savings_goals(user_id,name,target_amount,current_amount,target_date) VALUES(?,?,?,?,?)");
    $q->execute([$uid, trim($_POST['name']), (float) $_POST['target'], (float) ($_POST['current'] ?? 0), $_POST['target_date'] ?: null]);
    header('Location: index.php?page=savings');
    exit;
}
if ($page === 'ai' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $summary = user_summary($uid);
        $question = trim($_POST['question'] ?? '');
        if ($question === '')
            throw new RuntimeException('Please enter a question.');
        $answer = ai_response("You are MTS, a careful personal-finance tracking assistant. Use only the provided user summary. Do not invent transactions or claim to access bank accounts. Give general budgeting education, not regulated financial, tax, or investment advice. If data is missing, say so. Be concise.", "User financial summary:\n" . json_encode($summary) . "\n\nQuestion: " . $question);
        echo json_encode(['ok' => true, 'answer' => $answer]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
if ($page === 'report' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    try {
        $month = preg_match('/^\d{4}-\d{2}$/', $_POST['month'] ?? '') ? $_POST['month'] : date('Y-m');
        $summary = user_summary($uid, $month);
        $report = ai_response("Write a structured monthly personal-finance report with headings: Overview, Spending observations, Budget suggestions, Next-month actions. Use only supplied figures. Do not invent facts. Mention that this is informational, not professional financial advice.", "Create a report for " . $month . " using these verified calculations:\n" . json_encode($summary));
        echo json_encode(['ok' => true, 'report' => $report, 'summary' => $summary]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
if ($page === 'transactions') {
    $cats = db()->query("SELECT id,name,type FROM categories ORDER BY name")->fetchAll();
    $q = db()->prepare("SELECT t.*,c.name category FROM transactions t JOIN categories c ON c.id=t.category_id WHERE t.user_id=? ORDER BY transaction_date DESC,id DESC LIMIT 100");
    $q->execute([$uid]);
    $rows = $q->fetchAll();
    layout_header('Transactions'); ?>
    <section class="panel">
        <h2>Add transaction</h2>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <div class="grid"><label>Type<select name="type">
                        <option value="expense">Expense</option>
                        <option value="income">Income</option>
                    </select></label>
                <label>Category<select name="category_id"><?php foreach ($cats as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['type']) ?>)</option>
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
    <?php layout_footer();
    exit;
}
if ($page === 'budgets') {
    $cats = db()->query("SELECT id,name FROM categories WHERE type='expense' ORDER BY name")->fetchAll();
    $q = db()->prepare("SELECT b.*,c.name FROM budgets b JOIN categories c ON c.id=b.category_id WHERE b.user_id=? ORDER BY year DESC,month DESC");
    $q->execute([$uid]);
    $rows = $q->fetchAll();
    layout_header('Budgets'); ?>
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
    layout_header('Savings goals'); ?>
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
                <?= money((float) $r['target_amount']) ?></p>
            <div class="progress"><span style="width:<?= $pct ?>%"></span></div><?php endforeach; ?>
    </section><?php layout_footer();
    exit;
}
if ($page === 'ai') {
    layout_header('AI Financial Assistant'); ?>
    <section class="panel">
        <p>Ask questions about your recorded income, expenses, budgets, and savings. The assistant receives a summary of
            your account's own records.</p>
        <div id="chat" class="chat"></div>
        <form id="ask"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Your question<textarea
                    name="question" required
                    placeholder="Where did I spend the most this month?"></textarea></label><button>Ask assistant</button>
        </form>
        <p class="muted">AI output may be inaccurate and is informational, not financial advice.</p>
    </section>
    <script src="app.js"></script><?php layout_footer();
    exit;
}
if ($page === 'report') {
    layout_header('Generative Financial Report'); ?>
    <section class="panel">
        <p>Generate an AI-written report based on calculated totals from your transactions.</p>
        <form id="reportForm"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Report month<input
                    type="month" name="month" value="<?= date('Y-m') ?>"></label><button>Generate report</button></form>
        <article id="report" class="report"></article>
        <p class="muted">AI report is informational. Verify all figures against your transaction records.</p>
    </section>
    <script src="app.js"></script><?php layout_footer();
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
    <h2>Recent activity</h2><?php foreach ($recent as $r): ?>
        <p><?= e($r['transaction_date']) ?> · <?= e($r['transaction_type']) ?> · <?= e($r['description']) ?> ·
            <?= money((float) $r['amount']) ?>
        </p><?php endforeach; ?>
</section>
<?php layout_footer(); ?>