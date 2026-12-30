<?php
/* Generic content manager — list, create, edit and delete any table defined in _tables.php */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();
$tables = require __DIR__ . '/_tables.php';
$t = $_GET['t'] ?? '';
if (!isset($tables[$t])) { http_response_code(404); exit('Unknown section.'); }
$cfg = $tables[$t];
if (!in_array($me['role'], $cfg['roles'], true)) { http_response_code(403); exit('You do not have access to this section.'); }

$fields = $cfg['fields'];
$parent = null;
$pcol = null;
$pid = 0;
if (!empty($cfg['parent'])) {
    [$pcol, $ptable, $ptitle] = $cfg['parent'];
    $pid = (int)($_GET[$pcol] ?? 0);
    $parent = row("SELECT * FROM `$ptable` WHERE id = ?", [$pid]);
    if (!$parent) { flash('Choose a ' . rtrim($ptable, 's') . ' first.', 'info'); redirect("admin/crud.php?t=$ptable"); }
}
$base = "admin/crud.php?t=$t" . ($parent ? "&$pcol=$pid" : '');
$action = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);
$scope = $parent ? " AND `$pcol` = " . (int)$pid : '';
$row = [];
if ($id) {
    $row = row("SELECT * FROM `$t` WHERE id = ?$scope", [$id]);
    if (!$row) { flash('Item not found.', 'danger'); redirect($base); }
}
$errors = [];

/* ---------- Save / delete ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['delete'])) {
        $did = (int)$_POST['delete'];
        $blocked = [];
        foreach ($cfg['guard_delete'] ?? [] as [$ct, $cc, $cl]) {
            $n = (int)val("SELECT COUNT(*) FROM `$ct` WHERE `$cc` = ?", [$did]);
            if ($n > 0) $blocked[] = "$n $cl";
        }
        if ($blocked) {
            flash('This ' . strtolower($cfg['singular']) . ' still has ' . implode(', ', $blocked) . '. Delete those first (or untick Published to hide it).', 'danger');
            redirect($base);
        }
        if ($t === 'tech_skills') q('UPDATE courses SET is_published = 0, skill_id = NULL WHERE skill_id = ?', [$did]); // its course stays, hidden
        q("DELETE FROM `$t` WHERE id = ?$scope", [$did]);
        flash($cfg['singular'] . ' deleted.');
        redirect($base);
    }
    $in = $_POST['f'] ?? [];
    $data = [];
    foreach ($fields as $col => $f) {
        $type = $f[0];
        $v = $in[$col] ?? null;
        switch ($type) {
            case 'bool':
                $data[$col] = empty($v) ? 0 : 1;
                break;
            case 'number':
                $data[$col] = is_numeric($v) ? $v + 0 : 0;
                break;
            case 'select':
                $data[$col] = array_key_exists((string)$v, $f['options']) ? (string)$v : array_key_first($f['options']);
                break;
            case 'image':
                try {
                    $up = upload_image("img_$col", 5, '', $f['fit'] ?? null);
                    if ($up) $data[$col] = $up;
                    elseif (!empty($_POST["rm_$col"])) $data[$col] = null;
                } catch (RuntimeException $ex) {
                    $errors[] = $f[1] . ': ' . $ex->getMessage();
                }
                break;
            case 'slug':
                break; // handled below
            case 'url':
                $v = trim((string)$v);
                if ($v !== '' && !preg_match('#^https?://#i', $v)) $errors[] = $f[1] . ' must start with http:// or https://';
                $data[$col] = $v;
                break;
            default:
                $data[$col] = trim((string)$v);
        }
        if (!empty($f['required']) && ($data[$col] ?? '') === '') $errors[] = $f[1] . ' is required.';
    }
    foreach ($fields as $col => $f) {
        if ($f[0] !== 'slug') continue;
        $slug = slugify(trim((string)($in[$col] ?? '')) ?: (string)$data[$cfg['title_field']]);
        $try = $slug;
        for ($n = 2; val("SELECT id FROM `$t` WHERE `$col` = ? AND id <> ?", [$try, $id]); $n++) $try = "$slug-$n";
        $data[$col] = $try;
    }
    if ($parent) {
        $data[$pcol] = $pid;
        foreach ($cfg['inherit'] ?? [] as $ic) $data[$ic] = $parent[$ic];   // e.g. a lesson also stores its course
    }
    if (!$id && !empty($cfg['stamp_user'])) $data[$cfg['stamp_user']] = $me['id'];
    if (!$id && isset($fields['sort_order']) && (int)($data['sort_order'] ?? 0) === 0) {
        // new item with no order given: put it at the end of its list
        $data['sort_order'] = 1 + (int)val("SELECT COALESCE(MAX(sort_order), 0) FROM `$t` WHERE 1=1$scope");
    }

    if ($errors) {
        $row = array_merge($row, $data);
        $action = $id ? 'edit' : 'new';
    } else {
        $cols = array_keys($data);
        if ($id) {
            $set = implode(', ', array_map(fn($c) => "`$c` = ?", $cols));
            q("UPDATE `$t` SET $set WHERE id = ?", [...array_values($data), $id]);
            flash($cfg['singular'] . ' updated.');
        } else {
            $ph = implode(', ', array_fill(0, count($cols), '?'));
            q("INSERT INTO `$t` (`" . implode('`, `', $cols) . "`) VALUES ($ph)", array_values($data));
            $id = (int)db()->lastInsertId();
            flash($cfg['singular'] . ' created.');
        }
        if ($t === 'tech_skills') { sync_skill_courses($id); $cid = (int)val('SELECT id FROM courses WHERE skill_id = ?', [$id]); $n = $cid ? seed_starter_content($cid) : 0; flash('The course for this tech skill is up to date (Courses page and homepage).' . ($n ? " Starter content added: $n modules with lessons, labs and assessments, ready to edit." : '')); }
        redirect(isset($_POST['stay']) ? "$base&a=edit&id=$id" : $base);
    }
}

/* ---------- View ---------- */
$nav = $cfg['nav'];
$title = $cfg['label'] . ($parent ? ' — ' . $parent[$ptitle] : '');
if ($action !== 'list') $title = ($id ? 'Edit ' : 'New ') . strtolower($cfg['singular']) . ($parent ? ' — ' . $parent[$ptitle] : '');
require __DIR__ . '/_top.php';

$fill = fn($tpl, $r) => preg_replace_callback('/\{(\w+)\}/', fn($m) => urlencode((string)($r[$m[1]] ?? '')), $tpl);

if ($action === 'list'):
    $s = trim($_GET['q'] ?? '');
    $where = '1=1' . $scope;
    $params = [];
    if ($s !== '') { $where .= " AND `{$cfg['title_field']}` LIKE ?"; $params[] = "%$s%"; }
    $items = rows("SELECT * FROM `$t` WHERE $where ORDER BY {$cfg['order']} LIMIT 500", $params);
?>
  <div class="toolbar">
    <?php if ($parent): ?><a class="btn btn-ghost-dark" href="<?= url(isset($cfg['back']) ? $fill($cfg['back'], $parent) : "admin/crud.php?t={$cfg['parent'][1]}") ?>"><i class="bi bi-arrow-left"></i> Back</a><?php endif; ?>
    <form method="get" class="search-inline">
      <input type="hidden" name="t" value="<?= e($t) ?>">
      <?php if ($parent): ?><input type="hidden" name="<?= e($pcol) ?>" value="<?= $pid ?>"><?php endif; ?>
      <input name="q" value="<?= e($s) ?>" placeholder="Search…">
    </form>
    <a class="btn btn-primary" href="<?= url("$base&a=new") ?>"><i class="bi bi-plus-lg"></i> Add <?= e(strtolower($cfg['singular'])) ?></a>
  </div>
  <div class="card">
    <?php if (!$items): ?><p class="muted">Nothing here yet. Click “Add <?= e(strtolower($cfg['singular'])) ?>” to create one.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <tr><?php foreach ($cfg['list'] as $label) echo '<th>' . e($label) . '</th>'; ?><th class="right">Actions</th></tr>
      <?php foreach ($items as $it): ?>
        <tr>
          <?php foreach ($cfg['list'] as $col => $label):
            $v = $it[$col]; $type = $fields[$col][0] ?? 'text'; ?>
            <td>
              <?php if ($type === 'image'): ?><?= $v ? '<img class="list-thumb" src="' . e(img_src($v)) . '" alt="">' : '<span class="list-thumb none"><i class="bi bi-image"></i></span>' ?>
              <?php elseif ($type === 'bool'): ?><span class="tag <?= $v ? 'tag-on' : 'tag-off' ?>"><?= $v ? 'Yes' : 'No' ?></span>
              <?php elseif ($col === 'price' || $col === 'amount'): ?><?= e(money($v)) ?>
              <?php elseif ($col === 'icon'): ?><i class="bi <?= e($v) ?>"></i> <small><?= e($v) ?></small>
              <?php elseif ($col === $cfg['title_field']): ?><a href="<?= url("$base&a=edit&id={$it['id']}") ?>"><strong><?= e(excerpt((string)$v, 90)) ?></strong></a>
              <?php else: ?><?= e(excerpt((string)$v, 60)) ?><?php endif; ?>
            </td>
          <?php endforeach; ?>
          <td class="right nowrap">
            <?php foreach ($cfg['actions'] ?? [] as $act): ?>
              <a class="btn btn-xs btn-ghost-dark" href="<?= url($fill($act[2], $it)) ?>" <?= !empty($act[3]) ? 'target="_blank"' : '' ?>><i class="bi <?= $act[1] ?>"></i> <?= e($act[0]) ?></a>
            <?php endforeach; ?>
            <a class="btn btn-xs btn-ghost-dark" href="<?= url("$base&a=edit&id={$it['id']}") ?>"><i class="bi bi-pencil"></i></a>
            <form method="post" class="inline" onsubmit="return confirm('Delete this <?= e(strtolower($cfg['singular'])) ?>? This cannot be undone.')">
              <?= csrf_field() ?><button class="btn btn-xs btn-danger" name="delete" value="<?= (int)$it['id'] ?>"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" enctype="multipart/form-data" class="card form admin-form">
    <?= csrf_field() ?>
    <?php foreach ($fields as $col => $f):
      [$type, $label] = $f;
      $v = $row[$col] ?? ($f['default'] ?? '');
      $name = "f[$col]"; $req = !empty($f['required']) ? 'required' : ''; ?>
      <div class="field field-<?= e($type) ?>">
        <?php if ($type === 'bool'): ?>
          <label class="check"><input type="checkbox" name="<?= $name ?>" value="1" <?= $v ? 'checked' : '' ?>> <?= e($label) ?></label>
        <?php else: ?>
          <label for="f_<?= e($col) ?>"><?= e($label) ?><?= $req ? ' <span class="req">*</span>' : '' ?></label>
          <?php if ($type === 'textarea'): ?>
            <textarea id="f_<?= e($col) ?>" name="<?= $name ?>" rows="3" <?= $req ?>><?= e($v) ?></textarea>
          <?php elseif ($type === 'html'): ?>
            <textarea id="f_<?= e($col) ?>" name="<?= $name ?>" class="rich" rows="12"><?= e($v) ?></textarea>
          <?php elseif ($type === 'select'): ?>
            <select id="f_<?= e($col) ?>" name="<?= $name ?>"><?php foreach ($f['options'] as $k => $o): ?><option value="<?= e($k) ?>" <?= (string)$v === (string)$k ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
          <?php elseif ($type === 'image'): ?>
            <div class="img-prev">
              <img id="pv_<?= e($col) ?>" src="<?= e(!empty($row[$col]) ? img_src($row[$col]) : '') ?>" alt="" <?= empty($row[$col]) ? 'hidden' : '' ?>>
              <div>
                <?php if (!empty($row[$col])): ?><span class="small muted">Current image. Choose a new file below to replace it.</span><br><?php endif; ?>
                <input id="f_<?= e($col) ?>" type="file" name="img_<?= e($col) ?>" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="pv_<?= e($col) ?>">
                <?php if (!empty($row[$col])): ?><label class="check"><input type="checkbox" name="rm_<?= e($col) ?>" value="1"> Remove image</label><?php endif; ?>
              </div>
            </div>
          <?php elseif ($type === 'number'): ?>
            <input id="f_<?= e($col) ?>" type="number" step="<?= e($f['step'] ?? '1') ?>" name="<?= $name ?>" value="<?= e($v === '' ? 0 : $v) ?>">
          <?php else: ?>
            <input id="f_<?= e($col) ?>" type="<?= $type === 'url' ? 'url' : 'text' ?>" name="<?= $name ?>" value="<?= e($v) ?>" <?= $req ?>>
          <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($f['help'])): ?><small class="help"><?= e($f['help']) ?></small><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <div class="form-actions">
      <button class="btn btn-primary"><i class="bi bi-check2"></i> Save</button>
      <button class="btn btn-outline" name="stay" value="1">Save &amp; keep editing</button>
      <a class="btn btn-ghost-dark" href="<?= url($base) ?>">Cancel</a>
    </div>
  </form>
<script>
document.querySelectorAll('input[type=file][data-preview]').forEach(function (inp) {
  inp.addEventListener('change', function () {
    var img = document.getElementById(inp.dataset.preview), f = inp.files && inp.files[0];
    if (!img || !f || !/^image\//.test(f.type)) return;
    img.src = URL.createObjectURL(f); img.hidden = false;
  });
});
</script>
<?php endif;
require __DIR__ . '/_bottom.php';
