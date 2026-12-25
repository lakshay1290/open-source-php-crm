<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/catalog.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
startSession();

function pageStart(string $title): void {
    ?>
<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | StepCRM</title><link rel="stylesheet" href="app.css"></head>
<body><div class="shell"><header class="header"><a class="brand" href="?">Step<span>CRM</span></a>
<?php if (!empty($_SESSION['uid'])): ?>
<nav aria-label="Main navigation"><a href="?">Dashboard</a><a href="?module=employers">Employers</a><a href="?module=leads">Leads</a><a href="?module=requirements">Hiring</a><a href="?module=follow_ups">Follow-ups</a></nav>
<form method="post" action="?action=logout" class="logout"><?= csrfField() ?><button class="quiet">Sign out</button></form>
<?php endif; ?></header><main>
<?php if (isset($_SESSION['flash'])): [$msg, $err] = $_SESSION['flash']; unset($_SESSION['flash']); ?>
<p role="status" class="notice <?= $err ? 'error' : '' ?>"><?= e($msg) ?></p><?php endif; ?>
<?php
}
function pageEnd(): void { echo '</main><footer>StepCRM Community · Recruitment CRM</footer></div></body></html>'; }

try {
    $db = db();
    $db->query('SELECT id FROM users LIMIT 1');
} catch (Throwable $e) {
    http_response_code(503);
    pageStart('Setup required');
    echo '<section class="panel"><h1>Setup required</h1><p>Run the command-line installer and verify the database path and PHP SQLite extension. See the README.</p></section>';
    pageEnd();
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET','POST'], true)) { http_response_code(405); exit; }
$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
$module = is_string($_GET['module'] ?? null) ? $_GET['module'] : '';
if ($method === 'POST') requireCsrf();

if ($method === 'POST' && $action === 'logout') {
    $_SESSION = [];
    session_regenerate_id(true);
    redirect('?');
}
if (empty($_SESSION['uid'])) {
    if ($method === 'POST' && $action === 'login') {
        try {
            if ((int)($_SESSION['retry_at'] ?? 0) > time()) {
                throw new InvalidArgumentException('Please wait a moment before trying again.');
            }
            $_SESSION['retry_at'] = time() + 2;
            $password = $_POST['password'] ?? '';
            if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
                || !authenticate($db, stringInput('username', 40), $password)) {
                throw new InvalidArgumentException('Sign-in failed. Check your credentials or try again later.');
            }
            redirect('?');
        } catch (InvalidArgumentException $e) {
            flash($e->getMessage(), true);
        } catch (Throwable $e) {
            flash('Sign-in is temporarily unavailable.', true);
        }
        redirect('?');
    }
    pageStart('Sign in'); ?>
    <section class="panel signin"><h1>Sign in to your CRM</h1><p class="muted">Use the administrator account created during installation.</p>
    <form method="post" action="?action=login" class="form"><?= csrfField() ?>
    <label>Username<input name="username" required maxlength="40" autocomplete="username"></label>
    <label>Password<input type="password" name="password" required maxlength="72" autocomplete="current-password"></label>
    <button class="primary">Sign in</button></form></section>
    <?php pageEnd(); exit;
}

$catalog = catalog();
if ($module === '') {
    if ($method !== 'GET') { http_response_code(405); exit; }
    $cards = [
        ['Candidate leads', (int)$db->query('SELECT COUNT(*) FROM leads')->fetchColumn(), 'leads'],
        ['Employers', (int)$db->query('SELECT COUNT(*) FROM employers')->fetchColumn(), 'employers'],
        ['Open requirements', (int)$db->query("SELECT COUNT(*) FROM requirements WHERE status='open'")->fetchColumn(), 'requirements'],
        ['Due follow-ups', (int)query($db, "SELECT COUNT(*) FROM follow_ups WHERE status='pending' AND scheduled_at<=?", [nowLocal()])->fetchColumn(), 'follow_ups'],
    ];
    $upcoming = $db->query("SELECT f.*, l.candidate_name, e.company_name FROM follow_ups f LEFT JOIN leads l ON f.lead_id=l.id LEFT JOIN employers e ON f.employer_id=e.id WHERE f.status='pending' ORDER BY f.scheduled_at LIMIT 15")->fetchAll();
    pageStart('Dashboard'); ?>
    <div class="heading"><div><h1>Recruitment dashboard</h1><p class="muted">Manage candidates, hiring requirements and follow-ups.</p></div><a class="button primary" href="?module=leads&amp;action=new">Add lead</a></div>
    <div class="metrics"><?php foreach ($cards as [$label,$count,$link]): ?><a class="panel metric" href="?module=<?= e($link) ?>"><span><?= e($label) ?></span><strong><?= e($count) ?></strong></a><?php endforeach; ?></div>
    <section class="panel"><div class="heading"><h2>Pending follow-ups</h2><a class="button secondary" href="?module=follow_ups&amp;action=new">Schedule follow-up</a></div>
    <?php if (!$upcoming): ?><p class="muted">No pending follow-ups. Schedule one for an employer or candidate lead.</p>
    <?php else: ?><div class="scroll"><table><thead><tr><th>Contact</th><th>Type</th><th>Scheduled time</th><th></th></tr></thead><tbody>
    <?php foreach ($upcoming as $row): ?><tr><td><?= e($row['candidate_name'] ?? $row['company_name']) ?></td><td><?= e(ucfirst($row['followup_type'])) ?></td><td><?= e($row['scheduled_at']) ?></td><td><a href="?module=follow_ups&amp;action=edit&amp;id=<?= e($row['id']) ?>">Open</a></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?></section>
    <?php pageEnd(); exit;
}
if (!isset($catalog[$module])) { http_response_code(404); exit('Unknown module.'); }
$meta = $catalog[$module];
$base = '?module=' . $module;
$id = positiveId($_GET['id'] ?? '');
$row = $id ? query($db, "SELECT * FROM $module WHERE id=?", [$id])->fetch() : false;
if ($id && !$row) { http_response_code(404); exit('Record not found.'); }

if ($method === 'POST') {
    try {
        if ($action === 'save') {
            saveRecord($db, $module, $meta, $id);
            flash(ucfirst($meta['one']) . ' saved.');
        } elseif ($action === 'delete' && $id) {
            query($db, "DELETE FROM $module WHERE id=?", [$id]);
            flash(ucfirst($meta['one']) . ' deleted.');
        } else {
            http_response_code(400);
            exit('Unknown action.');
        }
        redirect($base);
    } catch (InvalidArgumentException $ex) {
        flash($ex->getMessage(), true);
        // Retain sanitized scalar input after a validation error.
        $_SESSION['form_input'] = [$module, $id, array_filter(array_intersect_key($_POST, $meta['fields']), fn($v) => is_string($v) && strlen($v) <= 10000)];
    } catch (PDOException $ex) {
        flash($action === 'delete' ? 'Could not delete. Remove related requirements or follow-ups first.' : 'Could not save the record. Please check the input and try again.', true);
    }
    redirect($action === 'delete' ? $base : $base . '&action=' . ($id ? 'edit&id=' . $id : 'new'));
}

if ($action === 'new' || ($action === 'edit' && $id)) {
    $editing = $action === 'edit';
    $data = $editing ? $row : [];
    if (isset($_SESSION['form_input'])) {
        [$savedModule, $savedId, $input] = $_SESSION['form_input'];
        unset($_SESSION['form_input']);
        if ($savedModule === $module && $savedId === $id) $data = array_replace($data, $input);
    }
    pageStart(($editing ? 'Edit ' : 'New ') . $meta['one']); ?>
    <div class="heading"><h1><?= e(($editing ? 'Edit ' : 'New ') . $meta['one']) ?></h1><a class="button secondary" href="<?= e($base) ?>">Back to list</a></div>
    <section class="panel"><form method="post" class="form" action="<?= e($base . '&action=save' . ($editing ? '&id=' . $id : '')) ?>">
    <?= csrfField() ?>
    <?php if ($module === 'follow_ups'): ?><p class="muted">Select one contact: a candidate lead or an employer. Times use <?= e(crmTimeZone()->getName()) ?>.</p><?php endif; ?>
    <div class="fields"><?php foreach ($meta['fields'] as $name => $field):
        [$label,$type] = $field; $required = $field[2] ?? false;
        $value = $data[$name] ?? ($type === 'number' ? '1' : '');
        if ($type === 'datetime-local' && strpos((string)$value, ' ') !== false) $value = str_replace(' ', 'T', substr((string)$value, 0, 16));
        $req = $required ? ' required' : '';
        ?>
        <label class="<?= $type === 'textarea' ? 'full' : '' ?>"><?= e($label) ?><?= $required ? ' *' : '' ?>
        <?php if ($type === 'select' || $type === 'relation'):
          $opts = $type === 'select' ? $field[3] : relationOptions($db, $field[3]); ?>
          <select name="<?= e($name) ?>"<?= $req ?>>
          <?php if ($type === 'relation'): ?><option value="">Select <?= e(strtolower($label)) ?></option><?php endif; ?>
          <?php foreach ($opts as $v => $opt): ?><option value="<?= e($v) ?>"<?= (string)$v === (string)$value ? ' selected' : '' ?>><?= e($opt) ?></option><?php endforeach; ?></select>
        <?php elseif ($type === 'textarea'): ?><textarea name="<?= e($name) ?>" rows="4" maxlength="10000"<?= $req ?>><?= e($value) ?></textarea>
        <?php else: ?><input type="<?= e($type) ?>" name="<?= e($name) ?>" value="<?= e($value) ?>"<?= $req ?><?= $type === 'number' ? ' min="1" max="100000"' : ' maxlength="255"' ?>>
        <?php endif; ?></label>
    <?php endforeach; ?></div><div class="actions"><button class="primary">Save <?= e($meta['one']) ?></button><a class="button secondary" href="<?= e($base) ?>">Cancel</a></div></form></section>
    <?php pageEnd(); exit;
}
if ($action === 'confirm-delete' && $id) {
    pageStart('Delete record'); ?>
    <section class="panel"><h1>Delete <?= e($meta['one']) ?>?</h1><p>This action permanently removes record #<?= e($id) ?>. Referenced records cannot be deleted until the related records are removed.</p>
    <form class="actions" method="post" action="<?= e($base . '&action=delete&id=' . $id) ?>"><?= csrfField() ?><button class="danger">Delete permanently</button><a class="button secondary" href="<?= e($base) ?>">Cancel</a></form></section>
    <?php pageEnd(); exit;
}
if ($action !== '') { http_response_code(404); exit('Unknown action.'); }

$limit = 50;
$total = (int)$db->query("SELECT COUNT(*) FROM $module")->fetchColumn();
$last = max(1, (int)ceil($total/$limit));
$page = min($last, positiveId($_GET['page'] ?? '') ?: 1);
$offset = ($page-1)*$limit;
$order = $module === 'follow_ups' ? 'scheduled_at ASC, id DESC' : 'id DESC';
$rows = $db->query("SELECT * FROM $module ORDER BY $order LIMIT $limit OFFSET $offset")->fetchAll();
$relations = [];
foreach ($meta['fields'] as $name => $field) if ($field[1] === 'relation') $relations[$name] = relationOptions($db, $field[3]);
pageStart($meta['title']); ?>
<div class="heading"><div><h1><?= e($meta['title']) ?></h1><p class="muted"><?= e($total) ?> records</p></div><a class="button primary" href="<?= e($base . '&action=new') ?>">Add <?= e($meta['one']) ?></a></div>
<section class="panel">
<?php if (!$rows): ?><p class="muted">No records yet. Add a <?= e($meta['one']) ?> to get started.</p>
<?php else: ?><div class="scroll"><table><thead><tr><?php foreach ($meta['columns'] as $col): ?><th><?= e($meta['fields'][$col][0]) ?></th><?php endforeach; ?><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $record): ?><tr><?php foreach ($meta['columns'] as $col):
  $val = $record[$col] ?? '';
  if (isset($relations[$col])) $val = $relations[$col][$val] ?? '—';
  elseif ($meta['fields'][$col][1] === 'select') $val = $meta['fields'][$col][3][$val] ?? $val;
  ?><td><?= e($val === '' ? '—' : $val) ?></td><?php endforeach; ?>
<td class="row-actions"><a href="<?= e($base . '&action=edit&id=' . $record['id']) ?>">Edit</a><a class="delete" href="<?= e($base . '&action=confirm-delete&id=' . $record['id']) ?>">Delete</a></td></tr><?php endforeach; ?></tbody></table></div>
<?php if ($last > 1): ?><div class="pagination"><?php if ($page>1): ?><a href="<?= e($base . '&page=' . ($page-1)) ?>">Previous</a><?php endif; ?><span>Page <?= e($page) ?> of <?= e($last) ?></span><?php if ($page<$last): ?><a href="<?= e($base . '&page=' . ($page+1)) ?>">Next</a><?php endif; ?></div><?php endif; ?>
<?php endif; ?></section>
<?php pageEnd();
