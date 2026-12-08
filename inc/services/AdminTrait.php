<?php
declare(strict_types=1);

trait AdminTrait
{
    public function dashboard(): array
    {
        $statusCounts = [];
        foreach (Db::all($this->pdo, 'SELECT status, COUNT(*) AS n FROM card_out WHERE ' . $this->ownerSql() . ' GROUP BY status') as $row) {
            $statusCounts[$row['status']] = (int) $row['n'];
        }
        $overdueTotal = (int) Db::scalar(
            $this->pdo,
            "SELECT COUNT(*) FROM card_out WHERE status = 'sent' AND remind_at IS NOT NULL AND remind_at < ? AND " . $this->ownerSql(),
            [today()]
        );
        $overdueRows = Db::all(
            $this->pdo,
            "SELECT * FROM card_out WHERE status = 'sent' AND remind_at IS NOT NULL AND remind_at < ? AND " . $this->ownerSql() . " ORDER BY remind_at ASC LIMIT 8",
            [today()]
        );
        $dueSoonRows = Db::all(
            $this->pdo,
            "SELECT * FROM card_out WHERE status = 'sent' AND remind_at IS NOT NULL AND remind_at >= ? AND remind_at <= ? AND " . $this->ownerSql() . " ORDER BY remind_at ASC LIMIT 8",
            [today(), add_days(today(), 7)]
        );
        $year = gmdate('Y');
        $incomingYear = (int) Db::scalar(
            $this->pdo,
            'SELECT COUNT(*) FROM card_in WHERE recv_date >= ? AND recv_date <= ? AND ' . $this->ownerSql(),
            [$year . '-01-01', $year . '-12-31']
        );
        $sentYear = (int) Db::scalar(
            $this->pdo,
            'SELECT COUNT(*) FROM card_out WHERE sent_at >= ? AND sent_at <= ? AND ' . $this->ownerSql(),
            [$year . '-01-01', $year . '-12-31']
        );
        $events = Db::all($this->pdo, 'SELECT * FROM `event` WHERE ' . $this->ownerSql() . ' ORDER BY id DESC LIMIT 10');
        return [
            'today' => today(),
            'counts' => [
                'draft' => $statusCounts['draft'] ?? 0,
                'printed' => $statusCounts['printed'] ?? 0,
                'sent' => $statusCounts['sent'] ?? 0,
                'replied' => $statusCounts['replied'] ?? 0,
                'returned' => $statusCounts['returned'] ?? 0,
                'cancelled' => $statusCounts['cancelled'] ?? 0,
                'overdue' => $overdueTotal,
                'incoming_year' => $incomingYear,
                'sent_year' => $sentYear,
            ],
            'overdue' => $this->decorateOutRows($overdueRows),
            'due_soon' => $this->decorateOutRows($dueSoonRows),
            'recent_out' => $this->decorateOutRows(Db::all($this->pdo, 'SELECT * FROM card_out WHERE ' . $this->ownerSql() . ' ORDER BY id DESC LIMIT 6')),
            'recent_in' => array_map([$this, 'decorateIn'], Db::all($this->pdo, 'SELECT * FROM card_in WHERE ' . $this->ownerSql() . ' ORDER BY id DESC LIMIT 6')),
            'events' => $events,
            'demo' => $this->isDemo(),
            'wavelog_configured' => !$this->isDemo(),
            'public_base' => $this->effectivePublicBase(),
            'is_admin' => Auth::isAdmin($this->pdo),
        ];
    }

    public function clearEvents(): array
    {
        if (!Auth::isAdmin($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只有管理员可以清空动态');
        }
        $count = (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM `event` WHERE ' . $this->ownerSql());
        $this->pdo->prepare('DELETE FROM `event` WHERE ' . $this->ownerSql())->execute();
        return ['cleared' => $count];
    }

    public function postageQuote(array $data): array
    {
        return Postage::quote($this->pdo, $data);
    }

    public function accountsList(): array
    {
        Auth::requireAdmin($this->pdo);
        $rows = Db::all($this->pdo, 'SELECT u.id, u.callsign, u.login_alias, u.name, u.is_admin, u.role, u.created_at, u.last_login_at, u.group_id, u.invite_quota, g.name AS group_name FROM app_user u LEFT JOIN permission_group g ON g.id=u.group_id ORDER BY u.is_admin DESC, u.id ASC');
        return ['items' => $rows];
    }

    public function accountCreate(array $data): array
    {
        Auth::requireAdmin($this->pdo);
        $callsign = norm_callsign(str_field($data, 'callsign'));
        if ($callsign === '' || !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        $password = (string) ($data['password'] ?? '');
        if (strlen($password) < 8) {
            throw new ApiException(400, 'validation_error', '密码至少 8 位');
        }
        if (Db::scalar($this->pdo, 'SELECT 1 FROM app_user WHERE callsign = ?', [$callsign])) {
            throw new ApiException(409, 'already_exists', '该呼号账户已存在');
        }
        if (Db::scalar($this->pdo, 'SELECT 1 FROM app_user WHERE login_alias = ?', [strtolower($callsign)])) {
            throw new ApiException(409, 'already_exists', '该呼号已被其他账户用作登录别名');
        }
        $alias = $this->validLoginAlias((string) ($data['login_alias'] ?? ''), 0);
        $role = $this->accountRole($data);
        $groupId = $this->validGroupId((int) ($data['group_id'] ?? 0));
        $inviteQuota = max(0, min(100, (int) ($data['invite_quota'] ?? 1)));
        $now = now_utc();
        $this->pdo->prepare(
            'INSERT INTO app_user (callsign, login_alias, name, password_hash, is_admin, role, group_id, invite_quota, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $callsign,
            $alias,
            str_field($data, 'name'),
            password_hash($password, PASSWORD_DEFAULT),
            $role === 'admin' ? 1 : 0,
            $role,
            $groupId,
            $inviteQuota,
            $now,
            $now,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event('account.create', '新增账户 ' . $callsign . '，角色 ' . $role, 'app_user', $id);
        return Db::one($this->pdo, 'SELECT id, callsign, login_alias, name, is_admin, role, group_id, created_at, last_login_at FROM app_user WHERE id = ?', [$id]);
    }

    public function accountUpdate(int $id, array $data): array
    {
        Auth::requireAdmin($this->pdo);
        $user = Db::one($this->pdo, 'SELECT * FROM app_user WHERE id = ?', [$id]);
        if (!$user) {
            throw new ApiException(404, 'not_found', '账户不存在');
        }
        $callsign = array_key_exists('callsign', $data) ? norm_callsign(str_field($data, 'callsign')) : (string) $user['callsign'];
        if ($callsign === '' || !valid_callsign($callsign)) {
            throw new ApiException(400, 'validation_error', '呼号格式不正确');
        }
        $dupe = Db::one($this->pdo, 'SELECT id FROM app_user WHERE callsign = ? AND id <> ?', [$callsign, $id]);
        if ($dupe) {
            throw new ApiException(409, 'already_exists', '该呼号账户已存在');
        }
        if (Db::scalar($this->pdo, 'SELECT 1 FROM app_user WHERE id <> ? AND login_alias = ?', [$id, strtolower($callsign)])) {
            throw new ApiException(409, 'already_exists', '该呼号已被其他账户用作登录别名');
        }
        $alias = $this->validLoginAlias((string) ($data['login_alias'] ?? ($user['login_alias'] ?? '')), $id);
        $role = $this->accountRole($data, $user);
        $isAdmin = $role === 'admin';
        if ((string) ($user['role'] ?? ((int) $user['is_admin'] === 1 ? 'admin' : 'operator')) === 'admin' && !$isAdmin) {
            $admins = (int) Db::scalar($this->pdo, "SELECT COUNT(*) FROM app_user WHERE role = 'admin' OR (role = 'operator' AND is_admin = 1)");
            if ($admins <= 1) {
                throw new ApiException(409, 'last_admin', '不能取消最后一个管理员');
            }
        }
        $newPassword = (string) ($data['password'] ?? '');
        if ($newPassword !== '' && strlen($newPassword) < 8) {
            throw new ApiException(400, 'validation_error', '密码至少 8 位');
        }
        $groupId = array_key_exists('group_id', $data) ? $this->validGroupId((int) $data['group_id']) : (int) ($user['group_id'] ?? 0);
        $inviteQuota = array_key_exists('invite_quota', $data) ? max(0, min(100, (int) $data['invite_quota'])) : (int) ($user['invite_quota'] ?? 1);
        $this->pdo->prepare('UPDATE app_user SET callsign = ?, login_alias = ?, name = ?, is_admin = ?, role = ?, group_id = ?, invite_quota = ?, updated_at = ? WHERE id = ?')
            ->execute([$callsign, $alias, array_key_exists('name', $data) ? str_field($data, 'name') : (string) $user['name'], $isAdmin ? 1 : 0, $role, $groupId, $inviteQuota, now_utc(), $id]);
        if ($newPassword !== '') {
            $this->pdo->prepare('UPDATE app_user SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($newPassword, PASSWORD_DEFAULT), now_utc(), $id]);
        }
        $this->event('account.update', '修改账户 ' . $callsign . '，角色 ' . $role, 'app_user', $id);
        return Db::one($this->pdo, 'SELECT id, callsign, login_alias, name, is_admin, role, group_id, created_at, last_login_at FROM app_user WHERE id = ?', [$id]);
    }

    public function accountDelete(int $id): void
    {
        Auth::requireAdmin($this->pdo);
        $current = Auth::user($this->pdo);
        if ($current && (int) $current['id'] === $id) {
            throw new ApiException(409, 'self_delete', '不能删除当前登录账户');
        }
        $user = Db::one($this->pdo, 'SELECT * FROM app_user WHERE id = ?', [$id]);
        if (!$user) {
            throw new ApiException(404, 'not_found', '账户不存在');
        }
        if ((string) ($user['role'] ?? ((int) $user['is_admin'] === 1 ? 'admin' : 'operator')) === 'admin') {
            $admins = (int) Db::scalar($this->pdo, "SELECT COUNT(*) FROM app_user WHERE role = 'admin' OR (role = 'operator' AND is_admin = 1)");
            if ($admins <= 1) {
                throw new ApiException(409, 'last_admin', '不能删除最后一个管理员');
            }
        }
        $this->pdo->prepare('DELETE FROM app_user WHERE id = ?')->execute([$id]);
        $this->event('account.delete', '删除账户 ' . $user['callsign'], 'app_user', $id);
    }

    private function validLoginAlias(string $alias, int $selfId): string
    {
        $alias = norm_login_alias($alias);
        if ($alias === '') {
            return '';
        }
        if (!valid_login_alias($alias)) {
            throw new ApiException(400, 'validation_error', '登录别名需为 3–32 位小写字母、数字、点、下划线或短横线');
        }
        $dupe = Db::one($this->pdo, 'SELECT id FROM app_user WHERE id <> ? AND (callsign = ? OR login_alias = ?)', [$selfId, strtoupper($alias), $alias]);
        if ($dupe) {
            throw new ApiException(409, 'already_exists', '该别名或呼号已被使用');
        }
        return $alias;
    }

    public function accountAliasSave(array $data): array
    {
        $user = Auth::user($this->pdo);
        if (!$user) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        $alias = $this->validLoginAlias((string) ($data['login_alias'] ?? ''), (int) $user['id']);
        $this->pdo->prepare('UPDATE app_user SET login_alias = ?, updated_at = ? WHERE id = ?')->execute([$alias, now_utc(), (int) $user['id']]);
        $this->event('account.alias', $alias !== '' ? '设置登录别名 ' . $alias : '清除登录别名', 'app_user', (int) $user['id']);
        return Auth::user($this->pdo) ?? [];
    }

    private function accountRole(array $data, array $user = null): string
    {
        $role = str_field($data, 'role');
        if ($role === '') {
            if (array_key_exists('is_admin', $data)) {
                $role = bool_field($data, 'is_admin') ? 'admin' : 'operator';
            } elseif ($user !== null) {
                $role = (string) ($user['role'] ?? ((int) $user['is_admin'] === 1 ? 'admin' : 'operator'));
            } else {
                $role = 'operator';
            }
        }
        if (!in_array($role, ['admin', 'operator', 'viewer'], true)) {
            throw new ApiException(400, 'validation_error', '账户角色不正确');
        }
        return $role;
    }

    public function accountChangePassword(array $data): array
    {
        Auth::requireLogin();
        $user = Auth::user($this->pdo);
        if (!$user) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        $new = (string) ($data['new_password'] ?? '');
        if ($new !== (string) ($data['confirm_password'] ?? '')) {
            throw new ApiException(400, 'validation_error', '两次新密码不一致');
        }
        Auth::changePassword($this->pdo, (int) $user['id'], (string) ($data['current_password'] ?? ''), $new);
        $this->event('account.password', '修改密码', 'app_user', (int) $user['id']);
        return ['ok' => true];
    }

    public function accountPrintGet(): array
    {
        return [
            'settings' => PrintSettings::all($this->pdo),
            'labels' => [
                'profiles' => LabelProfile::profiles($this->pdo),
                'default' => LabelProfile::defaultKey($this->pdo),
            ],
            'envelope' => [
                'profiles' => Envelope::profiles($this->pdo),
                'default' => Envelope::defaultKey($this->pdo),
                'print_sender' => PrintSettings::get($this->pdo, 'envelope_print_sender') === '1',
                'print_postcode' => PrintSettings::get($this->pdo, 'envelope_print_postcode') === '1',
            ],
            'can_edit' => Auth::check(),
        ];
    }

    public function accountPrintSave(array $data): array
    {
        if (!Auth::check()) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能修改打印设置');
        }
        $values = [];
        if (array_key_exists('print_mode', $data)) {
            $mode = (string) $data['print_mode'];
            if (!in_array($mode, ['labels', 'envelope'], true)) {
                throw new ApiException(400, 'validation_error', '打印方式只能是标签或信封');
            }
            $values['print_mode'] = $mode;
        }
        foreach (['print_offset_x_mm' => [-20, 20], 'print_offset_y_mm' => [-20, 20], 'envelope_offset_x_mm' => [-20, 20], 'envelope_offset_y_mm' => [-20, 20]] as $key => [$min, $max]) {
            if (array_key_exists($key, $data)) {
                $value = (float) $data[$key];
                if ($value < $min || $value > $max) {
                    throw new ApiException(400, 'validation_error', $key . ' 超出范围');
                }
                $values[$key] = (string) $value;
            }
        }
        if (array_key_exists('print_labels_present', $data)) {
            $kinds = [];
            foreach (['dest' => 'print_dest', 'from' => 'print_from', 'reply' => 'print_reply'] as $kind => $field) {
                if (bool_field($data, $field)) {
                    $kinds[] = $kind;
                }
            }
            $values['print_labels'] = $kinds ? implode(',', $kinds) : 'none';
        } elseif (array_key_exists('print_labels', $data)) {
            $labels = (string) $data['print_labels'];
            if (!in_array($labels, ['both', 'dest', 'from', 'reply', 'dest_from', 'dest_reply', 'all', 'none'], true)) {
                throw new ApiException(400, 'validation_error', '标签类型不正确');
            }
            $values['print_labels'] = $labels;
        }
        $resetLabels = bool_field($data, 'reset_label_profiles');
        if ($resetLabels) {
            $values['label_profiles'] = '';
            $values['label_default'] = 'L75x50';
            $values['label_width_mm'] = '75';
            $values['label_height_mm'] = '50';
            $values['label_dpi'] = '203';
        }
        $labelProfiles = $resetLabels ? null : LabelProfile::saveFromSettings($this->pdo, $data);
        if ($labelProfiles !== null) {
            $requested = (string) ($data['label_default'] ?? '');
            $defaultKey = isset($labelProfiles[$requested]) ? $requested : (string) array_key_first($labelProfiles);
            $values['label_profiles'] = json_encode($labelProfiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $values['label_default'] = $defaultKey;
            $default = $labelProfiles[$defaultKey];
            $values['label_width_mm'] = (string) $default['width_mm'];
            $values['label_height_mm'] = (string) $default['height_mm'];
            $values['label_dpi'] = (string) $default['dpi'];
            if ((string) ($default['printer'] ?? '') !== '') {
                $values['printer_name'] = (string) $default['printer'];
            }
        } elseif (array_key_exists('label_default', $data)) {
            $profiles = LabelProfile::profiles($this->pdo);
            if (!isset($profiles[(string) $data['label_default']])) {
                throw new ApiException(400, 'validation_error', '默认标签规格不存在');
            }
            $values['label_default'] = (string) $data['label_default'];
        }
        if (array_key_exists('envelope_default', $data)) {
            $envelopeDefault = strtoupper(trim((string) $data['envelope_default']));
            if (!in_array($envelopeDefault, Envelope::CODES, true)) {
                throw new ApiException(400, 'validation_error', '默认信封规格不正确');
            }
            $values['envelope_default'] = $envelopeDefault;
        }
        foreach (['envelope_print_sender', 'envelope_print_postcode'] as $field) {
            if (array_key_exists($field, $data)) {
                $values[$field] = bool_field($data, $field) ? '1' : '0';
            }
        }
        if (array_key_exists('envelope_rotation', $data)) {
            $rotation = (int) $data['envelope_rotation'];
            if (!in_array($rotation, [0, 90, 180, 270], true)) {
                throw new ApiException(400, 'validation_error', '信封旋转只能是 0/90/180/270 度');
            }
            $values['envelope_rotation'] = (string) $rotation;
        }
        $resetEnvelopes = bool_field($data, 'reset_envelope_profiles');
        if ($resetEnvelopes) {
            $values['envelope_profiles'] = '';
            $values['envelope_default'] = 'DL';
        }
        $envelopeProfiles = $resetEnvelopes ? null : Envelope::saveFromSettings($this->pdo, $data);
        if ($envelopeProfiles !== null) {
            $values['envelope_profiles'] = json_encode($envelopeProfiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        PrintSettings::save($this->pdo, $values);
        foreach ($values as $key => $value) {
            if (in_array($key, PrintSettings::KEYS, true)) {
                $this->settings[$key] = $value;
            }
        }
        $this->event('print.settings.save', '更新个人打印设置', 'app_user', (int) Auth::id());
        return $this->accountPrintGet();
    }

    public function settingsGet(): array
    {
        $settings = Settings::all($this->pdo);
        foreach (PrintSettings::all($this->pdo) as $printKey => $printValue) {
            $settings[$printKey] = $printValue;
        }
        $settings['effective_public_base'] = $settings['public_base_url'] !== ''
            ? rtrim($settings['public_base_url'], '/')
            : public_base($this->config);
        $rules = Postage::rules($this->pdo);
        $providers = [];
        foreach ($rules['providers'] ?? [] as $key => $provider) {
            $providers[] = ['key' => $key, 'name' => (string) ($provider['name'] ?? $key)];
        }
        $settings['postage_rules'] = json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $settings['postage_provider'] = Postage::activeProvider($this->pdo, $rules);
        return [
            'settings' => $settings,
            'inventory' => $this->inventoryList(),
            'account' => Auth::user($this->pdo),
            'fonts' => FontLibrary::all(),
            'rmks' => RmksLibrary::all($this->pdo, 0),
            'rmks_personal' => $this->rmksPersonalGet(),
            'is_admin' => Auth::isAdmin($this->pdo),
            'can_write' => Auth::canWrite($this->pdo),
            'can_manage_settings' => Auth::canManageSettings($this->pdo),
            'postage' => [
                'active' => $settings['postage_provider'],
                'providers' => $providers,
                'default_rules' => Postage::defaultRulesJson(),
            ],
            'geometry' => Settings::geometry($settings),
            'labels' => [
                'profiles' => LabelProfile::profiles($this->pdo),
                'default' => LabelProfile::defaultKey($this->pdo),
            ],
            'eb' => (function () {
                $templates = QslCard::ebTemplates($this->pdo);
                $default = QslCard::ebDefaultId($this->pdo, $templates);
                $items = [];
                $configured = false;
                foreach ($templates as $template) {
                    $summary = QslCard::ebTemplateSummary($template);
                    $items[] = $summary;
                    if (!empty($summary['configured'])) {
                        $configured = true;
                    }
                }
                return [
                    'configured' => $configured,
                    'default' => $default,
                    'templates' => $items,
                    'template' => isset($templates[$default]) ? QslCard::ebTemplateSummary($templates[$default]) : null,
                ];
            })(),
            'qsl' => (function () {
                $templates = QslCard::templates($this->pdo);
                $default = QslCard::defaultId($this->pdo, $templates);
                $items = [];
                $configured = false;
                foreach ($templates as $id => $template) {
                    $summary = QslCard::templateSummary($template);
                    $items[] = $summary;
                    if (!empty($summary['configured'])) {
                        $configured = true;
                    }
                }
                return [
                    'configured' => $configured,
                    'default' => $default,
                    'templates' => $items,
                    'template' => isset($templates[$default]) ? QslCard::templateSummary($templates[$default]) : null,
                ];
            })(),
            'envelope' => [
                'profiles' => Envelope::profiles($this->pdo),
                'default' => Envelope::defaultKey($this->pdo),
                'print_sender' => ($settings['envelope_print_sender'] ?? '1') === '1',
                'print_postcode' => ($settings['envelope_print_postcode'] ?? '1') === '1',
            ],
            'postcard_template' => PostcardTemplate::get($this->pdo),
            'public_requests' => $this->accountPublicGet(),
            'email' => $this->accountEmailGet(),
            'invite' => $this->accountInviteGet(),
            'station' => $this->accountStationGet(),
            'wavelog' => $this->accountWavelogGet(),
            'app' => [
                'name' => (string) ($this->config['app_name'] ?? 'QSL Desk'),
                'version' => '0.1.0',
                'timezone' => date_default_timezone_get(),
                'language' => current_language(),
            ],
        ];
    }

    private function validGroupId(int $groupId): int
    {
        if ($groupId <= 0) {
            return 0;
        }
        return Db::scalar($this->pdo, 'SELECT 1 FROM permission_group WHERE id = ?', [$groupId]) ? $groupId : 0;
    }

    public function accountEmailGet(): array
    {
        $user = Auth::user($this->pdo);
        if (!$user) return ['email' => '', 'notify_email' => '', 'smtp_enabled' => false];
        return [
            'email' => (string) ($user['email'] ?? ''),
            'notify_email' => (string) ($user['notify_email'] ?? ''),
            'smtp_enabled' => (int) ($user['smtp_enabled'] ?? 0) === 1,
            'smtp_host' => (string) ($user['smtp_host'] ?? ''),
            'smtp_port' => (int) ($user['smtp_port'] ?? 587),
            'smtp_secure' => (string) ($user['smtp_secure'] ?? 'tls'),
            'smtp_user' => (string) ($user['smtp_user'] ?? ''),
            'smtp_pass_saved' => trim((string) ($user['smtp_pass'] ?? '')) !== '',
            'smtp_from' => (string) ($user['smtp_from'] ?? ''),
            'smtp_from_name' => (string) ($user['smtp_from_name'] ?? 'QSL Desk'),
        ];
    }

    public function accountEmailSave(array $data): array
    {
        if (!Auth::canWrite($this->pdo)) throw new ApiException(403, 'forbidden', '没有修改邮件设置的权限');
        $user = Auth::user($this->pdo);
        $email = clean_text($data['email'] ?? '', 200, true);
        $notify = clean_text($data['notify_email'] ?? '', 200, true);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new ApiException(400, 'validation_error', '邮箱格式不正确');
        if ($notify !== '' && !filter_var($notify, FILTER_VALIDATE_EMAIL)) throw new ApiException(400, 'validation_error', '通知邮箱格式不正确');
        $secure = (string) ($data['smtp_secure'] ?? 'tls');
        if (!in_array($secure, ['tls', 'ssl', 'none'], true)) $secure = 'tls';
        $port = max(1, min(65535, (int) ($data['smtp_port'] ?? 587)));
        $pass = array_key_exists('smtp_pass', $data) ? (string) $data['smtp_pass'] : (string) ($user['smtp_pass'] ?? '');
        $this->pdo->prepare('UPDATE app_user SET email=?, notify_email=?, smtp_enabled=?, smtp_host=?, smtp_port=?, smtp_secure=?, smtp_user=?, smtp_pass=?, smtp_from=?, smtp_from_name=?, updated_at=? WHERE id=?')
            ->execute([$email, $notify, bool_field($data, 'smtp_enabled') ? 1 : 0, clean_text($data['smtp_host'] ?? '', 255, true), $port, $secure, clean_text($data['smtp_user'] ?? '', 255, true), $pass, clean_text($data['smtp_from'] ?? '', 255, true), clean_text($data['smtp_from_name'] ?? 'QSL Desk', 120, true), now_utc(), (int) $user['id']]);
        $this->event('account.email.save', '更新个人邮件设置', 'app_user', (int) $user['id']);
        return $this->accountEmailGet();
    }

    public function accountInviteGet(): array
    {
        $user = Auth::user($this->pdo);
        if (!$user) return ['enabled' => false, 'quota' => 0, 'used' => 0, 'remaining' => 0];
        $first = gmdate('Y-m-01\T00:00:00\Z');
        $used = (int) Db::scalar($this->pdo, "SELECT COUNT(*) FROM registration_code WHERE created_by = ? AND kind = 'invite' AND created_at >= ?", [(int) $user['id'], $first]);
        $quota = max(0, (int) ($user['invite_quota'] ?? 1));
        return ['enabled' => (string) Settings::get($this->pdo, 'registration_enabled') === '1', 'quota' => $quota, 'used' => $used, 'remaining' => max(0, $quota - $used)];
    }

    public function accountInviteGenerate(): array
    {
        if (!Auth::canWrite($this->pdo)) throw new ApiException(403, 'forbidden', '没有生成邀请码的权限');
        if ((string) Settings::get($this->pdo, 'registration_enabled') !== '1') throw new ApiException(403, 'registration_closed', '自助注册暂未开放');
        $user = Auth::user($this->pdo);
        $info = $this->accountInviteGet();
        if ($info['remaining'] <= 0) throw new ApiException(429, 'quota_exceeded', '本月邀请码额度已用完');
        $code = 'INV-' . strtoupper(bin2hex(random_bytes(3))) . '-' . strtoupper(bin2hex(random_bytes(3)));
        $now = now_utc();
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
        $this->pdo->prepare('INSERT INTO registration_code (email, code_hash, kind, role, expires_at, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['', password_hash($code, PASSWORD_DEFAULT), 'invite', 'operator', $expires, (int) $user['id'], $now]);
        $this->event('registration.invite', '用户生成注册授权码', 'registration_code', (int) $this->pdo->lastInsertId());
        return ['code' => $code, 'expires_at' => $expires, 'remaining' => max(0, (int) $info['remaining'] - 1)];
    }

    public function registrationOverview(): array
    {
        Auth::requireAdmin($this->pdo);
        return [
            'enabled' => (string) Settings::get($this->pdo, 'registration_enabled') === '1',
            'codes' => Db::all($this->pdo, 'SELECT id, email, kind, role, expires_at, used_at, created_at FROM registration_code ORDER BY id DESC LIMIT 50'),
        ];
    }

    public function registrationGenerate(array $data): array
    {
        Auth::requireAdmin($this->pdo);
        $role = (string) ($data['role'] ?? 'operator');
        if (!in_array($role, ['operator', 'viewer'], true)) {
            $role = 'operator';
        }
        $code = 'INV-' . strtoupper(bin2hex(random_bytes(3))) . '-' . strtoupper(bin2hex(random_bytes(3)));
        $now = now_utc();
        $expires = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
        $this->pdo->prepare('INSERT INTO registration_code (email, code_hash, kind, role, expires_at, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['', password_hash($code, PASSWORD_DEFAULT), 'invite', $role, $expires, Auth::id(), $now]);
        $id = (int) $this->pdo->lastInsertId();
        $this->event('registration.invite', '生成注册授权码 #' . $id, 'registration_code', $id);
        return ['id' => $id, 'code' => $code, 'expires_at' => $expires, 'role' => $role];
    }

    public function registrationDelete(int $id): array
    {
        Auth::requireAdmin($this->pdo);
        $this->pdo->prepare('DELETE FROM registration_code WHERE id = ?')->execute([$id]);
        return ['deleted' => true];
    }

    public function groupsList(): array
    {
        Auth::requireAdmin($this->pdo);
        return ['items' => Db::all($this->pdo, 'SELECT g.*, u.callsign AS owner_callsign,
            (SELECT COUNT(*) FROM app_user m WHERE m.group_id = g.id) AS member_count
            FROM permission_group g LEFT JOIN app_user u ON u.id = g.owner_user_id ORDER BY g.id')];
    }

    public function groupSave(array $data): array
    {
        Auth::requireAdmin($this->pdo);
        $id = (int) ($data['id'] ?? 0);
        $name = clean_text($data['name'] ?? '', 120, true);
        $ownerId = (int) ($data['owner_user_id'] ?? 0);
        if ($name === '' || $ownerId <= 0) {
            throw new ApiException(400, 'validation_error', '组名和组主账户不能为空');
        }
        if (!Db::scalar($this->pdo, 'SELECT 1 FROM app_user WHERE id = ?', [$ownerId])) {
            throw new ApiException(400, 'validation_error', '组主账户不存在');
        }
        $url = rtrim(clean_text($data['wavelog_url'] ?? '', 300, true), '/');
        $token = clean_text($data['wavelog_token'] ?? '', 500, true);
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            throw new ApiException(400, 'validation_error', 'Wavelog 地址必须以 http:// 或 https:// 开头');
        }
        $now = now_utc();
        if ($id > 0) {
            $this->pdo->prepare('UPDATE permission_group SET name=?, owner_user_id=?, wavelog_url=?, wavelog_token=?, updated_at=? WHERE id=?')
                ->execute([$name, $ownerId, $url, $token, $now, $id]);
        } else {
            $this->pdo->prepare('INSERT INTO permission_group (name, owner_user_id, wavelog_url, wavelog_token, created_at, updated_at) VALUES (?,?,?,?,?,?)')
                ->execute([$name, $ownerId, $url, $token, $now, $now]);
            $id = (int) $this->pdo->lastInsertId();
        }
        $this->event('group.save', '保存权限组 ' . $name, 'permission_group', $id);
        return Db::one($this->pdo, 'SELECT * FROM permission_group WHERE id = ?', [$id]) ?: [];
    }

    public function groupDelete(int $id): array
    {
        Auth::requireAdmin($this->pdo);
        $this->pdo->prepare('UPDATE app_user SET group_id = 0 WHERE group_id = ?')->execute([$id]);
        $this->pdo->prepare('DELETE FROM permission_group WHERE id = ?')->execute([$id]);
        $this->event('group.delete', '删除权限组 #' . $id, 'permission_group', $id);
        return ['deleted' => true];
    }

    public function systemOverview(): array
    {
        if (!Auth::can($this->pdo, 'system')) {
            throw new ApiException(403, 'forbidden', '只有管理员可以打开系统管理');
        }
        $users = Db::all($this->pdo, "SELECT u.id, u.callsign, u.name, u.role, u.group_id, u.last_login_at, g.name AS group_name,
            (SELECT COUNT(*) FROM card_out c WHERE c.owner_user_id = u.id) AS card_count,
            (SELECT COUNT(*) FROM address a WHERE a.owner_user_id = u.id) AS address_count,
            (SELECT COUNT(*) FROM eb_card e WHERE e.owner_user_id = u.id) AS eb_count,
            (SELECT COUNT(*) FROM print_job p WHERE p.owner_user_id = u.id) AS job_count
            FROM app_user u LEFT JOIN permission_group g ON g.id = u.group_id ORDER BY u.is_admin DESC, u.id ASC");
        $events = Db::all($this->pdo, "SELECT e.*, u.callsign AS actor FROM `event` e LEFT JOIN app_user u ON u.id = e.owner_user_id ORDER BY e.id DESC LIMIT 30");
        return [
            'users' => $users,
            'groups' => Db::all($this->pdo, 'SELECT g.*, u.callsign AS owner_callsign, (SELECT COUNT(*) FROM app_user m WHERE m.group_id=g.id) AS member_count FROM permission_group g LEFT JOIN app_user u ON u.id=g.owner_user_id ORDER BY g.id'),
            'events' => $events,
            'counts' => [
                'users' => count($users),
                'addresses' => (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM address'),
                'cards' => (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM card_out'),
                'incoming' => (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM card_in'),
                'eb' => (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM eb_card'),
                'jobs' => (int) Db::scalar($this->pdo, 'SELECT COUNT(*) FROM print_job'),
            ],
            'app' => [
                'name' => (string) ($this->config['app_name'] ?? 'QSL Desk'),
                'version' => '0.1.0',
                'php' => PHP_VERSION,
                'db' => Db::driver($this->pdo),
                'timezone' => date_default_timezone_get(),
            ],
            'registration' => [
                'enabled' => (string) Settings::get($this->pdo, 'registration_enabled') === '1',
                'codes' => Db::all($this->pdo, 'SELECT id, email, kind, role, expires_at, used_at, created_at FROM registration_code ORDER BY id DESC LIMIT 50'),
            ],
            'fonts' => FontLibrary::all(),
            'impersonator' => Auth::impersonator(),
        ];
    }

    public function settingsSave(array $data): array
    {
        if (!Auth::isAdmin($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只有管理员可以修改全局设置');
        }
        $values = [];
        $stringFields = [
            'my_callsign', 'my_name', 'return_addr1', 'return_addr2', 'return_addr3', 'return_addr4',
            'my_country', 'my_postcode', 'printer_name', 'public_base_url', 'default_qsl_via',
            'smtp_host', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from', 'smtp_from_name', 'notify_to', 'hitokoto_api', 'hitokoto_categories',
        ];
        foreach ($stringFields as $key) {
            if (array_key_exists($key, $data)) {
                $values[$key] = clean_text($data[$key], 200);
            }
        }
        if (isset($values['my_callsign'])) {
            $values['my_callsign'] = norm_callsign($values['my_callsign']);
            if ($values['my_callsign'] !== '' && !valid_callsign($values['my_callsign'])) {
                throw new ApiException(400, 'validation_error', '本台呼号格式不正确');
            }
        }
        if (array_key_exists('hitokoto_categories', $values)) {
            $allowed = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l'];
            $cats = array_values(array_unique(array_filter(array_map('trim', explode(',', strtolower($values['hitokoto_categories']))), static fn (string $c): bool => in_array($c, $allowed, true))));
            $values['hitokoto_categories'] = implode(',', $cats);
        }
        if (isset($values['public_base_url']) && $values['public_base_url'] !== '') {
            if (!preg_match('#^https?://#i', $values['public_base_url'])) {
                throw new ApiException(400, 'validation_error', '外部地址必须以 http:// 或 https:// 开头');
            }
            $values['public_base_url'] = rtrim($values['public_base_url'], '/');
        }
        $method = (string) ($data['default_method'] ?? '');
        if ($method !== '') {
            if (!in_array($method, ['direct', 'bureau', 'manager', 'electronic', 'other'], true)) {
                throw new ApiException(400, 'validation_error', '默认寄送方式不正确');
            }
            $values['default_method'] = $method;
        }
        if (array_key_exists('print_labels_present', $data)) {
            $kinds = [];
            foreach (['dest' => 'print_dest', 'from' => 'print_from', 'reply' => 'print_reply'] as $kind => $field) {
                if (bool_field($data, $field)) {
                    $kinds[] = $kind;
                }
            }
            $values['print_labels'] = $kinds ? implode(',', $kinds) : 'none';
        } else {
            $printLabels = (string) ($data['print_labels'] ?? '');
            if ($printLabels !== '') {
                if (!in_array($printLabels, ['both', 'dest', 'from', 'reply', 'dest_from', 'dest_reply', 'all', 'none'], true)) {
                    throw new ApiException(400, 'validation_error', '标签类型不正确');
                }
                $values['print_labels'] = $printLabels;
            }
        }
        if (array_key_exists('smtp_port', $data)) {
            $port = (int) $data['smtp_port'];
            if ($port < 1 || $port > 65535) {
                throw new ApiException(400, 'validation_error', 'SMTP 端口超出范围');
            }
            $values['smtp_port'] = (string) $port;
        }
        if (isset($values['smtp_secure']) && !in_array($values['smtp_secure'], ['tls', 'ssl', 'none'], true)) {
            throw new ApiException(400, 'validation_error', 'SMTP 加密方式不正确');
        }
        foreach (['email_enabled', 'notify_owner', 'notify_requester', 'registration_enabled', 'hitokoto_enabled'] as $key) {
            if (array_key_exists($key, $data)) {
                $values[$key] = bool_field($data, $key) ? '1' : '0';
            }
        }
        foreach (['direct_days' => [1, 3650], 'bureau_days' => [1, 3650], 'label_dpi' => [100, 600]] as $key => [$min, $max]) {
            if (array_key_exists($key, $data)) {
                $value = (int) $data[$key];
                if ($value < $min || $value > $max) {
                    throw new ApiException(400, 'validation_error', "{$key} 超出范围");
                }
                $values[$key] = (string) $value;
            }
        }
        foreach (['label_width_mm' => [20, 150], 'label_height_mm' => [15, 150], 'print_offset_x_mm' => [-20, 20], 'print_offset_y_mm' => [-20, 20]] as $key => [$min, $max]) {
            if (array_key_exists($key, $data)) {
                $value = (float) $data[$key];
                if ($value < $min || $value > $max) {
                    throw new ApiException(400, 'validation_error', "{$key} 超出范围");
                }
                $values[$key] = (string) $value;
            }
        }
        $resetLabels = bool_field($data, 'reset_label_profiles');
        if ($resetLabels) {
            $values['label_profiles'] = '';
            $values['label_default'] = 'L75x50';
            $values['label_width_mm'] = '75';
            $values['label_height_mm'] = '50';
            $values['label_dpi'] = '203';
        }
        $labelProfiles = $resetLabels ? null : LabelProfile::saveFromSettings($this->pdo, $data);
        if ($labelProfiles !== null) {
            $requestedDefault = (string) ($data['label_default'] ?? '');
            $defaultKey = isset($labelProfiles[$requestedDefault]) ? $requestedDefault : (string) array_key_first($labelProfiles);
            $values['label_profiles'] = json_encode($labelProfiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $values['label_default'] = $defaultKey;
            $defaultProfile = $labelProfiles[$defaultKey];
            $values['label_width_mm'] = (string) $defaultProfile['width_mm'];
            $values['label_height_mm'] = (string) $defaultProfile['height_mm'];
            $values['label_dpi'] = (string) $defaultProfile['dpi'];
            if ((string) ($defaultProfile['printer'] ?? '') !== '') {
                $values['printer_name'] = (string) $defaultProfile['printer'];
            }
        } elseif (array_key_exists('label_default', $data)) {
            $profiles = LabelProfile::profiles($this->pdo);
            if (!isset($profiles[(string) $data['label_default']])) {
                throw new ApiException(400, 'validation_error', '默认标签规格不存在');
            }
            $values['label_default'] = (string) $data['label_default'];
        }
        if (array_key_exists('auto_sync_wavelog', $data)) {
            $values['auto_sync_wavelog'] = bool_field($data, 'auto_sync_wavelog') ? '1' : '0';
        }
        if (array_key_exists('print_mode', $data)) {
            $printMode = (string) $data['print_mode'];
            if (!in_array($printMode, ['labels', 'envelope'], true)) {
                throw new ApiException(400, 'validation_error', '打印方式只能是标签或信封');
            }
            $values['print_mode'] = $printMode;
        }
        if (array_key_exists('envelope_default', $data)) {
            $envelopeDefault = strtoupper(trim((string) $data['envelope_default']));
            if (!in_array($envelopeDefault, Envelope::CODES, true)) {
                throw new ApiException(400, 'validation_error', '默认信封规格不正确');
            }
            $values['envelope_default'] = $envelopeDefault;
        }
        foreach (['envelope_print_sender', 'envelope_print_postcode'] as $field) {
            if (array_key_exists($field, $data)) {
                $values[$field] = bool_field($data, $field) ? '1' : '0';
            }
        }
        $resetEnvelopes = bool_field($data, 'reset_envelope_profiles');
        if ($resetEnvelopes) {
            $values['envelope_profiles'] = '';
            $values['envelope_default'] = 'DL';
        }
        $envelopeProfiles = $resetEnvelopes ? null : Envelope::saveFromSettings($this->pdo, $data);
        if ($envelopeProfiles !== null) {
            $values['envelope_profiles'] = json_encode($envelopeProfiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (array_key_exists('theme', $data)) {
            $theme = (string) $data['theme'];
            if (!in_array($theme, ['light', 'dark'], true)) {
                throw new ApiException(400, 'validation_error', '主题只能是 light 或 dark');
            }
            $values['theme'] = $theme;
        }
        if (array_key_exists('language', $data)) {
            $language = (string) $data['language'];
            if (!isset(i18n_languages()[$language])) {
                throw new ApiException(400, 'validation_error', '语言不正确');
            }
            $values['language'] = $language;
        }
        if (array_key_exists('postage_rules', $data)) {
            $rawRules = (string) $data['postage_rules'];
            $decoded = Postage::validateJson($rawRules);
            $values['postage_rules'] = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        }
        if (array_key_exists('postage_provider', $data)) {
            $provider = (string) $data['postage_provider'];
            $rules = array_key_exists('postage_rules', $data)
                ? Postage::validateJson((string) $data['postage_rules'])
                : Postage::rules($this->pdo);
            if ($provider !== '' && !isset($rules['providers'][$provider])) {
                throw new ApiException(400, 'validation_error', '邮资规则提供方不存在');
            }
            $values['postage_provider'] = $provider;
        }
        Settings::setMany($this->pdo, $values);
        $this->settings = Settings::all($this->pdo);
        PrintSettings::clearCache();
        $this->event('settings.save', '更新设置', 'setting', '', ['keys' => array_keys($values)]);
        return $this->settingsGet();
    }

    public function deleteAuditEvent(int $id): array
    {
        if (!Auth::isAdmin($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只有管理员可以删除审计记录');
        }
        if ($id <= 0) {
            throw new ApiException(400, 'validation_error', '审计记录不存在');
        }
        $this->pdo->prepare('DELETE FROM `event` WHERE id = ?')->execute([$id]);
        return ['deleted' => true, 'id' => $id];
    }

    public function accountPublicGet(): array
    {
        $ownerId = Auth::ownerId($this->pdo);
        $user = $ownerId > 0 ? Db::one($this->pdo, 'SELECT * FROM app_user WHERE id = ?', [$ownerId]) : null;
        if (!$user) {
            return ['qsl_enabled' => false, 'eyeball_enabled' => false, 'postcard_enabled' => false, 'callsign' => ''];
        }
        $svc = new PublicRequestService($this->pdo, $this->config);
        return [
            'qsl_enabled' => (int) ($user['public_qsl_enabled'] ?? 1) === 1,
            'eyeball_enabled' => (int) ($user['public_eyeball_enabled'] ?? 0) === 1,
            'postcard_enabled' => (int) ($user['public_postcard_enabled'] ?? 0) === 1,
            'callsign' => (string) $user['callsign'],
            'qsl_notice' => (string) ($user['public_qsl_notice'] ?? ''),
            'eyeball_notice' => (string) ($user['public_eyeball_notice'] ?? ''),
            'postcard_notice' => (string) ($user['public_postcard_notice'] ?? ''),
            'default_eyeball_notice' => PublicRequestService::DEFAULT_EYEBALL_NOTICE,
            'faces' => $svc->facesForSettings($user),
        ];
    }

    public function accountPublicSave(array $data): array
    {
        if (!Auth::check()) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能修改自助申请设置');
        }
        $user = Db::one($this->pdo, 'SELECT * FROM app_user WHERE id = ?', [Auth::ownerId($this->pdo)]);
        if (!$user) {
            throw new ApiException(401, 'unauthorized', '账户不存在');
        }
        $qsl = bool_field($data, 'qsl_enabled') ? 1 : 0;
        $eb = bool_field($data, 'eyeball_enabled') ? 1 : 0;
        $qslNotice = clean_text($data['qsl_notice'] ?? '', 2000);
        $ebNotice = clean_text($data['eyeball_notice'] ?? '', 2000);
        $pc = bool_field($data, 'postcard_enabled') ? 1 : 0;
        $pcNotice = clean_text($data['postcard_notice'] ?? '', 2000);
        $this->pdo->prepare('UPDATE app_user SET public_qsl_enabled = ?, public_eyeball_enabled = ?, public_postcard_enabled = ?, public_qsl_notice = ?, public_eyeball_notice = ?, public_postcard_notice = ?, updated_at = ? WHERE id = ?')
            ->execute([$qsl, $eb, $pc, $qslNotice, $ebNotice, $pcNotice, now_utc(), (int) $user['id']]);
        if (is_array($data['faces'] ?? null)) {
            $svc = new PublicRequestService($this->pdo, $this->config);
            $owner = $svc->owner((string) $user['callsign']);
            if ($owner) {
                $svc->saveFaces($owner, $data['faces']);
            }
        }
        $this->event('public_requests.save', '更新自助申请开放状态/卡面', 'app_user', (int) $user['id']);
        return $this->accountPublicGet();
    }

    public function accountStationGet(): array
    {
        $user = Auth::user($this->pdo);
        $station = Auth::stationConfig($this->pdo, $this->config);
        return $station + ['can_edit' => $user !== null];
    }

    public function accountStationSave(array $data): array
    {
        $user = Auth::user($this->pdo);
        if (!$user) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        Auth::setStation($this->pdo, (int) $user['id'], $data);
        $station = Auth::stationConfig($this->pdo, $this->config);
        $this->settings['my_callsign'] = $station['callsign'];
        $this->settings['my_name'] = $station['name'];
        $this->settings['return_addr1'] = $station['addr1'];
        $this->settings['return_addr2'] = $station['addr2'];
        $this->settings['return_addr3'] = $station['addr3'];
        $this->settings['return_addr4'] = $station['addr4'];
        $this->settings['my_country'] = $station['country'];
        $this->settings['my_postcode'] = $station['postcode'];
                $this->event('station.save', '更新本台信息', 'app_user', (int) $user['id']);
        return $station;
    }

    public function accountWavelogGet(): array
    {
        $user = Auth::user($this->pdo);
        $row = $user ? Db::one($this->pdo, 'SELECT wavelog_url, wavelog_token FROM app_user WHERE id = ?', [(int) $user['id']]) : null;
        $url = trim((string) ($row['wavelog_url'] ?? ''));
        $token = trim((string) ($row['wavelog_token'] ?? ''));
        $effective = Auth::wavelogConfig($this->pdo, $this->config);
        $configured = $url !== '' && $token !== '';
        return [
            'configured' => $configured,
            'demo' => $effective['url'] === '' || $effective['token'] === '',
            'url' => $url,
            'token_masked' => $token !== '' ? mask_token($token) : '',
            'effective_url' => (string) $effective['url'],
            'uses_global_fallback' => $url === '' && $token === '' && (string) $effective['url'] !== '',
            'can_edit' => Auth::can($this->pdo, 'wavelog'),
        ];
    }

    public function accountWavelogSave(array $data): array
    {
        if (!Auth::can($this->pdo, 'wavelog')) {
            throw new ApiException(403, 'forbidden', '无权配置 Wavelog');
        }
        $user = Auth::user($this->pdo);
        if (!$user) {
            throw new ApiException(401, 'unauthorized', '请先登录');
        }
        $row = Db::one($this->pdo, 'SELECT wavelog_url, wavelog_token FROM app_user WHERE id = ?', [(int) $user['id']]);
        $url = trim((string) ($data['url'] ?? ''));
        $token = trim((string) ($data['token'] ?? ''));
        if ($token === '') {
            $token = (string) ($row['wavelog_token'] ?? '');
        }
        if (!empty($data['clear_token'])) {
            $token = '';
        }
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            throw new ApiException(400, 'validation_error', 'Wavelog 地址必须以 http:// 或 https:// 开头');
        }
        if (($url === '') !== ($token === '')) {
            throw new ApiException(400, 'validation_error', 'Wavelog 地址和 API Key 必须同时填写，或同时留空');
        }
        Auth::setWavelog($this->pdo, (int) $user['id'], $url, $token);
        $this->event('wavelog.save', '更新个人 Wavelog API 配置', 'app_user', (int) $user['id'], ['url' => $url, 'token_masked' => mask_token($token)]);
        $this->wavelog = make_wavelog(Auth::wavelogConfig($this->pdo, $this->config));
        return $this->accountWavelogGet();
    }

    public function testWavelog(): array
    {
        try {
            $result = $this->wavelog->ping();
            return ['ok' => true, 'result' => $result, 'demo' => $this->isDemo()];
        } catch (WavelogException $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode, 'demo' => $this->isDemo()];
        }
    }

    public function sessionInfo(): array
    {
        return [
            'authenticated' => true,
            'csrf' => csrf_token(),
            'callsign' => (string) (Auth::user($this->pdo)['callsign'] ?? $this->settings['my_callsign'] ?? ''),
            'app' => (string) ($this->config['app_name'] ?? 'QSL Desk'),
            'version' => '0.1.0',
            'demo' => $this->isDemo(),
            'public_base' => $this->effectivePublicBase(),
            'role' => Auth::role($this->pdo),
            'can_write' => Auth::canWrite($this->pdo),
            'today' => today(),
            'scan' => normalize_scan_code((string) ($_GET['scan'] ?? '')),
        ];
    }


    public function rmksPersonalGet(): array
    {
        $ownerId = $this->ownerId();
        return [
            'items' => RmksLibrary::all($this->pdo, $ownerId),
            'own' => RmksLibrary::own($this->pdo, $ownerId),
            'global' => RmksLibrary::all($this->pdo, 0),
            'can_write' => Auth::canWrite($this->pdo),
        ];
    }

    public function rmksPersonalSave(array $data): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能修改卡片寄语');
        }
        $ownerId = $this->ownerId();
        $row = RmksLibrary::save(
            $this->pdo, $ownerId,
            (int) ($data['id'] ?? 0),
            (string) ($data['text'] ?? ''),
            (string) ($data['kind'] ?? 'normal'),
            (string) ($data['calendar'] ?? 'solar'),
            (int) ($data['start_month'] ?? 0),
            (int) ($data['start_day'] ?? 0),
            (int) ($data['end_month'] ?? 0),
            (int) ($data['end_day'] ?? 0),
            !empty($data['enabled'])
        );
        $this->event('rmks.personal.save', '保存个人 RMKS 寄语：' . (string) ($row['text'] ?? ''), 'rmks', (int) ($row['id'] ?? 0));
        return $this->rmksPersonalGet();
    }

    public function rmksPersonalDelete(int $id): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只读账户不能修改卡片寄语');
        }
        $ownerId = $this->ownerId();
        $row = Db::one($this->pdo, 'SELECT id FROM rmks_entry WHERE id = ? AND owner_user_id = ?', [$id, $ownerId]);
        if (!$row) {
            throw new ApiException(404, 'not_found', '个人寄语不存在');
        }
        RmksLibrary::delete($this->pdo, $id, $ownerId);
        $this->event('rmks.personal.delete', '删除个人 RMKS 寄语', 'rmks', $id);
        return $this->rmksPersonalGet();
    }

    // RMKS library is global and admin-managed.
    public function rmksSave(array $data): array
    {
        if (!Auth::isAdmin($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只有管理员可以维护 RMKS 库');
        }
        $row = RmksLibrary::save(
            $this->pdo, 0,
            (int) ($data['id'] ?? 0),
            (string) ($data['text'] ?? ''),
            (string) ($data['kind'] ?? 'normal'),
            (string) ($data['calendar'] ?? 'solar'),
            (int) ($data['start_month'] ?? 0),
            (int) ($data['start_day'] ?? 0),
            (int) ($data['end_month'] ?? 0),
            (int) ($data['end_day'] ?? 0),
            !empty($data['enabled'])
        );
        $this->event('rmks.save', '保存 RMKS 寄语：' . (string) ($row['text'] ?? ''), 'rmks', (int) ($row['id'] ?? 0));
        return ['rmks' => RmksLibrary::all($this->pdo, 0)];
    }

    public function rmksDelete(int $id): array
    {
        if (!Auth::isAdmin($this->pdo)) {
            throw new ApiException(403, 'forbidden', '只有管理员可以维护 RMKS 库');
        }
        RmksLibrary::delete($this->pdo, $id, 0);
        $this->event('rmks.delete', '删除 RMKS 寄语', 'rmks', $id);
        return ['rmks' => RmksLibrary::all($this->pdo, 0)];
    }
}
