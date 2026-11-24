<?php
/**
 * DNS Resolve Test — task-based page view.
 *
 * @var array $data
 */

$esc = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$tasks = $data['tasks'] ?? [];
$history = $data['history'] ?? [];
$zabbix_mail = $data['zabbix_mail'] ?? [];
$default_recipient = $data['default_recipient'] ?? '';
$mail_configured = !empty($data['mail_configured']);
$runner_active = !empty($data['runner_active']);
$types = $data['types'] ?? [];

$json_flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$tasks_json = json_encode($tasks, $json_flags);
$history_json = json_encode($history, $json_flags);
?>

<style>
.dns-page {
  --dns-primary: #2563eb;
  --dns-primary-dark: #1d4ed8;
  --dns-bg: #f3f6fb;
  --dns-card: #ffffff;
  --dns-border: #e2e8f0;
  --dns-text: #0f172a;
  --dns-muted: #64748b;
  --dns-ok: #16a34a;
  --dns-ok-bg: #dcfce7;
  --dns-bad: #dc2626;
  --dns-bad-bg: #fee2e2;
  --dns-neutral-bg: #e2e8f0;
  font-family: inherit;
  color: var(--dns-text);
  width: 100%;
  max-width: 100%;
  background: linear-gradient(180deg, #f7faff 0%, var(--dns-bg) 100%);
  padding: 18px 20px 22px;
  border-radius: 12px;
  box-sizing: border-box;
}
.dns-hero { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
.dns-hero h2 { margin: 0 0 4px; font-size: 22px; font-weight: 700; letter-spacing: .2px; }
.dns-hero p { margin: 0; color: var(--dns-muted); font-size: 13px; }
.dns-hero-badge { flex-shrink: 0; }
.dns-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 16px; }
.dns-stat {
  background: var(--dns-card); border: 1px solid var(--dns-border); border-radius: 10px;
  padding: 14px 16px; display: flex; align-items: center; gap: 12px;
  box-shadow: 0 1px 2px rgba(15,23,42,.04); transition: box-shadow .15s, transform .15s;
}
.dns-stat:hover { box-shadow: 0 4px 14px rgba(15,23,42,.07); transform: translateY(-1px); }
.dns-stat-icon {
  width: 34px; height: 34px; border-radius: 9px; display: inline-flex; align-items: center;
  justify-content: center; font-size: 15px; font-weight: 700; flex-shrink: 0;
}
.dns-stat-icon.blue { background: #e0edff; color: #1d4ed8; }
.dns-stat-icon.green { background: #dcfce7; color: #15803d; }
.dns-stat-icon.red { background: #fee2e2; color: #b91c1c; }
.dns-stat-icon.gray { background: #e2e8f0; color: #475569; }
.dns-stat-value { display: block; font-size: 20px; font-weight: 700; line-height: 1.15; }
.dns-stat-label { display: block; color: var(--dns-muted); font-size: 12px; margin-top: 2px; }
.dns-card {
  background: var(--dns-card); border: 1px solid var(--dns-border); border-radius: 10px;
  padding: 16px 18px; margin-bottom: 16px; box-shadow: 0 1px 2px rgba(15,23,42,.04);
}
.dns-card-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
.dns-card-head h3 {
  margin: 0; font-size: 15px; font-weight: 700; color: var(--dns-primary);
  padding-left: 9px; border-left: 3px solid var(--dns-primary); line-height: 20px;
}
.dns-card-sub { color: var(--dns-muted); font-size: 12px; }
.dns-toolbar-card { background: #eff6ff; border-color: #dbeafe; }
.dns-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.dns-toolbar .dns-spacer { flex: 1; }
.dns-search { position: relative; min-width: 220px; flex: 0 1 320px; }
.dns-search input {
  width: 100%; box-sizing: border-box; height: 34px; padding: 0 12px 0 32px;
  border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: var(--dns-text);
  font-size: 13px; font-family: inherit; outline: none; transition: border-color .15s, box-shadow .15s;
}
.dns-search input:focus { border-color: var(--dns-primary); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
.dns-search::before { content: "⌕"; position: absolute; left: 11px; top: 7px; color: var(--dns-muted); font-size: 15px; }
.dns-btn {
  border: 0; border-radius: 8px; padding: 0 14px; height: 34px; font-size: 13px; font-weight: 600;
  cursor: pointer; background: var(--dns-primary); color: #fff; font-family: inherit;
  transition: background .15s, transform .1s, box-shadow .15s; white-space: nowrap;
}
.dns-btn:hover { background: var(--dns-primary-dark); box-shadow: 0 3px 10px rgba(37,99,235,.25); }
.dns-btn:active { transform: translateY(1px); }
.dns-btn.ghost { background: #fff; color: var(--dns-primary); border: 1px solid #bfdbfe; }
.dns-btn.ghost:hover { background: #eff6ff; box-shadow: none; }
.dns-btn.danger { background: var(--dns-bad); }
.dns-btn.danger:hover { background: #b91c1c; box-shadow: 0 3px 10px rgba(220,38,38,.22); }
.dns-btn.small { height: 27px; padding: 0 9px; font-size: 12px; border-radius: 6px; }
.dns-switch { display: inline-flex; align-items: center; gap: 7px; font-size: 13px; color: #334155; white-space: nowrap; }
.dns-pill { display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.dns-pill.ok { background: var(--dns-ok-bg); color: #166534; }
.dns-pill.bad { background: var(--dns-bad-bg); color: #991b1b; }
.dns-pill.neutral { background: var(--dns-neutral-bg); color: #334155; }
.dns-pill .dot { width: 7px; height: 7px; border-radius: 50%; display: inline-block; }
.dns-pill.ok .dot { background: var(--dns-ok); }
.dns-pill.bad .dot { background: var(--dns-bad); }
.dns-pill.neutral .dot { background: #64748b; }
.dns-table-wrap { overflow-x: auto; border: 1px solid var(--dns-border); border-radius: 8px; }
.dns-table { width: 100%; border-collapse: collapse; font-size: 13px; min-width: 900px; }
.dns-table th {
  background: #f1f5ff; text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--dns-border);
  font-weight: 600; color: #334155; white-space: nowrap; position: sticky; top: 0; z-index: 1;
}
.dns-table td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.dns-table tbody tr { transition: background .12s; }
.dns-table tbody tr:hover { background: #f8fbff; }
.dns-table tbody tr:last-child td { border-bottom: 0; }
.dns-table tr.bad td { background: #fff7f7; }
.dns-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
.dns-detail { color: var(--dns-muted); font-size: 12px; max-width: 360px; overflow-wrap: anywhere; }
.dns-detail.bad { color: #b91c1c; }
.dns-ops { white-space: nowrap; }
.dns-ops .dns-btn { margin-right: 4px; }
.dns-ops .dns-btn:last-child { margin-right: 0; }
.dns-empty { color: var(--dns-muted); font-size: 13px; padding: 18px 4px; text-align: center; }
.dns-hint { color: var(--dns-muted); font-size: 12px; }
.dns-error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 10px 12px; border-radius: 8px; font-size: 13px; }
.dns-msg { font-size: 12px; }
.dns-msg.ok { color: var(--dns-ok); }
.dns-msg.bad { color: var(--dns-bad); }
.dns-mail-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.dns-mail-box { flex: 1; min-width: 280px; background: #f8fbff; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 10px 12px; font-size: 12px; color: #475569; line-height: 1.7; }

.dns-modal-overlay {
  position: fixed; inset: 0; background: rgba(15,23,42,.45); z-index: 2000;
  display: none; align-items: flex-start; justify-content: center; padding: 48px 16px 24px;
  overflow-y: auto;
}
.dns-modal-overlay.open { display: flex; }
.dns-modal {
  width: min(900px, 100%); background: #fff; border-radius: 12px; box-shadow: 0 24px 70px rgba(15,23,42,.32);
  transform: translateY(8px); opacity: 0; transition: transform .18s ease, opacity .18s ease;
}
.dns-modal-overlay.open .dns-modal { transform: translateY(0); opacity: 1; }
.dns-modal-head { display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; border-bottom: 1px solid var(--dns-border); }
.dns-modal-head h3 { margin: 0; font-size: 16px; font-weight: 700; }
.dns-icon-btn { border: 0; background: transparent; font-size: 22px; line-height: 1; color: var(--dns-muted); cursor: pointer; padding: 4px 8px; border-radius: 6px; }
.dns-icon-btn:hover { background: #f1f5f9; color: var(--dns-text); }
.dns-modal-body { padding: 18px 20px 6px; }
.dns-modal-foot { display: flex; align-items: center; gap: 8px; padding: 14px 20px 18px; border-top: 1px solid var(--dns-border); }
.dns-form-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; align-items: end; }
.dns-field label { display: block; font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 5px; }
.dns-field input[type=text], .dns-field input[type=email], .dns-field select, .dns-field textarea {
  width: 100%; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 8px;
  font-size: 13px; font-family: inherit; background: #fff; color: var(--dns-text);
  height: 34px; padding: 0 10px; line-height: 32px; outline: none; transition: border-color .15s, box-shadow .15s;
}
.dns-field textarea { height: auto; min-height: 70px; padding: 9px 10px; line-height: 1.5; resize: vertical; }
.dns-field input:focus, .dns-field select:focus, .dns-field textarea:focus { border-color: var(--dns-primary); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
.dns-span { grid-column: 1 / -1; }
.dns-checks { display: flex; flex-wrap: wrap; gap: 18px; align-items: center; min-height: 34px; }
.dns-check { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: #334155; }
.dns-toast {
  position: fixed; right: 24px; top: 24px; z-index: 3000; min-width: 200px; max-width: 420px;
  padding: 11px 16px; border-radius: 9px; font-size: 13px; font-weight: 600; color: #fff;
  box-shadow: 0 10px 30px rgba(15,23,42,.25); opacity: 0; transform: translateY(-8px);
  pointer-events: none; transition: opacity .2s, transform .2s;
}
.dns-toast.show { opacity: 1; transform: translateY(0); }
.dns-toast.ok { background: #16a34a; }
.dns-toast.bad { background: #dc2626; }
.dns-toast.neutral { background: #334155; }
@media (max-width: 1100px) {
  .dns-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .dns-hero { flex-direction: column; }
}
@media (max-width: 700px) {
  .dns-form-grid { grid-template-columns: 1fr; }
  .dns-page { padding: 14px; }
  .dns-search { flex: 1 1 100%; }
}
</style>

<div class="dns-page">
  <div class="dns-hero">
    <div>
      <h2>DNS 定时任务</h2>
      <p>手动配置定时任务，到期任务直连权威 DNS（RD=0）检查；失败时通过 Zabbix 邮箱发送告警。</p>
    </div>
    <div class="dns-hero-badge">
      <span id="dns-runner-badge" class="dns-pill <?= $runner_active ? 'ok' : 'neutral' ?>">
        <span class="dot"></span><?= $runner_active ? '后台执行器运行中' : '页面调度' ?>
      </span>
    </div>
  </div>

  <div class="dns-stats">
    <div class="dns-stat">
      <span class="dns-stat-icon blue">◈</span>
      <div><span class="dns-stat-value" id="stat-total">0</span><span class="dns-stat-label">定时任务</span></div>
    </div>
    <div class="dns-stat">
      <span class="dns-stat-icon green">●</span>
      <div><span class="dns-stat-value" id="stat-enabled">0</span><span class="dns-stat-label">已启用</span></div>
    </div>
    <div class="dns-stat">
      <span class="dns-stat-icon red">!</span>
      <div><span class="dns-stat-value" id="stat-failing">0</span><span class="dns-stat-label">当前失败</span></div>
    </div>
    <div class="dns-stat">
      <span class="dns-stat-icon gray">◷</span>
      <div><span class="dns-stat-value" id="stat-last">—</span><span class="dns-stat-label">最后执行</span></div>
    </div>
  </div>

  <div class="dns-card dns-toolbar-card">
    <div class="dns-toolbar">
      <button id="dns-new-task" class="dns-btn" type="button">+ 新建任务</button>
      <div class="dns-search"><input id="dns-search" type="text" placeholder="搜索任务、域名或权威 IP" autocomplete="off"></div>
      <span class="dns-spacer"></span>
      <label class="dns-switch"><input id="dns-auto" type="checkbox"<?= $runner_active ? ' disabled' : ' checked' ?>> 每 3 秒调度</label>
      <button id="dns-run-now" class="dns-btn ghost" type="button">立即执行</button>
    </div>
  </div>

  <div class="dns-card">
    <div class="dns-card-head">
      <h3>定时任务</h3>
      <span id="dns-summary" class="dns-card-sub">加载中…</span>
    </div>
    <div class="dns-table-wrap">
      <table class="dns-table">
        <thead>
          <tr>
            <th>定时任务</th>
            <th>目标</th>
            <th>权威</th>
            <th>期望值</th>
            <th>状态</th>
            <th>计划</th>
            <th>最后执行</th>
            <th>详情</th>
            <th>告警邮箱</th>
            <th>操作</th>
          </tr>
        </thead>
        <tbody id="dns-task-tbody"></tbody>
      </table>
    </div>
    <div id="dns-empty" class="dns-empty" style="display:none">还没有定时任务，点击「新建任务」开始配置。</div>
  </div>

  <div class="dns-card">
    <div class="dns-card-head">
      <h3>最近事件</h3>
      <span class="dns-card-sub">只记录状态变化与真实告警结果</span>
    </div>
    <div class="dns-table-wrap">
      <table class="dns-table">
        <thead>
          <tr>
            <th>时间</th>
            <th>任务</th>
            <th>状态</th>
            <th>详情</th>
            <th>告警</th>
          </tr>
        </thead>
        <tbody id="dns-history-tbody"></tbody>
      </table>
    </div>
    <div id="dns-history-empty" class="dns-empty" style="display:none">暂无事件记录。</div>
  </div>

  <div class="dns-card">
    <div class="dns-card-head">
      <h3>邮件告警</h3>
      <span class="dns-card-sub">使用 Zabbix 邮箱 · 连续 2 个周期失败发送</span>
    </div>
    <?php if ($zabbix_mail): ?>
      <?php
        $secure_labels = ['ssl' => 'SSL', 'tls' => 'STARTTLS', 'none' => '无加密'];
        $secure_label = $secure_labels[$zabbix_mail['mail_secure'] ?? ''] ?? ($zabbix_mail['mail_secure'] ?? '');
        $auth_label = trim((string) ($zabbix_mail['mail_user'] ?? '')) !== '' ? '需要认证' : '无认证';
      ?>
      <div class="dns-mail-row">
        <div class="dns-mail-box">
          <b>Zabbix 媒体类型：<?= $esc($zabbix_mail['name'] ?? '') ?></b><br>
          <?= $esc($zabbix_mail['mail_host'] ?? '') ?>:<?= $esc($zabbix_mail['mail_port'] ?? '') ?>，
          <?= $esc($secure_label) ?>，<?= $esc($auth_label) ?><br>
          from <?= $esc($zabbix_mail['mail_from'] ?? '') ?>，
          <?= ((int) ($zabbix_mail['status'] ?? 1) === 0) ? '已启用' : '已停用' ?><br>
          默认收件人：
          <?= $default_recipient !== '' ? $esc($default_recipient) : '未配置（请在任务中填写告警邮箱，或在 Zabbix 用户媒介中配置 Email 地址）' ?>
        </div>
        <button id="dns-mail-test" class="dns-btn ghost" type="button">发送测试邮件</button>
      </div>
    <?php else: ?>
      <div class="dns-error">没有找到已启用的 Zabbix Email 媒体类型，请先在 Zabbix 管理 → 媒介类型 → Email 中配置。</div>
    <?php endif; ?>
  </div>
</div>

<div class="dns-modal-overlay" id="dns-task-modal">
  <div class="dns-modal" role="dialog" aria-modal="true">
    <div class="dns-modal-head">
      <h3 id="dns-form-title">新建定时任务</h3>
      <button id="dns-modal-close" class="dns-icon-btn" type="button" aria-label="关闭">×</button>
    </div>
    <form id="dns-task-form" autocomplete="off">
      <div class="dns-modal-body">
        <input type="hidden" name="task_id" value="0">
        <div class="dns-form-grid">
          <div class="dns-field">
            <label for="t-name">任务名称</label>
            <input id="t-name" type="text" name="name" placeholder="例如：官网域名 A 记录">
          </div>
          <div class="dns-field">
            <label for="t-domain">域名</label>
            <input id="t-domain" type="text" name="domain" placeholder="example.com" required>
          </div>
          <div class="dns-field">
            <label for="t-rtype">记录类型</label>
            <select id="t-rtype" name="rtype">
              <?php foreach ($types as $type): ?>
                <option value="<?= $esc($type) ?>"><?= $esc($type) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="dns-field">
            <label for="t-server">权威 DNS IP（可选）</label>
            <input id="t-server" type="text" name="server_ip" placeholder="留空自动发现 NS">
          </div>
          <div class="dns-field">
            <label for="t-email">告警邮箱（可选）</label>
            <input id="t-email" type="email" name="email" placeholder="留空使用默认收件邮箱">
          </div>
          <div class="dns-field">
            <label for="t-interval">执行间隔（秒）</label>
            <input id="t-interval" type="text" name="interval_sec" value="3" placeholder="3">
          </div>
          <div class="dns-checks dns-span">
            <input type="hidden" name="enabled" value="0">
            <label class="dns-check"><input id="t-enabled" type="checkbox" name="enabled" value="1" checked> 启用任务</label>
            <label class="dns-check"><input id="t-nx" type="checkbox" name="nx" value="1"> 断言不存在（NXDOMAIN）</label>
            <label class="dns-check"><input id="t-ipv6" type="checkbox" name="include_ipv6" value="1"> 包含 IPv6 权威</label>
          </div>
          <div class="dns-field dns-span">
            <label for="t-expected">期望值（可选，逗号/换行分隔）</label>
            <textarea id="t-expected" name="expected" placeholder="1.2.3.4, 5.6.7.8"></textarea>
          </div>
        </div>
      </div>
      <div class="dns-modal-foot">
        <button id="dns-save-task" class="dns-btn" type="submit">保存任务</button>
        <button id="dns-cancel-edit" class="dns-btn ghost" type="button">取消</button>
        <span id="dns-form-msg" class="dns-msg"></span>
      </div>
    </form>
  </div>
</div>

<div id="dns-toast" class="dns-toast"></div>

<script id="dns-tasks-json" type="application/json"><?= $tasks_json ?></script>
<script id="dns-history-json" type="application/json"><?= $history_json ?></script>
<script>
(function () {
  var TASKS = JSON.parse(document.getElementById('dns-tasks-json').textContent || '[]');
  var HISTORY = JSON.parse(document.getElementById('dns-history-json').textContent || '[]');
  var RUNNER_ACTIVE = <?= $runner_active ? 'true' : 'false' ?>;
  var FILTER = '';

  var form = document.getElementById('dns-task-form');
  var tbody = document.getElementById('dns-task-tbody');
  var historyBody = document.getElementById('dns-history-tbody');
  var empty = document.getElementById('dns-empty');
  var historyEmpty = document.getElementById('dns-history-empty');
  var summary = document.getElementById('dns-summary');
  var auto = document.getElementById('dns-auto');
  var modal = document.getElementById('dns-task-modal');
  var toastEl = document.getElementById('dns-toast');
  var timer = null;
  var busy = false;

  function esc(v) {
    var d = document.createElement('div');
    d.appendChild(document.createTextNode(String(v === null || v === undefined ? '' : v)));
    return d.innerHTML;
  }

  function fmtTime(sec) {
    if (!sec) return '—';
    var d = new Date(sec * 1000);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
  }

  function fmtDateTime(sec) {
    if (!sec) return '—';
    var d = new Date(sec * 1000);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return (d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
  }

  function statusPill(status) {
    if (status === null || status === undefined) {
      return '<span class="dns-pill neutral"><span class="dot"></span>未检测</span>';
    }
    return status === 1
      ? '<span class="dns-pill ok"><span class="dot"></span>正常</span>'
      : '<span class="dns-pill bad"><span class="dot"></span>失败</span>';
  }

  function showToast(text, kind) {
    if (!toastEl) return;
    toastEl.className = 'dns-toast ' + (kind || 'neutral');
    toastEl.textContent = text;
    toastEl.classList.add('show');
    clearTimeout(showToast._t);
    showToast._t = setTimeout(function () { toastEl.classList.remove('show'); }, 3200);
  }

  function filteredTasks() {
    if (!FILTER) return TASKS;
    var q = FILTER.toLowerCase();
    return TASKS.filter(function (t) {
      return [t.name, t.domain, t.rtype, t.server_ip, t.email].join(' ').toLowerCase().indexOf(q) !== -1;
    });
  }

  function row(t) {
    var target = '<span class="dns-mono">' + esc(t.domain) + ' ' + esc(t.nx ? 'NX' : t.rtype) + '</span>';
    var authority = t.server_ip ? '<span class="dns-mono">' + esc(t.server_ip) + '</span>' : '<span class="dns-hint">自动发现</span>';
    var expected = t.expected ? '<span class="dns-mono">' + esc(t.expected) + '</span>' : '—';
    var email = t.email ? esc(t.email) : '<span class="dns-hint">默认</span>';
    var detail = esc(t.last_detail || '—');
    var cls = (t.last_status === 0 ? 'bad' : '');
    var statusCell = statusPill(t.last_status);
    if (t.last_status === 0 && (t.fail_streak || 0) > 0) {
      statusCell += '<div class="dns-hint">连续失败 ' + esc(t.fail_streak) + '</div>';
    }
    return '<tr data-id="' + t.task_id + '" class="' + cls + '">' +
      '<td><b>' + esc(t.name) + '</b>' + (t.enabled ? '' : ' <span class="dns-pill neutral">已停用</span>') + '</td>' +
      '<td>' + target + '</td>' +
      '<td>' + authority + '</td>' +
      '<td>' + expected + '</td>' +
      '<td>' + statusCell + '</td>' +
      '<td class="dns-mono">每 ' + esc(t.interval_sec || 3) + 's</td>' +
      '<td class="dns-mono">' + fmtTime(t.last_check) + '</td>' +
      '<td class="dns-detail ' + cls + '" title="' + detail + '">' + (detail.length > 90 ? detail.slice(0, 90) + '…' : detail) + '</td>' +
      '<td>' + email + '</td>' +
      '<td class="dns-ops">' +
        '<button class="dns-btn ghost small" data-action="check" data-id="' + t.task_id + '">执行</button>' +
        '<button class="dns-btn ghost small" data-action="toggle" data-id="' + t.task_id + '">' + (t.enabled ? '停用' : '启用') + '</button>' +
        '<button class="dns-btn ghost small" data-action="edit" data-id="' + t.task_id + '">编辑</button>' +
        '<button class="dns-btn danger small" data-action="delete" data-id="' + t.task_id + '">删除</button>' +
      '</td></tr>';
  }

  function renderTasks() {
    if (!tbody) return;
    var list = filteredTasks();
    tbody.innerHTML = list.map(row).join('');
    if (empty) {
      empty.style.display = TASKS.length === 0 ? '' : 'none';
      empty.textContent = TASKS.length === 0 ? '还没有定时任务，点击「新建任务」开始配置。' : '没有匹配的任务。';
      if (list.length === 0 && TASKS.length > 0) empty.style.display = '';
    }
    updateStats();
  }

  function renderHistory() {
    if (!historyBody) return;
    historyBody.innerHTML = HISTORY.map(function (h) {
      var alertCell = '—';
      if (h.alert_sent) alertCell = '<span class="dns-pill ok">已发送</span>';
      else if (h.alert_error) alertCell = '<span class="dns-pill bad" title="' + esc(h.alert_error) + '">失败</span>';
      var detail = esc(h.detail || '—');
      return '<tr class="' + (h.status === 0 ? 'bad' : '') + '">' +
        '<td class="dns-mono">' + fmtDateTime(h.clock) + '</td>' +
        '<td><b>' + esc(h.task_name) + '</b><br><span class="dns-mono">' + esc(h.domain) + ' ' + esc(h.rtype) + '</span></td>' +
        '<td>' + statusPill(h.status) + '</td>' +
        '<td class="dns-detail" title="' + detail + '">' + (detail.length > 110 ? detail.slice(0, 110) + '…' : detail) + '</td>' +
        '<td>' + alertCell + '</td></tr>';
    }).join('');
    if (historyEmpty) historyEmpty.style.display = HISTORY.length ? 'none' : '';
  }

  function updateStats() {
    var enabled = TASKS.filter(function (t) { return !!t.enabled; }).length;
    var failing = TASKS.filter(function (t) { return t.last_status === 0; }).length;
    var latest = 0;
    TASKS.forEach(function (t) { if (t.last_check && t.last_check > latest) latest = t.last_check; });
    var setText = function (id, text) { var el = document.getElementById(id); if (el) el.textContent = text; };
    setText('stat-total', TASKS.length);
    setText('stat-enabled', enabled);
    setText('stat-failing', failing);
    setText('stat-last', latest ? fmtTime(latest) : '—');
    var failEl = document.getElementById('stat-failing');
    if (failEl) failEl.style.color = failing ? 'var(--dns-bad)' : '';
    if (summary) {
      summary.textContent = '共 ' + TASKS.length + ' 个任务，启用 ' + enabled + ' 个，失败 ' + failing + ' 个' +
        (latest ? '；最后执行 ' + fmtTime(latest) : '');
    }
  }

  function updateRunnerBadge(active) {
    var badge = document.getElementById('dns-runner-badge');
    if (!badge) return;
    badge.className = 'dns-pill ' + (active ? 'ok' : 'neutral');
    badge.innerHTML = '<span class="dot"></span>' + (active ? '后台执行器运行中' : '页面调度');
  }

  function post(action, params) {
    return fetch('zabbix.php?action=' + action, {
      method: 'POST',
      body: params,
      headers: {'Content-Type': 'application/x-www-form-urlencoded'}
    }).then(function (r) { return r.json(); });
  }

  function applyTasks(updates) {
    (updates || []).forEach(function (r) {
      var t = TASKS.find(function (x) { return x.task_id === r.task_id; });
      if (!t) return;
      t.last_status = r.ok ? 1 : 0;
      t.last_detail = r.detail;
      t.last_check = r.last_check;
      if (r.fail_streak !== undefined) t.fail_streak = r.fail_streak;
    });
  }

  function runTasks(onlyId, force) {
    if (busy) return Promise.resolve();
    busy = true;
    var params = new URLSearchParams();
    if (onlyId) params.set('task_id', onlyId);
    if (force) params.set('force', '1');
    return post('dnsresolve.tasks.run', params).then(function (data) {
      if (!data.ok) return;
      applyTasks(data.tasks);
      if (data.history) { HISTORY = data.history; renderHistory(); }
      renderTasks();
      var alertErrors = (data.tasks || []).filter(function (r) { return r.alert_error; });
      if (alertErrors.length) showToast('邮件告警失败：' + alertErrors[0].alert_error, 'bad');
      else if ((data.tasks || []).some(function (r) { return r.alert_sent; })) showToast('已发送告警邮件', 'ok');
    }).catch(function () { showToast('执行请求失败', 'bad'); })
      .finally(function () { busy = false; });
  }

  function refreshTasks() {
    if (busy) return Promise.resolve();
    busy = true;
    return post('dnsresolve.tasks.list', new URLSearchParams()).then(function (data) {
      if (data.ok) {
        TASKS = data.tasks || [];
        HISTORY = data.history || HISTORY;
        renderTasks();
        renderHistory();
      }
      if (data.runner_active === false && RUNNER_ACTIVE) {
        RUNNER_ACTIVE = false;
        if (auto) auto.disabled = false;
        updateRunnerBadge(false);
        start();
      }
      else if (data.runner_active === true && !RUNNER_ACTIVE) {
        RUNNER_ACTIVE = true;
        if (auto) { auto.disabled = true; auto.checked = false; }
        updateRunnerBadge(true);
        start();
      }
    }).catch(function () {}).finally(function () { busy = false; });
  }

  function start() {
    if (timer) { clearInterval(timer); timer = null; }
    if (RUNNER_ACTIVE) {
      timer = setInterval(refreshTasks, 3000);
      return;
    }
    if (auto && auto.checked) {
      timer = setInterval(function () { runTasks(0, false); }, 3000);
    }
  }

  function openModal(t) {
    form.elements['task_id'].value = t ? t.task_id : '0';
    form.elements['name'].value = t ? t.name : '';
    form.elements['domain'].value = t ? t.domain : '';
    form.elements['rtype'].value = t ? t.rtype : 'A';
    form.elements['server_ip'].value = t ? t.server_ip : '';
    form.elements['email'].value = t ? t.email : '';
    form.elements['interval_sec'].value = t ? (t.interval_sec || 3) : 3;
    form.elements['expected'].value = t ? t.expected : '';
    form.elements['enabled'].checked = t ? !!t.enabled : true;
    form.elements['nx'].checked = t ? !!t.nx : false;
    form.elements['include_ipv6'].checked = t ? !!t.include_ipv6 : false;
    document.getElementById('dns-form-title').textContent = t ? '编辑定时任务' : '新建定时任务';
    var msg = document.getElementById('dns-form-msg');
    if (msg) { msg.textContent = ''; msg.className = 'dns-msg'; }
    modal.classList.add('open');
    setTimeout(function () { form.elements['domain'].focus(); }, 50);
  }

  function closeModal() {
    modal.classList.remove('open');
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var params = new URLSearchParams(new FormData(form));
    var msg = document.getElementById('dns-form-msg');
    post('dnsresolve.task.save', params).then(function (data) {
      if (!data.ok) {
        if (msg) { msg.className = 'dns-msg bad'; msg.textContent = data.error || '保存失败'; }
        return;
      }
      closeModal();
      showToast('任务已保存', 'ok');
      refreshTasks();
    }).catch(function () {
      if (msg) { msg.className = 'dns-msg bad'; msg.textContent = '请求失败'; }
    });
  });

  document.getElementById('dns-new-task').addEventListener('click', function () { openModal(null); });
  document.getElementById('dns-modal-close').addEventListener('click', closeModal);
  document.getElementById('dns-cancel-edit').addEventListener('click', closeModal);
  modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });

  document.getElementById('dns-search').addEventListener('input', function (e) {
    FILTER = e.target.value.trim();
    renderTasks();
  });

  tbody.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-action]');
    if (!btn) return;
    var id = parseInt(btn.dataset.id, 10);
    var action = btn.dataset.action;
    var t = TASKS.find(function (x) { return x.task_id === id; });
    if (action === 'edit' && t) openModal(t);
    if (action === 'toggle' && t) {
      var next = t.enabled ? 0 : 1;
      post('dnsresolve.task.toggle', new URLSearchParams({task_id: id, enabled: String(next)})).then(function (data) {
        if (!data.ok) return;
        t.enabled = next;
        renderTasks();
        showToast(next ? '任务已启用' : '任务已停用', 'neutral');
      });
    }
    if (action === 'check') {
      runTasks(id, true).then(function () { showToast('任务已执行', 'neutral'); });
    }
    if (action === 'delete') {
      if (!confirm('确定删除任务「' + (t ? t.name : id) + '」？')) return;
      post('dnsresolve.task.delete', new URLSearchParams({task_id: id})).then(function (data) {
        if (!data.ok) return;
        showToast('任务已删除', 'neutral');
        refreshTasks();
      });
    }
  });

  document.getElementById('dns-run-now').addEventListener('click', function () { runTasks(0, true); });
  auto.addEventListener('change', start);

  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) {
      if (RUNNER_ACTIVE) refreshTasks(); else runTasks(0, false);
    }
  });

  document.getElementById('dns-mail-test').addEventListener('click', function () {
    var btn = this;
    btn.disabled = true;
    post('dnsresolve.mail.test', new URLSearchParams()).then(function (data) {
      showToast(data.ok ? '测试邮件已发送' : ('发送失败：' + (data.error || '')), data.ok ? 'ok' : 'bad');
    }).finally(function () { btn.disabled = false; });
  });

  renderTasks();
  renderHistory();
  if (RUNNER_ACTIVE) {
    refreshTasks();
  }
  else {
    runTasks(0, false);
  }
  start();
})();
</script>
