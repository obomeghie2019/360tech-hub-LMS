<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_super_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($act === 'delete') { q('DELETE FROM inquiries WHERE id = ?', [$id]); flash('Inquiry deleted.'); redirect('admin/inquiries.php'); }
    if (in_array($act, ['new', 'read', 'closed'], true)) { q('UPDATE inquiries SET status = ? WHERE id = ?', [$act, $id]); flash('Inquiry marked as ' . $act . '.'); }
    redirect('admin/inquiries.php' . ($act === 'closed' ? '' : '?id=' . $id));
}

$view = null;
if (!empty($_GET['id'])) {
    $view = row('SELECT i.*, s.title AS service FROM inquiries i LEFT JOIN services s ON s.id = i.service_id WHERE i.id = ?', [(int)$_GET['id']]);
    if ($view && $view['status'] === 'new') { q("UPDATE inquiries SET status = 'read' WHERE id = ?", [$view['id']]); $view['status'] = 'read'; }
}
$status = in_array($_GET['status'] ?? '', ['new', 'read', 'closed'], true) ? $_GET['status'] : '';
$list = rows('SELECT i.*, s.title AS service FROM inquiries i LEFT JOIN services s ON s.id = i.service_id' . ($status ? ' WHERE i.status = ?' : '') . ' ORDER BY i.created_at DESC LIMIT 300', $status ? [$status] : []);

$title = 'Inquiries & service requests';
$nav = 'inquiries';
require __DIR__ . '/_top.php';
?>
<div class="toolbar">
  <div class="tabs">
    <?php foreach (['' => 'All', 'new' => 'New', 'read' => 'Read', 'closed' => 'Closed'] as $k => $l): ?>
      <a class="<?= $status === $k ? 'on' : '' ?>" href="<?= url('admin/inquiries.php' . ($k ? '?status=' . $k : '')) ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>
</div>
<div class="inbox">
  <div class="card inbox-list">
    <?php if (!$list): ?><p class="muted">No inquiries.</p><?php endif; ?>
    <?php foreach ($list as $i): ?>
      <a class="inq-row <?= $view && $view['id'] == $i['id'] ? 'on' : '' ?>" href="<?= url('admin/inquiries.php?id=' . $i['id'] . ($status ? '&status=' . $status : '')) ?>">
        <span class="dot status-<?= e($i['status']) ?>"></span>
        <div><strong><?= e($i['name']) ?></strong> · <small><?= e($i['service'] ?: 'General') ?></small><p><?= e(excerpt($i['message'], 80)) ?></p></div>
        <small><?= e(date('j M', strtotime($i['created_at']))) ?></small>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="card inbox-view">
    <?php if (!$view): ?><p class="muted">Select an inquiry to read it.</p><?php else: ?>
      <h2><?= e($view['subject'] ?: 'Inquiry') ?></h2>
      <p class="small"><span class="tag status-<?= e($view['status']) ?>"><?= ucfirst(e($view['status'])) ?></span> · <?= e(date('j M Y, g:ia', strtotime($view['created_at']))) ?></p>
      <dl class="dl">
        <dt>Name</dt><dd><?= e($view['name']) ?></dd>
        <dt>Email</dt><dd><a href="mailto:<?= e($view['email']) ?>"><?= e($view['email']) ?></a></dd>
        <?php if ($view['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e($view['phone']) ?>"><?= e($view['phone']) ?></a></dd><?php endif; ?>
        <dt>Service</dt><dd><?= e($view['service'] ?: 'General enquiry') ?></dd>
      </dl>
      <div class="message"><?= nl2br(e($view['message'])) ?></div>
      <div class="btn-row">
        <a class="btn btn-primary" href="mailto:<?= e($view['email']) ?>?subject=<?= rawurlencode('Re: ' . $view['subject']) ?>"><i class="bi bi-reply"></i> Reply by email</a>
        <?php if ($view['phone']): ?><a class="btn btn-whatsapp" target="_blank" rel="noopener" href="https://wa.me/<?= e(preg_replace(['/\D/', '/^0/'], ['', '234'], $view['phone'])) ?>"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>">
          <?php if ($view['status'] !== 'closed'): ?><button class="btn btn-outline" name="action" value="closed"><i class="bi bi-check2-all"></i> Close</button><?php else: ?><button class="btn btn-outline" name="action" value="read">Reopen</button><?php endif; ?>
          <button class="btn btn-danger" name="action" value="delete" onclick="return confirm('Delete this inquiry?')"><i class="bi bi-trash"></i></button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/_bottom.php'; ?>
