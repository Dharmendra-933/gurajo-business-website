<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
$me = require_admin();

$perms = admin_permissions();

function strong_password(string $pw): bool
{
    return strlen($pw) >= 12 && strlen($pw) <= 256 && preg_match('/[A-Za-z]/', $pw) && preg_match('/\d/', $pw);
}

/** Ticked permission boxes from the form, limited to known keys. */
function posted_permissions(array $known): array
{
    $raw = $_POST['perms'] ?? [];
    return array_values(array_intersect(is_array($raw) ? array_map('strval', $raw) : [], array_keys($known)));
}

function active_admin_count(): int
{
    return (int)db_value("SELECT COUNT(*) FROM admins WHERE role = 'admin' AND is_active = 1");
}

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'add') {
        $name = post_str('name', 120);
        $email = strtolower(post_str('email', 190));
        $role = post_str('role', 10) === 'admin' ? 'admin' : 'staff';
        $pw = (string)($_POST['password'] ?? '');
        $chosen = posted_permissions($perms);
        if (mb_strlen($name) < 2 || !valid_email($email)) {
            flash('error', 'Enter a name and a valid e-mail.');
        } elseif (!strong_password($pw)) {
            flash('error', 'Password must be at least 12 characters with letters and numbers.');
        } elseif ($role === 'staff' && !$chosen) {
            flash('error', 'Tick at least one area this staff member can manage.');
        } elseif (db_value('SELECT 1 FROM admins WHERE email = ?', [$email])) {
            flash('error', 'There is already an admin-panel login with that e-mail.');
        } else {
            db_exec('INSERT INTO admins (name, email, password_hash, role, permissions) VALUES (?, ?, ?, ?, ?)',
                [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $role === 'staff' ? json_encode($chosen) : null]);
            flash('success', $name . ' can now sign in at /admin/login.php. Share the password with them privately.');
        }
    } elseif ($action === 'permissions' && $id && $id !== (int)$me['id']) {
        $target = db_one('SELECT role, is_active FROM admins WHERE id = ?', [$id]);
        $role = post_str('role', 10) === 'admin' ? 'admin' : 'staff';
        $chosen = posted_permissions($perms);
        if (!$target) {
            flash('error', 'Login not found.');
        } elseif ($target['role'] === 'admin' && $role === 'staff' && (int)$target['is_active'] === 1 && active_admin_count() <= 1) {
            flash('error', 'You can’t change the last admin to staff.');
        } elseif ($role === 'staff' && !$chosen) {
            flash('error', 'Tick at least one area, or switch off their access instead.');
        } else {
            db_exec('UPDATE admins SET role = ?, permissions = ? WHERE id = ?', [$role, $role === 'staff' ? json_encode($chosen) : null, $id]);
            flash('success', 'Permissions updated. They apply the next time that person opens a page.');
        }
    } elseif ($action === 'reset' && $id) {
        $pw = (string)($_POST['password'] ?? '');
        if (!strong_password($pw)) {
            flash('error', 'Password must be at least 12 characters with letters and numbers.');
        } else {
            db_exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
            flash('success', 'Password reset. Share the new password privately.');
        }
    } elseif ($action === 'toggle' && $id && $id !== (int)$me['id']) {
        $target = db_one('SELECT role, is_active FROM admins WHERE id = ?', [$id]);
        if ($target && $target['role'] === 'admin' && (int)$target['is_active'] === 1 && active_admin_count() <= 1) {
            flash('error', 'You can’t switch off the last admin.');
        } else {
            db_exec('UPDATE admins SET is_active = 1 - is_active WHERE id = ?', [$id]);
            flash('success', 'Access updated.');
        }
    } elseif ($action === 'delete' && $id && $id !== (int)$me['id']) {
        $target = db_one('SELECT role FROM admins WHERE id = ?', [$id]);
        if ($target && $target['role'] === 'admin' && (int)db_value("SELECT COUNT(*) FROM admins WHERE role = 'admin'") <= 1) {
            flash('error', 'You can’t delete the last admin.');
        } else {
            db_exec('DELETE FROM admins WHERE id = ?', [$id]);
            flash('success', 'Login deleted.');
        }
    }
    redirect('admin/staff.php');
}

$team = db_all('SELECT id, name, email, role, permissions, is_active, last_login_at FROM admins ORDER BY role, name');
admin_header('Team');

/** Checkbox list of permissions. */
$permBoxes = function (array $checked, string $idPrefix) use ($perms): string {
    $h = '<div class="perm-boxes">';
    foreach ($perms as $key => [$label, $desc]) {
        $id = $idPrefix . '-' . $key;
        $h .= '<label class="perm-box" for="' . e($id) . '"><input type="checkbox" id="' . e($id) . '" name="perms[]" value="' . e($key) . '"'
            . (in_array($key, $checked, true) ? ' checked' : '') . '><span><strong>' . e($label) . '</strong><small>' . e($desc) . '</small></span></label>';
    }
    return $h . '</div>';
};
?>
<div class="admin-cols">
  <section class="card">
    <h2>Admin-panel logins</h2>
    <div class="table-scroll menu-safe"><table class="data-table">
      <thead><tr><th>Name</th><th>Role &amp; access</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($team as $t): $isMe = (int)$t['id'] === (int)$me['id']; $has = admin_permission_list($t); ?>
        <tr>
          <td><?= e($t['name']) ?><?= $isMe ? ' <small class="muted">(you)</small>' : '' ?><br><small class="muted"><?= e($t['email']) ?></small></td>
          <td>
            <?php if ($t['role'] === 'admin'): ?>
              <span class="status status-confirmed">Admin</span> <small class="muted">Full access</small>
            <?php else: ?>
              <span class="status status-shipped">Staff</span>
              <div class="perm-tags"><?php foreach ($has as $k): ?><span><?= e($perms[$k][0]) ?></span><?php endforeach; ?><?php if (!$has): ?><small class="muted">No access</small><?php endif; ?></div>
            <?php endif; ?>
          </td>
          <td><small><?= $t['last_login_at'] ? e(fmt_date((string)$t['last_login_at'])) : 'Never' ?></small></td>
          <td><?= (int)$t['is_active'] ? '<span class="status status-delivered">Active</span>' : '<span class="status status-cancelled">Off</span>' ?></td>
          <td>
            <?php if (!$isMe): ?>
            <details class="row-menu">
              <summary class="btn btn-ghost btn-sm">Manage</summary>
              <div class="row-menu-body row-menu-wide">
                <form method="post" action="<?= e(url('admin/staff.php')) ?>">
                  <?= csrf_field() ?><input type="hidden" name="action" value="permissions"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                  <p class="menu-title">Role &amp; permissions</p>
                  <select name="role" aria-label="Role for <?= e($t['name']) ?>" data-role-select>
                    <option value="staff"<?= $t['role'] === 'staff' ? ' selected' : '' ?>>Staff — only ticked areas</option>
                    <option value="admin"<?= $t['role'] === 'admin' ? ' selected' : '' ?>>Admin — full access</option>
                  </select>
                  <div data-perm-wrap<?= $t['role'] === 'admin' ? ' hidden' : '' ?>><?= $permBoxes($has, 'p' . (int)$t['id']) ?></div>
                  <button class="btn btn-primary btn-sm btn-block" type="submit">Save permissions</button>
                </form>
                <form method="post" action="<?= e(url('admin/staff.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                  <p class="menu-title">Password</p>
                  <input type="password" name="password" placeholder="New password (12+)" minlength="12" required autocomplete="new-password" aria-label="New password for <?= e($t['name']) ?>">
                  <button class="btn btn-ghost btn-sm btn-block" type="submit">Reset password</button></form>
                <form method="post" action="<?= e(url('admin/staff.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-ghost btn-sm btn-block" type="submit"><?= (int)$t['is_active'] ? 'Switch off access' : 'Switch on access' ?></button></form>
                <form method="post" action="<?= e(url('admin/staff.php')) ?>" data-confirm="Delete the admin-panel login for <?= e($t['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-ghost btn-sm btn-block danger-text" type="submit">Delete login</button></form>
              </div>
            </details>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <section>
    <form class="card" method="post" action="<?= e(url('admin/staff.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <h2>Add a team member</h2>
      <p class="muted">Creates a login for the admin panel only — separate from any customer account.</p>
      <div class="field"><label for="s-name">Name</label><input id="s-name" name="name" required maxlength="120" autocomplete="off"></div>
      <div class="field"><label for="s-email">E-mail</label><input id="s-email" type="email" name="email" required maxlength="190" autocomplete="off"></div>
      <div class="field"><label for="s-pw">Temporary password</label><input id="s-pw" type="password" name="password" required minlength="12" autocomplete="new-password" placeholder="12+ characters, letters and numbers"></div>
      <div class="field"><label for="s-role">Role</label>
        <select id="s-role" name="role" data-role-select>
          <option value="staff">Staff — only the areas ticked below</option>
          <option value="admin">Admin — full access, including Team</option>
        </select>
      </div>
      <div data-perm-wrap>
        <p class="field-label">What can they manage?</p>
        <?= $permBoxes(['orders'], 'new') ?>
      </div>
      <button class="btn btn-primary btn-block" type="submit">Create login</button>
    </form>
    <p class="fine">Only admins can open Team and change logins. The Dashboard shows each person only the figures for the areas they can manage.</p>
  </section>
</div>
<?php admin_footer(); ?>
