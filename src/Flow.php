<?php
declare(strict_types=1);

final class Flow
{
    public function __construct(public Db $db) {}

    public function maintain(): void
    {
        $tbo = (int) ($this->db->one("SELECT value FROM settings WHERE key_name = 'tbo_hours'")['value'] ?? 48);
        $h48 = (int) ($this->db->one("SELECT value FROM settings WHERE key_name = 'hours_48'")['value'] ?? 48);
        $h72 = (int) ($this->db->one("SELECT value FROM settings WHERE key_name = 'hours_72'")['value'] ?? 72);
        foreach ($this->db->all("SELECT * FROM cases WHERE phase <> 'closed'") as $row) {
            $elapsed = (time() - strtotime((string) $row['last_activity_at'])) / 3600;
            $decision = Rules::nextEscalation([
                'route' => $row['route'],
                'phase' => $row['phase'],
                'elapsed' => $elapsed,
                'tbo' => $tbo,
                'h48' => $h48,
                'h72' => $h72,
                'flags' => ['tbo' => (bool) $row['escalated_tbo'], 'h48' => (bool) $row['escalated_48'], 'h72' => (bool) $row['escalated_72']],
            ]);
            if (!$decision['newly']) continue;
            $this->db->exec(
                'UPDATE cases SET escalated_tbo = ?, escalated_48 = ?, escalated_72 = ?, followup_active = ?, updated_at = ? WHERE id = ?',
                [
                    $decision['flags']['tbo'] ? 1 : 0,
                    $decision['flags']['h48'] ? 1 : 0,
                    $decision['flags']['h72'] ? 1 : 0,
                    ($decision['followup'] || $row['followup_active']) ? 1 : 0,
                    $this->now(),
                    $row['id'],
                ]
            );
        }
    }

    private function closeAt(): string
    {
        $row = $this->db->one("SELECT value FROM settings WHERE key_name = 'shop_close'");
        return is_array($row) ? (string) ($row['value'] ?? '19:05') : '19:05';
    }

    public function login(string $locationId, string $userId, string $password): array
    {
        $user = $this->db->one('SELECT * FROM users WHERE id = ? AND status = ?', [$userId, 'active']);
        if (!$user || !password_verify($password, $user['password_hash'])) return ['ok' => false, 'error' => 'The location, name or password is wrong.'];
        if (Rules::shopClosed($user['role'], null, $this->closeAt())) return ['ok' => false, 'error' => Rules::SHOP_CLOSED];
        $location = $this->db->one('SELECT * FROM locations WHERE id = ? AND active = 1', [$locationId]);
        if (!$location) return ['ok' => false, 'error' => 'Choose a location.'];
        $token = bin2hex(random_bytes(24));
        $this->db->exec('INSERT INTO sessions (token, user_id, location_id, created_at) VALUES (?, ?, ?, ?)', [$token, $user['id'], $location['id'], $this->now()]);
        return ['ok' => true, 'token' => $token];
    }

    public function session(string $token): ?array
    {
        $row = $this->db->one(
            'SELECT s.token, s.location_id AS session_location, u.*, l.name AS session_location_name
             FROM sessions s JOIN users u ON u.id = s.user_id JOIN locations l ON l.id = s.location_id
             WHERE s.token = ? AND u.status = ?',
            [$token, 'active']
        );
        if (!$row) return null;
        if (Rules::shopClosed($row['role'], null, $this->closeAt())) {
            $this->db->exec('DELETE FROM sessions WHERE token = ?', [$token]);
            return null;
        }
        return $row;
    }

    public function createCase(array $user, array $input, ?array $file): array
    {
        $route = ($input['route'] ?? '') === 'internal' ? 'internal' : 'tbo';
        if ($route === 'internal' && $user['role'] === 'backoffice') return ['ok' => false, 'error' => 'Backoffice does not hand a Service Case to Backoffice.'];
        $name = trim((string) ($input['customer_name'] ?? ''));
        $number = trim((string) ($input['customer_number'] ?? ''));
        $phone = Rules::parseContact((string) ($input['phone'] ?? ''));
        if (!$phone['ok']) return $phone;
        $email = Rules::parseEmail((string) ($input['email'] ?? ''));
        if (!$email['ok']) return $email;
        if (strlen($name) < 2) return ['ok' => false, 'error' => 'Enter the customer name.'];
        if (!preg_match('/^\d{6,12}$/', $number)) return ['ok' => false, 'error' => 'Enter the customer number.'];
        $service = null;
        $categoryId = null;
        $categoryName = null;
        $reasonId = null;
        $reasonName = null;
        if ($route === 'tbo') {
            $parsed = Rules::parseServiceCase((string) ($input['service_case'] ?? ''));
            if (!$parsed['ok']) return $parsed;
            $service = $parsed['value'];
            if ($this->db->one('SELECT id FROM cases WHERE service_case_number = ? OR internal_ref = ?', [$service, $service])) {
                return ['ok' => false, 'error' => 'This Service Case number already exists.'];
            }
            $department = trim((string) ($input['department'] ?? ''));
            $known = $this->db->one('SELECT name FROM departments WHERE active = 1 AND lower(name) = lower(?)', [$department]);
            if (!$known) return ['ok' => false, 'error' => 'Choose a department.'];
            $department = (string) $known['name'];
            $built = Tbo::build(is_array($input['tbo'] ?? null) ? $input['tbo'] : [], (string) $user['first_name'], (string) $user['session_location_name'], $phone['value']);
            if (!$built['ok']) return $built;
            $categoryName = null;
        } else {
            $category = $this->db->one('SELECT * FROM categories WHERE id = ? AND active = 1', [$input['category_id'] ?? '']);
            $reason = $this->db->one('SELECT * FROM reasons WHERE id = ? AND active = 1', [$input['reason_id'] ?? '']);
            if (!$category || !$reason) return ['ok' => false, 'error' => 'Choose a category and a handover reason.'];
            $built = $this->description($category['name'], $input, $file);
            if (!$built['ok']) return $built;
            $categoryId = $category['id'];
            $categoryName = $category['name'];
            $reasonId = $reason['id'];
            $reasonName = $reason['name'];
        }
        $id = bin2hex(random_bytes(8));
        $ref = $service ?? ('B' . str_pad((string) (count($this->db->all('SELECT id FROM cases')) + 1), 8, '0', STR_PAD_LEFT));
        $location = $this->db->one('SELECT * FROM locations WHERE id = ?', [$user['session_location']]);
        $now = $this->now();
        $department = $department ?? null;
        $this->db->exec(
            'INSERT INTO cases (
              id, internal_ref, service_case_number, route, phase, customer_name, customer_number, phone, email, description,
              category_id, category_name, reason_id, reason_name, department, origin_user_id, origin_user_name, origin_location_id, origin_location_name,
              overname_name, overname_path, created_at, updated_at, last_activity_at
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $id, $ref, $service, $route, 'waiting', $name, $number, $phone['value'], $email['value'], $built['value'],
                $categoryId, $categoryName, $reasonId, $reasonName, $department, $user['id'], $user['display_name'],
                $location['id'], $location['name'], $built['fileName'] ?? null, $built['filePath'] ?? null, $now, $now, $now,
            ]
        );
        $this->event($id, $user['display_name'], $route === 'tbo' ? 'Handover to ' . $department . ' registered.' : 'Service Case registered.');
        $this->audit($user, 'case_created', $ref, $route);
        return ['ok' => true, 'id' => $id];
    }

    public function resolve(array $user, string $id, array $input = []): array
    {
        $row = $this->visible($user, $id);
        if (!$row) return ['ok' => false, 'error' => 'Service Case not found.'];
        $now = $this->now();
        if ($row['route'] === 'tbo') {
            if ($row['phase'] !== 'waiting') return ['ok' => false, 'error' => 'Only a Service Case that is Waiting for TBO can be set to Resolved.'];
            $outcome = (string) ($input['outcome'] ?? '');
            if (!in_array($outcome, ['just', 'unjust', 'unqualified'], true)) return ['ok' => false, 'error' => 'Choose Just, Unjust or Unqualified.'];
            $reason = trim((string) ($input['outcome_reason'] ?? ''));
            $steps = trim((string) ($input['outcome_steps'] ?? ''));
            $linked = trim((string) ($input['linked_service'] ?? ''));
            $linkedDepartment = trim((string) ($input['linked_department'] ?? ''));
            if ($outcome !== 'just') {
                if (strlen($reason) < 10 || strlen($steps) < 10) return ['ok' => false, 'error' => 'Enter the reason and the steps taken.'];
                $this->db->exec(
                    "UPDATE cases SET phase = 'closed', closed_at = ?, closed_by_name = ?, closed_by_kind = ?, tbo_outcome = ?, tbo_outcome_reason = ?, tbo_outcome_steps = ?, linked_service_case = ?, linked_department = ?, updated_at = ?, last_activity_at = ? WHERE id = ? AND phase = 'waiting'",
                    [$now, $user['display_name'], $user['role'] === 'backoffice' ? 'backoffice' : 'employee', $outcome, $reason, $steps, $linked !== '' ? $linked : null, $linkedDepartment !== '' ? $linkedDepartment : null, $now, $now, $id]
                );
                $label = $outcome === 'unjust' ? 'Unjust' : 'Unqualified';
                $this->event($id, $user['display_name'], "Closed. Resolution: $label. Reason: $reason Steps: $steps");
                return ['ok' => true];
            }
            $this->db->exec(
                "UPDATE cases SET phase = 'resolved', tbo_outcome = 'just', updated_at = ?, last_activity_at = ? WHERE id = ? AND phase = 'waiting'",
                [$now, $now, $id]
            );
            $this->event($id, $user['display_name'], 'Set to Resolved. Resolution: Just.');
            return ['ok' => true];
        }
        if ($user['role'] !== 'backoffice' && !in_array($user['role'], ['manager', 'admin', 'superuser'], true)) {
            return ['ok' => false, 'error' => 'Only Backoffice can set this Service Case to Resolved.'];
        }
        if ($row['phase'] !== 'waiting') return ['ok' => false, 'error' => 'Only an internal Service Case that is Waiting for Backoffice can be set to Resolved.'];
        $this->db->exec("UPDATE cases SET phase = 'resolved', updated_at = ?, last_activity_at = ? WHERE id = ? AND phase = 'waiting'", [$now, $now, $id]);
        $this->event($id, $user['display_name'], 'Set to Resolved.');
        return ['ok' => true];
    }

    public function contact(array $user, string $id, string $action, string $comment, bool $close, string $reason): array
    {
        $row = $this->visible($user, $id);
        if (!$row) return ['ok' => false, 'error' => 'Service Case not found.'];
        $state = $this->state($row);
        $next = Rules::applyContact($state, $action, $comment);
        if (!$next['ok']) return $next;
        $saved = $next['value'];
        $follow = in_array($action, ['first', 'voicemail'], true) ? $user['display_name'] : $row['followup_by_name'];
        $now = $this->now();
        $this->db->exec(
            'UPDATE cases SET phase = ?, contact_step = ?, last_contact_kind = ?, close_ready = ?, followup_by_name = ?, updated_at = ?, last_activity_at = ? WHERE id = ?',
            [$saved['phase'], $saved['step'], $saved['lastKind'], $saved['closeReady'] ? 1 : 0, $follow, $now, $now, $id]
        );
        $labels = ['contacted' => 'Customer contacted', 'voicemail' => 'Voicemail left', 'first' => '1st contact', 'second' => '2nd contact', 'third' => '3rd contact'];
        $this->db->exec(
            'INSERT INTO contact_logs (id, case_id, attempt_label, comment, user_name, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [bin2hex(random_bytes(8)), $id, $labels[$action] ?? $action, trim($comment) ?: null, $user['display_name'], $now]
        );
        $this->event($id, $user['display_name'], ($labels[$action] ?? $action) . ' recorded.');
        if ($close) return $this->finishClose($user, $id, $saved, $reason);
        return ['ok' => true];
    }

    public function close(array $user, string $id, string $reason): array
    {
        $row = $this->visible($user, $id);
        if (!$row) return ['ok' => false, 'error' => 'Service Case not found.'];
        $state = $this->state($row);
        $gate = Rules::canClose($state);
        if (!$gate['ok']) return $gate;
        return $this->finishClose($user, $id, $state, $reason);
    }

    private function finishClose(array $user, string $id, array $state, string $reason): array
    {
        $row = $this->db->one('SELECT * FROM cases WHERE id = ?', [$id]);
        $why = null;
        if (($state['lastKind'] ?? '') !== 'contacted') {
            $parsed = Rules::unreachedReason($reason);
            if (!$parsed['ok']) return $parsed;
            $why = $parsed['value'];
        }
        $blocked = $this->otherLocationBlock($user, (string) $row['origin_location_id']);
        if ($blocked) return ['ok' => false, 'error' => $blocked];
        $kind = $user['role'] === 'backoffice' ? 'backoffice' : 'employee';
        $label = Rules::phaseLabel(['phase' => 'closed', 'route' => $row['route'], 'closed_by_kind' => $kind, 'closed_by_name' => $user['display_name']]);
        $now = $this->now();
        $this->db->exec(
            "UPDATE cases SET phase = 'closed', closed_at = ?, closed_by_name = ?, closed_by_kind = ?, updated_at = ? WHERE id = ?",
            [$now, $user['display_name'], $kind, $now, $id]
        );
        $this->event($id, $user['display_name'], $why ? "$label. $why" : $label);
        $this->audit($user, 'case_closed', $row['internal_ref'], $why ?? $label);
        return ['ok' => true];
    }

    public function otherLocationBlock(array $user, string $originLocationId): ?string
    {
        if ($user['role'] !== 'employee' || $originLocationId === $user['session_location']) return null;
        $rows = $this->db->all(
            "SELECT c.id, (SELECT COUNT(*) FROM contact_logs cl WHERE cl.case_id = c.id) AS attempts
             FROM cases c WHERE c.origin_user_id = ? AND c.origin_location_id = ? AND c.phase = 'resolved'",
            [$user['id'], $user['session_location']]
        );
        $attempts = array_map(fn ($row) => (int) $row['attempts'], $rows);
        return Rules::followupBlocks($attempts) ? Rules::UNHANDLED : null;
    }

    public function counts(array $user): array
    {
        return [
            'work' => count($this->basket($user, 'work')),
            'urgent' => count($this->basket($user, 'urgent')),
            'closed' => count($this->basket($user, 'closed')),
        ];
    }

    public function basket(array $user, string $name): array
    {
        $queue = in_array($user['role'], ['backoffice', 'admin', 'superuser'], true);
        $where = "phase <> 'closed'";
        $args = [];
        if ($name === 'work') {
            $extra = $queue ? " OR (route = 'internal' AND escalated_48 = 1) OR (route = 'tbo' AND phase = 'waiting' AND escalated_tbo = 1)" : '';
            $where = "phase <> 'closed' AND (origin_user_id = ?$extra)";
            $args = [$user['id']];
        } elseif ($name === 'urgent') {
            $extra = $queue ? " OR (route = 'internal' AND phase = 'waiting') OR (route = 'internal' AND escalated_72 = 1)" : '';
            $where = "phase <> 'closed' AND ((origin_user_id = ? AND followup_active = 1)$extra)";
            $args = [$user['id']];
        } elseif ($name === 'closed') {
            $where = $this->canViewAll($user) ? "phase = 'closed'" : "phase = 'closed' AND origin_user_id = ?";
            $args = $this->canViewAll($user) ? [] : [$user['id']];
        } elseif ($name === 'all') {
            if (!$this->canViewAll($user)) return [];
            $where = '1 = 1';
        }
        return $this->db->all("SELECT * FROM cases WHERE $where ORDER BY last_activity_at ASC", $args);
    }

    public function visible(array $user, string $id): ?array
    {
        $row = $this->db->one('SELECT * FROM cases WHERE id = ?', [$id]);
        if (!$row) return null;
        if ($this->canViewAll($user) || $row['origin_user_id'] === $user['id']) return $row;
        if (in_array($user['role'], ['backoffice', 'admin', 'superuser'], true) && $row['route'] === 'internal') return $row;
        if (in_array($user['role'], ['backoffice', 'admin', 'superuser'], true) && $row['route'] === 'tbo' && $row['escalated_tbo']) return $row;
        return null;
    }

    private function canViewAll(array $user): bool
    {
        return in_array($user['role'], ['backoffice', 'manager', 'admin', 'superuser'], true);
    }

    private function description(string $category, array $input, ?array $file): array
    {
        $key = mb_strtolower(trim($category));
        $internal = ($input['route'] ?? '') === 'internal';
        if ($internal && $key === 'verhuis') return Rules::buildMove($input);
        if ($internal && ($key === 'deactivatie' || $key === 'inboeken nieuwe producten')) {
            $sites = json_decode((string) ($input['sites_json'] ?? ''), true);
            if (!is_array($sites)) return ['ok' => false, 'error' => 'Add at least one address.'];
            return Catalog::build($sites, $key === 'deactivatie' ? 'stop' : 'book');
        }
        if ($internal && ($key === 'domiciliëring' || $key === 'domiciliering')) {
            $account = Rules::parseBelgianAccount((string) ($input['account'] ?? ''));
            if (!$account['ok']) return $account;
            $note = trim((string) ($input['description'] ?? ''));
            return ['ok' => true, 'value' => "Rekeningnummer: {$account['value']}" . ($note !== '' ? "\n$note" : '')];
        }
        if ($internal && $key === 'overname') {
            $scope = ['all' => 'Alle diensten overnemen', 'fixed' => 'Enkel vaste diensten overnemen', 'mobile' => 'Enkel mobiele diensten overnemen'][$input['takeover'] ?? ''] ?? null;
            if (!$scope) return ['ok' => false, 'error' => 'Choose which services are taken over.'];
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'Upload the Change Ownership documents.'];
            $dir = dirname(__DIR__) . '/storage/docs';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $safe = preg_replace('/[^a-zA-Z0-9._-]/', '', basename((string) $file['name'])) ?: 'document';
            $path = $dir . '/' . bin2hex(random_bytes(6)) . '-' . $safe;
            if (!move_uploaded_file($file['tmp_name'], $path)) return ['ok' => false, 'error' => 'The document could not be saved.'];
            return ['ok' => true, 'value' => $scope, 'fileName' => $safe, 'filePath' => $path];
        }
        $text = trim((string) ($input['description'] ?? ''));
        if (strlen($text) < 10) return ['ok' => false, 'error' => 'Describe the Service Case in at least 10 characters.'];
        return ['ok' => true, 'value' => $text];
    }

    private function state(array $row): array
    {
        return [
            'route' => $row['route'],
            'phase' => $row['phase'],
            'step' => (int) $row['contact_step'],
            'lastKind' => $row['last_contact_kind'] ?: null,
            'closeReady' => (bool) $row['close_ready'],
        ];
    }

    private function event(string $id, string $actor, string $detail): void
    {
        $this->db->exec('INSERT INTO case_events (id, case_id, actor_name, detail, created_at) VALUES (?, ?, ?, ?, ?)', [bin2hex(random_bytes(8)), $id, $actor, $detail, $this->now()]);
    }

    private function audit(array $user, string $action, string $ref, string $detail): void
    {
        $this->db->exec('INSERT INTO audit_log (id, actor_name, action, ref, detail, created_at) VALUES (?, ?, ?, ?, ?, ?)', [bin2hex(random_bytes(8)), $user['display_name'], $action, $ref, $detail, $this->now()]);
    }

    public function search(array $user, string $query): array
    {
        $q = '%' . str_replace(['%', '_'], '', trim($query)) . '%';
        $scope = $this->canViewAll($user) ? '' : ' AND origin_user_id = ?';
        $args = $this->canViewAll($user) ? [$q, $q, $q, $q] : [$q, $q, $q, $q, $user['id']];
        return $this->db->all(
            "SELECT * FROM cases WHERE (customer_name LIKE ? OR customer_number LIKE ? OR internal_ref LIKE ? OR IFNULL(service_case_number, '') LIKE ?)$scope ORDER BY last_activity_at DESC LIMIT 50",
            $args
        );
    }

    public function report(array $filters): array
    {
        $where = ['1 = 1'];
        $args = [];
        foreach (['origin_user_id' => 'user_id', 'origin_location_id' => 'location_id', 'route' => 'route', 'phase' => 'phase', 'category_id' => 'category_id', 'reason_id' => 'reason_id'] as $column => $key) {
            if (($filters[$key] ?? '') !== '') { $where[] = "$column = ?"; $args[] = $filters[$key]; }
        }
        if (($filters['from'] ?? '') !== '') { $where[] = 'created_at >= ?'; $args[] = $filters['from'] . ' 00:00:00'; }
        if (($filters['to'] ?? '') !== '') { $where[] = 'created_at <= ?'; $args[] = $filters['to'] . ' 23:59:59'; }
        if (($filters['outcome'] ?? '') !== '') { $where[] = 'tbo_outcome = ?'; $args[] = $filters['outcome']; }
        $sql = implode(' AND ', $where);
        return $this->db->all("SELECT * FROM cases WHERE $sql ORDER BY created_at DESC LIMIT 200", $args);
    }

    public function saveUser(array $actor, array $input): array
    {
        if (!in_array($actor['role'], ['admin', 'superuser'], true)) return ['ok' => false, 'error' => 'You cannot create a user.'];
        $first = trim((string) ($input['first_name'] ?? ''));
        $last = trim((string) ($input['last_name'] ?? ''));
        $role = (string) ($input['role'] ?? 'employee');
        if (!in_array($role, ['employee', 'backoffice', 'manager', 'admin'], true)) return ['ok' => false, 'error' => 'Choose a role.'];
        if ($role === 'admin' && $actor['role'] !== 'superuser') return ['ok' => false, 'error' => 'Only a superuser can create an admin.'];
        if (strlen($first) < 2 || strlen($last) < 2) return ['ok' => false, 'error' => 'Enter the first and last name.'];
        $password = (string) ($input['password'] ?? '');
        $error = Rules::passwordError($password, $actor['role'] === 'superuser');
        if ($error) return ['ok' => false, 'error' => $error];
        $location = $this->db->one('SELECT * FROM locations WHERE id = ? AND active = 1', [$input['location_id'] ?? '']);
        if (!$location) return ['ok' => false, 'error' => 'Choose a location.'];
        $id = bin2hex(random_bytes(8));
        $this->db->exec(
            'INSERT INTO users (id, first_name, last_name, display_name, role, password_hash, password_reveal, location_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $first, $last, "$first $last", $role, password_hash($password, PASSWORD_DEFAULT), self::seal($password), $location['id']]
        );
        $this->audit($actor, 'user_created', "$first $last", $role);
        return ['ok' => true];
    }

    public function setUserStatus(array $actor, string $id, string $status): array
    {
        if (!in_array($actor['role'], ['manager', 'admin', 'superuser'], true)) return ['ok' => false, 'error' => 'You cannot change this user.'];
        if (!in_array($status, ['active', 'paused', 'removed'], true)) return ['ok' => false, 'error' => 'Unknown status.'];
        $target = $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$target || $target['role'] === 'superuser') return ['ok' => false, 'error' => 'This user cannot be changed.'];
        if ($status === 'removed') {
            $this->db->exec('DELETE FROM sessions WHERE user_id = ?', [$id]);
            $this->db->exec('DELETE FROM users WHERE id = ? AND role <> ?', [$id, 'superuser']);
            $this->audit($actor, 'user_removed', $target['display_name'], 'deleted');
            return ['ok' => true];
        }
        $this->db->exec('UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
        if ($status !== 'active') $this->db->exec('DELETE FROM sessions WHERE user_id = ?', [$id]);
        $this->audit($actor, 'user_status', $target['display_name'], $status);
        return ['ok' => true];
    }

    public function revealPassword(array $actor, string $id): array
    {
        if (!in_array($actor['role'], ['manager', 'admin', 'superuser'], true)) return ['ok' => false, 'error' => 'You cannot see this password.'];
        $target = $this->db->one('SELECT password_reveal FROM users WHERE id = ?', [$id]);
        if (!$target) return ['ok' => false, 'error' => 'User not found.'];
        return ['ok' => true, 'password' => self::openSeal((string) $target['password_reveal'])];
    }

    public function saveNamed(string $table, string $name): array
    {
        $name = trim($name);
        if (strlen($name) < 2) return ['ok' => false, 'error' => 'Enter a name.'];
        $this->db->exec("INSERT INTO $table (id, name) VALUES (?, ?)", [bin2hex(random_bytes(6)), $name]);
        return ['ok' => true];
    }

    public function changePassword(array $user, string $current, string $next): array
    {
        $row = $this->db->one('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        if (!$row || !password_verify($current, $row['password_hash'])) return ['ok' => false, 'error' => 'The current password is wrong.'];
        $error = Rules::passwordError($next, $user['role'] === 'superuser');
        if ($error) return ['ok' => false, 'error' => $error];
        $this->db->exec('UPDATE users SET password_hash = ?, password_reveal = ? WHERE id = ?', [password_hash($next, PASSWORD_DEFAULT), self::seal($next), $user['id']]);
        return ['ok' => true];
    }

    public function linkService(array $user, string $id, string $raw): array
    {
        if (!in_array($user['role'], ['backoffice', 'manager', 'admin', 'superuser'], true)) return ['ok' => false, 'error' => 'You cannot add the Service Case number.'];
        $row = $this->visible($user, $id);
        if (!$row) return ['ok' => false, 'error' => 'Service Case not found.'];
        $parsed = Rules::parseServiceCase($raw);
        if (!$parsed['ok']) return $parsed;
        $taken = $this->db->one('SELECT id FROM cases WHERE id <> ? AND (service_case_number = ? OR internal_ref = ?)', [$id, $parsed['value'], $parsed['value']]);
        if ($taken) return ['ok' => false, 'error' => 'This Service Case number already exists.'];
        $this->db->exec('UPDATE cases SET service_case_number = ?, updated_at = ? WHERE id = ?', [$parsed['value'], $this->now(), $id]);
        $this->event($id, $user['display_name'], 'Service Case number ' . $parsed['value'] . ' added.');
        return ['ok' => true];
    }

    public function deleteCase(array $user, string $id, string $reason): array
    {
        if (!in_array($user['role'], ['manager', 'admin', 'superuser'], true)) return ['ok' => false, 'error' => 'You cannot delete a Service Case.'];
        $row = $this->visible($user, $id);
        if (!$row) return ['ok' => false, 'error' => 'Service Case not found.'];
        $why = trim($reason);
        if (strlen($why) < 10) return ['ok' => false, 'error' => 'Note why this Service Case is deleted.'];
        $ref = $row['service_case_number'] ?: $row['internal_ref'];
        $this->db->exec('INSERT INTO deleted_cases (id, ref, message, deleted_at) VALUES (?, ?, ?, ?)', [bin2hex(random_bytes(8)), $ref, $why, $this->now()]);
        $this->db->exec('DELETE FROM contact_logs WHERE case_id = ?', [$id]);
        $this->db->exec('DELETE FROM case_events WHERE case_id = ?', [$id]);
        $this->db->exec('DELETE FROM cases WHERE id = ?', [$id]);
        $this->audit($user, 'case_deleted', $ref, $why);
        return ['ok' => true, 'message' => 'This Service Case was removed.'];
    }

    public static function seal(string $plain): string
    {
        $iv = random_bytes(16);
        $raw = openssl_encrypt($plain, 'AES-256-CBC', hash('sha256', 'caseflow-local-reveal', true), OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $raw);
    }

    public static function openSeal(string $stored): string
    {
        $raw = base64_decode($stored, true);
        if ($raw === false || strlen($raw) < 17) return '';
        $plain = openssl_decrypt(substr($raw, 16), 'AES-256-CBC', hash('sha256', 'caseflow-local-reveal', true), OPENSSL_RAW_DATA, substr($raw, 0, 16));
        return $plain === false ? '' : $plain;
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}
