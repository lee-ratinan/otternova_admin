<?php
/**
 * One support ticket; see App\Controllers\Support::ticket(). The conversation on the left: the client's messages,
 * the staff's replies (the client sees these, signed Otternova Support) and notes (never shown to the client), with
 * the reply and note forms. The detail on the right: status, priority, assignee and team, each saved when changed.
 * Every form posts to admin/support/{action}; the page reloads after it, or goes back to the queue when the ticket
 * was moved where the staff member no longer sees it.
 * @var array $ticket      v1/staff/support/ticket's ticket
 * @var array $timeline    [{public_id, event_type (M, R, N, S, A, P, D), event_text, from_value, to_value, author_name, is_staff, created_at}]
 * @var array $assignees   [{public_id, full_name, department_code}]
 * @var array $departments department codes a ticket may be moved to
 */

use App\Controllers\ClientBilling as B;
use App\Controllers\Support as S;

$this->extend('_layout');
$t        = $ticket;
$status   = (string) ($t['ticket_status'] ?? '');
$closed   = $status === 'C';
$badge    = static fn (array $badges, string $code): string => '<span class="badge ' . esc($badges[$code]['class'] ?? 'bg-secondary', 'attr') . '">'
    . esc($badges[$code]['label'] ?? $code) . '</span>';
$names    = array_column($assignees, 'full_name', 'public_id');
$describe = static function (array $e) use ($names): string {
    $from = (string) ($e['from_value'] ?? '');
    $to   = (string) ($e['to_value'] ?? '');
    switch ($e['event_type'] ?? '') {
        case 'S':
            return 'changed the status from ' . (S::STATUSES[$from]['label'] ?? $from) . ' to ' . (S::STATUSES[$to]['label'] ?? $to);
        case 'P':
            return 'changed the priority from ' . (S::PRIORITIES[$from]['label'] ?? $from) . ' to ' . (S::PRIORITIES[$to]['label'] ?? $to);
        case 'A':
            return $to === '' ? 'unassigned the ticket' : 'assigned the ticket to ' . ($names[$to] ?? 'someone');
        case 'D':
            return 'moved the ticket from ' . ($from === '' ? '—' : $from) . ' to ' . $to;
    }
    return '';
};
$rows = [
    'Business'    => '<a href="' . esc(base_url('admin/clients/businesses/view/' . rawurlencode((string) ($t['business_slug'] ?? ''))), 'attr') . '">'
        . esc((string) ($t['business_name'] ?? '')) . '</a>',
    'Opened By'   => esc((string) ($t['opened_by_name'] ?? '')) . (empty($t['opened_by_email']) ? '' : '<div class="small text-secondary">' . esc((string) $t['opened_by_email']) . '</div>'),
    'Category'    => esc(S::CATEGORIES[$t['category'] ?? ''] ?? ''),
    'Language'    => '<code>' . esc((string) ($t['locale'] ?? '')) . '</code>',
    'Opened'      => B::time($t['created_at'] ?? null),
    'Reply Due'   => B::time($t['response_due_at'] ?? null) . (! empty($t['is_overdue']) ? ' <span class="badge bg-danger">Overdue</span>' : ''),
    'First Reply' => empty($t['first_response_at']) ? '<span class="text-muted">&mdash;</span>'
        : B::time($t['first_response_at']) . ' <span class="text-secondary">· in ' . esc(formatDuration(isset($t['first_response_seconds']) ? (int) $t['first_response_seconds'] : null)) . '</span>',
    'Resolved'    => empty($t['resolved_at']) ? '<span class="text-muted">&mdash;</span>'
        : esc((string) ($t['resolved_by_name'] ?? '')) . ' <span class="text-secondary">·</span> ' . B::time($t['resolved_at']),
];
?>
<?= $this->section('content') ?>
    <section class="section" data-ticket="<?= esc((string) ($t['public_id'] ?? ''), 'attr') ?>">
        <div class="row g-4">
            <div class="col-12 col-xl-8">
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <h5 class="card-title"><?= esc((string) ($t['subject'] ?? '')) ?></h5>
                            <p class="card-subtitle"><?= esc((string) ($t['reference'] ?? '')) ?> · <?= esc((string) ($t['business_name'] ?? '')) ?></p>
                        </div>
                        <div><?= $badge(S::STATUSES, $status) ?> <?= $badge(S::PRIORITIES, (string) ($t['priority'] ?? '')) ?></div>
                    </div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <?php foreach ($timeline as $e) :
                                $type   = (string) ($e['event_type'] ?? '');
                                $author = esc((string) ($e['author_name'] ?? '') ?: 'Someone no longer here'); ?>
                                <?php if (in_array($type, ['M', 'R', 'N'], true)) : ?>
                                    <li class="list-group-item px-0">
                                        <div class="small <?= $type === 'R' ? 'text-primary' : 'text-secondary' ?>">
                                            <i class="bi <?= $type === 'N' ? 'bi-sticky' : ($type === 'R' ? 'bi-reply' : 'bi-person') ?>"></i>
                                            <strong><?= $author ?></strong>
                                            <?= $type === 'N' ? '<span class="badge bg-warning text-dark">Note · staff only</span>' : ($type === 'R' ? '<span class="badge bg-primary">Reply</span>' : '') ?>
                                            · <?= B::time($e['created_at'] ?? null) ?>
                                        </div>
                                        <div class="mt-1 <?= $type === 'N' ? 'border-start border-3 border-warning ps-2' : '' ?>" style="white-space: pre-wrap; overflow-wrap: anywhere"><?= esc((string) ($e['event_text'] ?? '')) ?></div>
                                    </li>
                                <?php else : ?>
                                    <li class="list-group-item px-0 small text-secondary"><i class="bi bi-arrow-right-circle"></i>
                                        <?= $author ?> <?= esc($describe($e)) ?> · <?= B::time($e['created_at'] ?? null) ?></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <ul class="nav nav-tabs card-header-tabs" role="tablist">
                            <?php if (! $closed) : ?>
                                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#supportReplyTab" type="button">Reply to Client</button></li>
                            <?php endif; ?>
                            <li class="nav-item"><button class="nav-link<?= $closed ? ' active' : '' ?>" data-bs-toggle="tab" data-bs-target="#supportNoteTab" type="button">Internal Note</button></li>
                        </ul>
                    </div>
                    <div class="card-body tab-content">
                        <?php if (! $closed) : ?>
                            <form class="tab-pane fade show active" id="supportReplyTab" data-action="reply" novalidate>
                                <textarea class="form-control" name="message" rows="5" maxlength="5000" required placeholder="The client sees this, signed Otternova Support"></textarea>
                                <div class="invalid-feedback" data-error-for="message"></div>
                                <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mt-2">
                                    <label class="small text-secondary" for="supportReplyStatus">Then</label>
                                    <select class="form-select form-select-sm w-auto" id="supportReplyStatus" name="status">
                                        <option value="W" selected>Wait on the client</option>
                                        <option value="O">Keep it open</option>
                                        <option value="R">Mark resolved</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary"><i class="bi bi-send"></i> Send Reply</button>
                                </div>
                            </form>
                        <?php endif; ?>
                        <form class="tab-pane fade<?= $closed ? ' show active' : '' ?>" id="supportNoteTab" data-action="note" novalidate>
                            <textarea class="form-control" name="message" rows="4" maxlength="5000" required placeholder="For the staff only; the client never sees notes"></textarea>
                            <div class="invalid-feedback" data-error-for="message"></div>
                            <div class="d-flex justify-content-end mt-2">
                                <button type="submit" class="btn btn-warning"><i class="bi bi-sticky"></i> Add Note</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Detail</h5>
                        <p class="card-subtitle">Every time is in your timezone; the reply due time is never shown to the client</p>
                    </div>
                    <div class="card-body">
                        <?php foreach ($rows as $label => $html) : ?>
                            <div class="row mb-3">
                                <div class="col-sm-4 text-sm-end"><?= esc($label) ?></div>
                                <div class="col-sm-8"><?= $html ?></div>
                            </div>
                        <?php endforeach ?>
                        <hr>
                        <div class="row mb-3">
                            <label class="col-sm-4 text-sm-end" for="supportStatus">Status</label>
                            <div class="col-sm-8">
                                <select class="form-select form-select-sm" id="supportStatus" data-field="status" data-action="status">
                                    <?php foreach (S::STATUSES as $code => $option) : ?>
                                        <option value="<?= esc($code, 'attr') ?>"<?= $code === $status ? ' selected' : '' ?>><?= esc($option['label']) ?></option>
                                    <?php endforeach ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <label class="col-sm-4 text-sm-end" for="supportPriority">Priority</label>
                            <div class="col-sm-8">
                                <select class="form-select form-select-sm" id="supportPriority" data-field="priority" data-action="priority">
                                    <?php foreach (S::PRIORITIES as $code => $option) : ?>
                                        <option value="<?= esc($code, 'attr') ?>"<?= $code === ($t['priority'] ?? '') ? ' selected' : '' ?>><?= esc($option['label']) ?></option>
                                    <?php endforeach ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <label class="col-sm-4 text-sm-end" for="supportAssignee">Assignee</label>
                            <div class="col-sm-8">
                                <select class="form-select form-select-sm" id="supportAssignee" data-field="assignee_public_id" data-action="assign">
                                    <option value="">Nobody</option>
                                    <?php foreach ($assignees as $staff) : ?>
                                        <option value="<?= esc((string) $staff['public_id'], 'attr') ?>"<?= ($staff['public_id'] ?? '') === ($t['assigned_to_public_id'] ?? null) ? ' selected' : '' ?>>
                                            <?= esc((string) $staff['full_name']) ?> (<?= esc((string) $staff['department_code']) ?>)</option>
                                    <?php endforeach ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <label class="col-sm-4 text-sm-end" for="supportTeam">Team</label>
                            <div class="col-sm-8">
                                <select class="form-select form-select-sm" id="supportTeam" data-field="department_code" data-action="transfer">
                                    <?php if (($t['department_code'] ?? null) === null) : ?>
                                        <option value="" selected>By category: <?= esc(implode(', ', (array) ($t['departments'] ?? []))) ?></option>
                                    <?php endif; ?>
                                    <?php foreach ($departments as $code) : ?>
                                        <option value="<?= esc((string) $code, 'attr') ?>"<?= $code === ($t['department_code'] ?? null) ? ' selected' : '' ?>>
                                            <?= esc(S::DEPARTMENTS[$code] ?? (string) $code) ?></option>
                                    <?php endforeach ?>
                                </select>
                                <div class="form-text">Moving it clears an assignee who is not in that team</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <script>
    (function () {
      'use strict';
      var base = <?= json_encode(base_url('admin/support/'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;
      var list = <?= json_encode(base_url('admin/support'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;
      var csrf = { name: <?= json_encode(csrf_token(), JSON_HEX_TAG) ?>, hash: <?= json_encode(csrf_hash(), JSON_HEX_TAG) ?> };
      var ticket = document.querySelector('[data-ticket]').getAttribute('data-ticket');

      function notify(type, message) {
        if (window.toastr) { window.toastr[type](message); } else { window.alert(message); }
      }

      /** Post the action's fields; reload, or go back to the queue when the ticket left what this staff member sees */
      async function act(action, fields, controls) {
        var body = new FormData();
        body.append('public_id', ticket);
        Object.keys(fields).forEach(function (name) { body.append(name, fields[name]); });
        body.append(csrf.name, csrf.hash);
        controls.forEach(function (c) { c.disabled = true; });
        try {
          var response = await fetch(base + action, { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
          var data = await response.json();
          if (data.csrf_hash) { csrf.hash = data.csrf_hash; }
          if (response.ok && data.success) {
            notify('success', data.message);
            setTimeout(function () { if (data.moved) { window.location.href = list; } else { window.location.reload(); } }, 600);
            return null;
          }
          notify('error', data.message || 'Could not save. Please try again.');
          controls.forEach(function (c) { c.disabled = false; });
          return data.errors || {};
        } catch (e) {
          notify('error', 'Could not save. Please try again.');
          controls.forEach(function (c) { c.disabled = false; });
          return {};
        }
      }

      document.querySelectorAll('form[data-action]').forEach(function (form) {
        form.addEventListener('submit', async function (e) {
          e.preventDefault();
          var text = form.elements.message;
          var feedback = form.querySelector('[data-error-for="message"]');
          text.classList.remove('is-invalid');
          if (!text.value.trim()) { text.classList.add('is-invalid'); text.focus(); return; }
          var fields = { message: text.value };
          if (form.elements.status) { fields.status = form.elements.status.value; }
          var errors = await act(form.getAttribute('data-action'), fields, Array.from(form.querySelectorAll('button, select, textarea')));
          if (errors && errors.message) { text.classList.add('is-invalid'); feedback.textContent = errors.message; }
        });
      });

      document.querySelectorAll('select[data-action]').forEach(function (select) {
        var saved = select.value;
        select.addEventListener('change', async function () {
          if (select.getAttribute('data-action') === 'transfer' && select.value === '') { select.value = saved; return; }
          var fields = {};
          fields[select.getAttribute('data-field')] = select.value;
          var errors = await act(select.getAttribute('data-action'), fields, [select]);
          if (errors !== null) { select.value = saved; }
        });
      });
    })();
    </script>
<?= $this->endSection() ?>
