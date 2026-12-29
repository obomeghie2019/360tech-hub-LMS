<?php
/* AI marking setup: open to administrators and instructors. The saved key is never shown again. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $in = $_POST['s'] ?? [];
    $save = db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $save->execute(['ai_enabled', !empty($in['ai_enabled']) ? '1' : '0']);
    $prov = $in['ai_provider'] ?? '';
    $save->execute(['ai_provider', array_key_exists($prov, ai_providers()) ? $prov : 'groq']);
    $save->execute(['ai_model', mb_substr(trim((string)($in['ai_model'] ?? '')), 0, 120)]);
    $save->execute(['ai_base_url', mb_substr(trim((string)($in['ai_base_url'] ?? '')), 0, 300)]);
    $key = trim((string)($in['ai_api_key'] ?? ''));
    if ($key !== '') $save->execute(['ai_api_key', $key]);
    elseif (!empty($_POST['ai_key_clear'])) $save->execute(['ai_api_key', '']);
    setting('', '', true); // reload so the test below uses what was just saved
    if (($_POST['action'] ?? '') === 'test_ai') {
        $t = ai_test();
        flash($t['ok'] ? $t['message'] : 'AI test failed: ' . $t['message'], $t['ok'] ? 'success' : 'danger');
    } else {
        flash('AI marking settings saved.');
    }
    redirect('admin/ai-setup.php');
}

$title = 'AI marking setup';
$nav = 'ai';
require __DIR__ . '/_top.php';
$providers = ai_providers();
$cfg = ai_config();
?>
<form method="post" class="admin-form">
  <?= csrf_field() ?>
  <section class="card admin-form">
    <h2>AI marking (free)</h2>
    <p class="muted small">Quizzes with written answers, tasks and practical labs can be marked by a free AI service. Create a free key at the provider's site, paste it here, switch marking on, then press “Save &amp; test connection”. Without AI, written work waits for an instructor to mark it under <a href="<?= url('admin/submissions.php') ?>">Marking</a>.</p>
    <div class="field"><label class="check"><input type="checkbox" name="s[ai_enabled]" value="1" <?= setting('ai_enabled') === '1' ? 'checked' : '' ?>> Mark work with AI</label></div>
    <div class="field"><label for="s_ai_provider">Service</label>
      <select id="s_ai_provider" name="s[ai_provider]">
        <?php foreach ($providers as $k => $p): ?><option value="<?= e($k) ?>" data-model="<?= e($p[2]) ?>" data-link="<?= e($p[3]) ?>" <?= $cfg['provider'] === $k ? 'selected' : '' ?>><?= e($p[0]) ?></option><?php endforeach; ?>
      </select>
      <small class="help" id="aiLink"></small></div>
    <div class="field"><label for="s_ai_api_key">API key</label>
      <input id="s_ai_api_key" type="password" name="s[ai_api_key]" autocomplete="new-password" placeholder="<?= $cfg['key'] !== '' ? 'A key is saved. Leave blank to keep it.' : 'Paste your free API key' ?>">
      <small class="help">The key is stored on the server and is never shown again. To change it, paste a new one.</small>
      <?php if ($cfg['key'] !== ''): ?><label class="check"><input type="checkbox" name="ai_key_clear" value="1"> Remove the saved key</label><?php endif; ?></div>
    <div class="field"><label for="s_ai_model">Model name</label>
      <input id="s_ai_model" name="s[ai_model]" value="<?= e(setting('ai_model')) ?>" placeholder="<?= e($providers[$cfg['provider']][2]) ?>">
      <small class="help">Free providers change their model names from time to time. If marking stops working, check the provider's list of free models and update this name.</small></div>
    <div class="field" id="aiBaseRow"><label for="s_ai_base_url">Service address (only for “Other OpenAI-compatible service”)</label>
      <input id="s_ai_base_url" name="s[ai_base_url]" value="<?= e(setting('ai_base_url')) ?>" placeholder="https://…/v1"></div>
    <div class="btn-row">
      <button class="btn btn-primary"><i class="bi bi-check2"></i> Save</button>
      <button class="btn btn-outline" name="action" value="test_ai"><i class="bi bi-plug"></i> Save &amp; test connection</button>
    </div>
  </section>
</form>
<script>
(function () {
  var sel = document.getElementById('s_ai_provider'), link = document.getElementById('aiLink'), base = document.getElementById('aiBaseRow');
  function ai() {
    var o = sel.options[sel.selectedIndex];
    base.hidden = sel.value !== 'custom';
    link.innerHTML = o.dataset.link ? 'Get a free key at <a target="_blank" rel="noopener" href="' + o.dataset.link + '">' + o.dataset.link.replace('https://', '') + '</a>' : '';
  }
  sel.addEventListener('change', function () {
    var m = document.getElementById('s_ai_model'), o = sel.options[sel.selectedIndex];
    m.placeholder = o.dataset.model || ''; if (!m.value || Array.prototype.some.call(sel.options, function (x) { return x.dataset.model === m.value; })) m.value = o.dataset.model || '';
    ai();
  });
  ai();
})();
</script>
<?php require __DIR__ . '/_bottom.php'; ?>
