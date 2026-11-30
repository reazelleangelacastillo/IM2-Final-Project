<?php
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/../db.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pageTitle = 'Archive';
$pageStyles = ['fines.css', 'archive.css'];

$restored = is_string($_GET['restored'] ?? null) ? $_GET['restored'] : '';
$pageError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrfToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $pubId = is_string($_POST['pub_id'] ?? null) ? trim($_POST['pub_id']) : '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $pageError = 'Your session expired. Refresh the page and try again.';
    } else {
        try {
            $pdo->prepare('SET @archive_staff_id = ?')->execute([current_libstaff_id()]);
            $restore = $pdo->prepare('UPDATE publication SET archived_at = NULL, archived_by = NULL WHERE pub_id = ? AND archived_at IS NOT NULL');
            $restore->execute([$pubId]);
            if ($restore->rowCount() === 1) {
                header('Location: archive.php?restored=' . urlencode($pubId));
                exit;
            }
            $pageError = 'That title was not found or is already restored.';
        } catch (PDOException $e) {
            $pageError = 'Could not restore the title. Please try again.';
        }
    }
}

$types = ['all' => 'All', 'books' => 'Books', 'periodicals' => 'Periodicals'];
$type = is_string($_GET['type'] ?? null) && isset($types[$_GET['type']]) ? $_GET['type'] : 'all';
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';

$counts = $pdo->query('
    SELECT COALESCE(SUM(pe.pub_id IS NULL), 0) AS books, COALESCE(SUM(pe.pub_id IS NOT NULL), 0) AS periodicals
    FROM publication p
    LEFT JOIN periodicals pe ON pe.pub_id = p.pub_id
    WHERE p.archived_at IS NOT NULL
')->fetch();

$sql = "
    SELECT p.pub_id, p.title, p.archived_at,
           IF(pe.pub_id IS NULL, 'Book', 'Periodical') AS item_type,
           COALESCE(pe.ISSN, b.ISBN) AS identifier,
           (SELECT COUNT(*) FROM `pub copies` pc WHERE pc.pub_id = p.pub_id) AS copies,
           CONCAT(u.user_fname, ' ', u.user_lname) AS archived_by_name
    FROM publication p
    LEFT JOIN books b ON b.pub_id = p.pub_id
    LEFT JOIN periodicals pe ON pe.pub_id = p.pub_id
    LEFT JOIN library_staff ls ON ls.libstaff_id = p.archived_by
    LEFT JOIN `user` u ON u.user_id = ls.user_id
    WHERE p.archived_at IS NOT NULL";
$params = [];
if ($type === 'books') {
    $sql .= ' AND pe.pub_id IS NULL';
} elseif ($type === 'periodicals') {
    $sql .= ' AND pe.pub_id IS NOT NULL';
}
if ($q !== '') {
    $sql .= ' AND (p.pub_id LIKE ? OR p.title LIKE ? OR b.ISBN LIKE ? OR pe.ISSN LIKE ?)';
    $params = array_fill(0, 4, '%' . addcslashes($q, '%_\\') . '%');
}
$stmt = $pdo->prepare($sql . ' ORDER BY p.archived_at DESC');
$stmt->execute($params);
$archivedRows = $stmt->fetchAll();

$historyRows = $pdo->query("
    SELECT l.logged_at, l.action, l.pub_id, p.title, CONCAT(u.user_fname, ' ', u.user_lname) AS staff_name
    FROM archive_log l
    JOIN publication p ON p.pub_id = l.pub_id
    LEFT JOIN library_staff ls ON ls.libstaff_id = l.libstaff_id
    LEFT JOIN `user` u ON u.user_id = ls.user_id
    ORDER BY l.log_id DESC
    LIMIT 50
")->fetchAll();

function h($value): string
{
    return htmlspecialchars((string) $value);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/lib/head.php'; ?>
</head>
<body>

<?php require __DIR__ . '/lib/header.php'; ?>

<main class="page-container">
    <section class="card">
        <h2 class="page-title">Archive</h2>
        <p class="page-note">Deleted books and periodicals are kept here. Restore a title to put it back in the catalog with its copies and history.</p>
        <div class="summary-grid archive-summary">
            <div class="summary-card">
                <div class="summary-label">Archived Books</div>
                <div class="summary-value"><?php echo (int) $counts['books']; ?></div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Archived Periodicals</div>
                <div class="summary-value"><?php echo (int) $counts['periodicals']; ?></div>
            </div>
        </div>
    </section>

    <section class="card">
        <div class="fines-toolbar">
            <div class="filter-row">
                <?php foreach ($types as $key => $label): ?>
                    <a class="filter-btn<?php echo $key === $type ? ' active' : ''; ?>"
                       href="archive.php?<?php echo h(http_build_query(['type' => $key, 'q' => $q])); ?>"><?php echo h($label); ?></a>
                <?php endforeach; ?>
            </div>
            <form class="search-row toolbar-search" method="GET" action="archive.php">
                <i class="bi bi-search"></i>
                <input type="hidden" name="type" value="<?php echo h($type); ?>">
                <input type="text" name="q" value="<?php echo h($q); ?>" placeholder="Title, publication ID, ISBN or ISSN" aria-label="Search archive" autocomplete="off">
            </form>
        </div>

        <?php if ($restored !== ''): ?>
            <p class="alert-success" role="status"><?php echo h($restored); ?> was restored to the catalog.</p>
        <?php endif; ?>
        <?php if ($pageError !== ''): ?>
            <p class="alert-danger" role="alert"><?php echo h($pageError); ?></p>
        <?php endif; ?>

        <div class="table-wrap">
            <?php if (!$archivedRows): ?>
                <p class="empty-cell"><?php echo $q !== '' ? 'No archived titles match your search.' : 'Nothing is archived.'; ?></p>
            <?php else: ?>
                <table class="mini-table">
                    <thead>
                        <tr>
                            <th>Publication ID</th>
                            <th>Title</th>
                            <th>Type</th>
                            <th>ISBN / ISSN</th>
                            <th>Copies</th>
                            <th>Archived By</th>
                            <th>Archived On</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($archivedRows as $row): ?>
                            <tr>
                                <td><?php echo h($row['pub_id']); ?></td>
                                <td><?php echo h($row['title']); ?></td>
                                <td><?php echo h($row['item_type']); ?></td>
                                <td><?php echo h($row['identifier']); ?></td>
                                <td><?php echo (int) $row['copies']; ?></td>
                                <td><?php echo h($row['archived_by_name'] ?? 'Unknown'); ?></td>
                                <td><?php echo h(date('M j, Y g:i A', strtotime($row['archived_at']))); ?></td>
                                <td>
                                    <form method="POST" action="archive.php" class="js-restore" data-title="<?php echo h($row['title']); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="pub_id" value="<?php echo h($row['pub_id']); ?>">
                                        <button class="btn-secondary btn-small" type="submit"><i class="bi bi-arrow-counterclockwise"></i> Restore</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <h2 class="page-title">History</h2>
        <p class="page-note">The latest archive and restore actions, newest first.</p>
        <div class="table-wrap">
            <?php if (!$historyRows): ?>
                <p class="empty-cell">No archive activity yet.</p>
            <?php else: ?>
                <table class="mini-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Action</th>
                            <th>Publication ID</th>
                            <th>Title</th>
                            <th>Staff</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historyRows as $row): ?>
                            <tr>
                                <td><?php echo h(date('M j, Y g:i A', strtotime($row['logged_at']))); ?></td>
                                <td><span class="tag <?php echo $row['action'] === 'Restored' ? 'tag-green' : 'tag-red'; ?>"><?php echo h($row['action']); ?></span></td>
                                <td><?php echo h($row['pub_id']); ?></td>
                                <td><?php echo h($row['title']); ?></td>
                                <td><?php echo h($row['staff_name'] ?? 'Unknown'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php require __DIR__ . '/lib/confirm_dialog.php'; ?>

<script>
    document.querySelectorAll('.js-restore').forEach(function (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const ok = await window.bpConfirm({
                title: 'Restore Title',
                message: 'Restore "' + form.dataset.title + '" to the catalog? It will show up again in the lists and can be borrowed.',
                buttons: [{ label: 'Restore', value: true, kind: 'primary' }]
            });
            if (ok) {
                form.submit();
            }
        });
    });
</script>

</body>
</html>
