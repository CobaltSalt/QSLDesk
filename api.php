<?php
declare(strict_types=1);

define('QSL_API', true);
require_once __DIR__ . '/inc/bootstrap.php';

Auth::requireLogin();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string) ($_GET['action'] ?? '');
$body = [];

if ($method === 'POST') {
    try {
        check_csrf();
    } catch (ApiException $e) {
        json_err($e->status, $e->errorCode, $e->getMessage(), $e->details);
    }
    try {
        $body = read_json();
    } catch (ApiException $e) {
        json_err($e->status, $e->errorCode, $e->getMessage(), $e->details);
    }
}

$service = new QslService($pdo, $config);

if ($method === 'POST' && !Auth::canWrite($pdo) && !in_array($action, ['account.changePassword', 'account.print.save', 'account.station.save', 'account.wavelog.save', 'settings.testWavelog', 'system.stopImpersonate'], true)) {
    Db::addEvent($pdo, 'security.denied', '只读账户尝试执行写操作：' . $action, 'api', $action);
    json_err(403, 'forbidden', '只读账户不能执行此操作');
}

try {
    switch ($action) {
        case 'session':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->sessionInfo());

        case 'dashboard':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->dashboard());

        case 'qsos.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->qsosList($_GET));

        case 'qsos.get':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->qsoGet((string) ($_GET['id'] ?? '')));

        case 'lookup':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->lookupCallsign((string) ($_GET['callsign'] ?? '')));

        case 'addresses.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            $q = trim((string) ($_GET['q'] ?? ''));
            $includeInvalid = (bool) ($_GET['include_invalid'] ?? false);
            $limit = max(1, min((int) ($_GET['limit'] ?? 50), 200));
            $offset = max(0, (int) ($_GET['offset'] ?? 0));
            json_out([
                'items' => $service->addressesList($q, $includeInvalid, $limit, $offset),
                'total' => $service->addressesTotal($q, $includeInvalid),
                'limit' => $limit,
                'offset' => $offset,
            ]);

        case 'addresses.get':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->addressGet((int) ($_GET['id'] ?? 0)));

        case 'addresses.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->addressSave($body), 201);

        case 'addresses.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $service->addressDelete((int) ($body['id'] ?? 0));
            json_out(['deleted' => true]);

        case 'addresses.import':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->addressImportCsv((string) ($body['csv'] ?? '')), 201);

        case 'eb.list':
            $q = trim((string) ($_GET['q'] ?? ''));
            json_out($service->ebCardsList($q, (int) ($_GET['limit'] ?? 100), (int) ($_GET['offset'] ?? 0)));

        case 'eb.get':
            json_out($service->ebCardGet((int) ($_GET['id'] ?? 0)));

        case 'eb.create':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->createEbCard($body), 201);

        case 'eb.createBatch':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->createEbCards($body), 201);

        case 'eb.update':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->updateEbCard((int) ($body['id'] ?? 0), $body));
            break;

        case 'eb.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $service->deleteEbCard((int) ($body['id'] ?? 0));
            json_out(['ok' => true]);

        case 'eb.print':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $ids = is_array($body['ids'] ?? null) ? $body['ids'] : (isset($body['id']) ? [$body['id']] : []);
            json_out($service->createEbPrintJob($ids, (string) ($body['template_id'] ?? '')), 201);

        case 'eb.template.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->saveEbTemplate($body));

        case 'eb.template.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->deleteEbTemplate((string) ($body['id'] ?? '')));

        case 'events.clear':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->clearEvents());

        case 'cards.out.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->cardsOutList($_GET));

        case 'cards.out.get':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->cardOutGet((int) ($_GET['id'] ?? 0)));

        case 'cards.out.create':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->createCardsOut($body), 201);

        case 'cards.out.markSent':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->markSent((int) ($body['id'] ?? 0), $body));

        case 'cards.out.batchSent':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->markBatchSent((string) ($body['batch_id'] ?? ''), $body));

        case 'cards.out.markReplied':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->markReplied((int) ($body['id'] ?? 0), $body));

        case 'cards.out.markReturned':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->markReturned((int) ($body['id'] ?? 0), $body));

        case 'cards.out.cancel':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->cancelCardOut((int) ($body['id'] ?? 0)));

        case 'cards.out.sync':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->syncCardOut((int) ($body['id'] ?? 0), true));

        case 'cards.out.pullQsl':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->pullCardQsl((int) ($body['id'] ?? 0)));

        case 'cards.out.pullAllQsl':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->pullAllCardQsl());

        case 'cards.out.reprint':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->reprint((int) ($body['id'] ?? 0), $body), 201);

        case 'cards.out.update':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->updateCardOut((int) ($body['id'] ?? 0), $body));

        case 'cards.out.recalcPostage':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->recalcCardPostage((int) ($body['id'] ?? 0), (bool) ($body['update_cost'] ?? false)));

        case 'cards.out.recalcAllPostage':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->recalcAllPostage());

        case 'cards.in.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->cardsInList($_GET));

        case 'cards.in.get':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->cardInGet((int) ($_GET['id'] ?? 0)));

        case 'cards.in.create':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->createCardIn($body), 201);

        case 'cards.in.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $service->deleteCardIn((int) ($body['id'] ?? 0));
            json_out(['deleted' => true]);

        case 'cards.in.sync':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->syncCardIn((int) ($body['id'] ?? 0)));

        case 'cards.in.addItems':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->addCardInItems((int) ($body['id'] ?? 0), is_array($body['items'] ?? null) ? $body['items'] : []));

        case 'scan.resolve':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->resolveScan((string) ($body['code'] ?? '')));

        case 'batches.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->batchesList((int) ($_GET['limit'] ?? 50), (int) ($_GET['offset'] ?? 0)));

        case 'batches.get':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->batchGet((int) ($_GET['id'] ?? 0)));

        case 'batches.create':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->batchCreate($body));

        case 'batches.record':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->batchRecord((int) ($body['id'] ?? 0), $body));

        case 'batches.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $service->batchDelete((int) ($body['id'] ?? 0));
            json_out(['deleted' => true]);

        case 'print.jobs':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->printJobsList((int) ($_GET['limit'] ?? 25), (int) ($_GET['offset'] ?? 0), !empty($_GET['include_printed']), (string) ($_GET['q'] ?? ''), (string) ($_GET['sort'] ?? 'qsl_first')));

        case 'print.job':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->printJobGet((int) ($_GET['id'] ?? 0)));

        case 'print.markPrinted':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->markJobPrinted((int) ($body['id'] ?? 0)));

        case 'print.reprint':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->reprintPrintJob((int) ($body['id'] ?? 0)), 201);

        case 'print.jobs.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->deletePrintJobs(is_array($body['ids'] ?? null) ? $body['ids'] : []));

        case 'qsl.template.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->saveQslTemplate($body));

        case 'qsl.template.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->deleteQslTemplate((string) ($body['id'] ?? '')));

        case 'qsl.print':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $ids = is_array($body['ids'] ?? null) ? $body['ids'] : (isset($body['id']) ? [$body['id']] : []);
            json_out($service->createQslJob($ids, (string) ($body['template_id'] ?? '')), 201);

        case 'print.batch':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $ids = is_array($body['ids'] ?? null) ? $body['ids'] : [];
            if (PrintSettings::get($pdo, 'print_mode') === 'envelope') {
                json_out($service->createBatchEnvelopeJob($ids, (string) ($body['profile'] ?? ''), bool_field($body, 'sase'), (string) ($body['note'] ?? '')), 201);
            }
            json_out($service->createBatchPrintJob($ids, is_array($body['kinds'] ?? null) ? $body['kinds'] : [], (string) ($body['profile'] ?? '')), 201);

        case 'print.envelope':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->createEnvelopeJob((int) ($body['id'] ?? 0), (string) ($body['profile'] ?? ''), bool_field($body, 'sase'), (string) ($body['note'] ?? '')), 201);

        case 'print.cancel':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->cancelPrintJob((int) ($body['id'] ?? 0)));

        case 'postage.quote':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->postageQuote($body));

        case 'accounts.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->accountsList());

        case 'accounts.create':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountCreate($body));

        case 'accounts.update':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountUpdate((int) ($body['id'] ?? 0), $body));

        case 'accounts.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            $service->accountDelete((int) ($body['id'] ?? 0));
            json_out(['deleted' => true]);

        case 'account.changePassword':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountChangePassword($body));

        case 'account.alias.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountAliasSave($body));

        case 'account.email':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->accountEmailGet());

        case 'account.email.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountEmailSave($body));

        case 'account.invite':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->accountInviteGet());

        case 'account.invite.generate':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountInviteGenerate());

        case 'account.public':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->accountPublicGet());

        case 'account.public.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountPublicSave($body));

        case 'account.print':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->accountPrintGet());

        case 'account.print.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountPrintSave($body));

        case 'account.station':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->accountStationGet());

        case 'account.station.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountStationSave($body));

        case 'account.wavelog':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->accountWavelogGet());

        case 'account.wavelog.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->accountWavelogSave($body));

        case 'inventory.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->inventoryList());

        case 'inventory.adjust':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->inventoryAdjust((string) ($body['face_id'] ?? ''), (int) ($body['delta'] ?? 0), (string) ($body['reason'] ?? 'other'), (string) ($body['note'] ?? '')));

        case 'inventory.threshold':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->inventoryThreshold((string) ($body['face_id'] ?? ''), (int) ($body['low_stock'] ?? 2)));

        case 'inventory.log.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->inventoryLogDelete((int) ($body['id'] ?? 0)));

        case 'rmks.personal.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->rmksPersonalSave($body));

        case 'rmks.personal.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->rmksPersonalDelete((int) ($body['id'] ?? 0)));

        case 'rmks.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->rmksSave($body));

        case 'rmks.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->rmksDelete((int) ($body['id'] ?? 0)));

        case 'settings.get':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->settingsGet());

        case 'settings.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->settingsSave($body));

        case 'requests.list':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->requestsList((string) ($_GET['status'] ?? ''), (int) ($_GET['limit'] ?? 100), (string) ($_GET['q'] ?? ''), (int) ($_GET['offset'] ?? 0)));

        case 'requests.qso':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->requestQsoDetail((int) ($_GET['id'] ?? 0), (string) ($_GET['qso'] ?? '')));

        case 'requests.get':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->requestGet((int) ($_GET['id'] ?? 0)));

        case 'requests.approve':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->approveRequest((int) ($body['id'] ?? 0)));

        case 'requests.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->requestDelete((int) ($body['id'] ?? 0)));

        case 'requests.reject':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->rejectRequest((int) ($body['id'] ?? 0), (string) ($body['note'] ?? '')));

        case 'font.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            Auth::requireAdmin($pdo);
            FontLibrary::delete((string) ($body['file'] ?? ''));
            json_out(['deleted' => true]);

        case 'system.registration':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->registrationOverview());

        case 'system.registration.generate':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->registrationGenerate($body));

        case 'system.registration.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->registrationDelete((int) ($body['id'] ?? 0)));

        case 'system.groups':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->groupsList());

        case 'system.group.save':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->groupSave($body));

        case 'system.group.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->groupDelete((int) ($body['id'] ?? 0)));

        case 'system.overview':
            $method === 'GET' or throw new ApiException(405, 'method_not_allowed', '请使用 GET');
            json_out($service->systemOverview());

        case 'system.event.delete':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->deleteAuditEvent((int) ($body['id'] ?? 0)));

        case 'system.impersonate':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            Auth::requireAdmin($pdo);
            json_out(Auth::impersonate($pdo, (int) ($body['id'] ?? 0)));

        case 'system.stopImpersonate':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            Auth::stopImpersonate($pdo);
            json_out(['ok' => true]);

        case 'settings.testWavelog':
            $method === 'POST' or throw new ApiException(405, 'method_not_allowed', '请使用 POST');
            json_out($service->testWavelog());

        default:
            throw new ApiException(404, 'not_found', '未知接口：' . $action);
    }
} catch (ApiException $e) {
    json_err($e->status, $e->errorCode, $e->getMessage(), $e->details);
} catch (WavelogException $e) {
    json_err(502, $e->errorCode, $e->getMessage(), $e->details);
} catch (Throwable $e) {
    error_log('[qsl-desk] ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    json_err(500, 'internal_error', '服务器内部错误，请查看 PHP 错误日志');
}
