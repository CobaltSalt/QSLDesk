<?php
declare(strict_types=1);

trait InventoryTrait
{
    private function inventoryOwner(): array
    {
        $owner = Db::one($this->pdo, 'SELECT * FROM app_user WHERE id = ?', [$this->ownerId()]);
        if (!$owner) {
            throw new ApiException(401, 'unauthorized', '账户不存在');
        }
        return $owner;
    }

    /** @return array<int,array<string,mixed>> */
    private function inventoryFaces(array $owner): array
    {
        $service = new PublicRequestService($this->pdo, $this->config);
        $items = [];
        foreach ($service->facesForSettings($owner) as $face) {
            if (!is_array($face) || (string) ($face['id'] ?? '') === '') {
                continue;
            }
            $stock = max(0, (int) ($face['stock'] ?? 5));
            $low = max(0, (int) ($face['low_stock'] ?? 2));
            $items[] = [
                'id' => (string) $face['id'],
                'name' => (string) ($face['name'] ?? ''),
                'kind' => (string) ($face['kind'] ?? 'qsl'),
                'template_id' => (string) ($face['template_id'] ?? ''),
                'template_name' => (string) ($face['template_name'] ?? ''),
                'stock' => $stock,
                'low_stock' => $low,
                'is_low' => $stock <= $low,
                'image_url' => (string) ($face['image_url'] ?? ''),
                'orientation' => (string) ($face['orientation'] ?? 'landscape'),
            ];
        }
        usort($items, static fn (array $a, array $b): int => ((int) $b['is_low'] <=> (int) $a['is_low']) ?: strcmp($a['name'], $b['name']));
        return $items;
    }

    public function inventoryList(): array
    {
        $owner = $this->inventoryOwner();
        $items = $this->inventoryFaces($owner);
        $logs = Db::all(
            $this->pdo,
            'SELECT * FROM inventory_log WHERE owner_user_id = ? ORDER BY id DESC LIMIT 50',
            [$this->ownerId()]
        );
        return [
            'items' => $items,
            'logs' => $logs,
            'low_count' => count(array_filter($items, static fn (array $item): bool => (bool) $item['is_low'])),
            'can_write' => Auth::canWrite($this->pdo),
        ];
    }

    private function inventoryAdjustFace(string $faceId, int $delta, string $reason, string $note = '', ?int $lowStock = null): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '没有修改库存的权限');
        }
        $faceId = clean_text($faceId, 64, true);
        if ($faceId === '') {
            throw new ApiException(400, 'validation_error', '库存条目不能为空');
        }
        if ($delta === 0 && $lowStock === null) {
            throw new ApiException(400, 'validation_error', '库存变动数量不能为 0');
        }
        if ($delta < -10000 || $delta > 10000) {
            throw new ApiException(400, 'validation_error', '单次库存变动不能超过 10000');
        }
        $reasons = ['restock', 'consume', 'correction', 'gift', 'damage', 'other'];
        $reason = in_array($reason, $reasons, true) ? $reason : 'other';
        $note = clean_text($note, 300, true);
        $owner = $this->inventoryOwner();
        $faces = json_decode((string) ($owner['public_faces_json'] ?? ''), true);
        if (!is_array($faces)) {
            $faces = [];
        }
        $found = null;
        foreach ($faces as &$face) {
            if (!is_array($face) || (string) ($face['id'] ?? '') !== $faceId) {
                continue;
            }
            if ($lowStock !== null) {
                $face['low_stock'] = max(0, min(9999, $lowStock));
            }
            $before = max(0, (int) ($face['stock'] ?? 5));
            $after = max(0, min(99999, $before + $delta));
            if ($delta !== 0) {
                $face['stock'] = $after;
            }
            $found = ['before' => $before, 'after' => $after, 'name' => (string) ($face['name'] ?? ''), 'face' => $face];
            break;
        }
        unset($face);
        if (!$found) {
            throw new ApiException(404, 'not_found', '库存条目不存在');
        }
        $this->pdo->prepare('UPDATE app_user SET public_faces_json = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode(array_values($faces), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now_utc(), (int) $owner['id']]);
        if ($delta !== 0) {
            $this->pdo->prepare(
                'INSERT INTO inventory_log (owner_user_id, face_id, face_name, delta, stock_before, stock_after, reason, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([(int) $owner['id'], $faceId, $found['name'], $delta, $found['before'], $found['after'], $reason, $note, Auth::id(), now_utc()]);
            $this->event('inventory.adjust', '库存调整 ' . $found['name'] . '：' . ($delta > 0 ? '+' : '') . $delta . '（' . $found['before'] . ' → ' . $found['after'] . '）', 'inventory', $faceId);
        } else {
            $this->event('inventory.threshold', '更新低库存阈值 ' . $found['name'] . '：' . (int) $found['face']['low_stock'], 'inventory', $faceId);
        }
        return $this->inventoryList();
    }

    public function inventoryAdjust(string $faceId, int $delta, string $reason, string $note = ''): array
    {
        return $this->inventoryAdjustFace($faceId, $delta, $reason, $note, null);
    }

    public function inventoryThreshold(string $faceId, int $lowStock): array
    {
        return $this->inventoryAdjustFace($faceId, 0, 'correction', '', max(0, min(9999, $lowStock)));
    }

    public function inventoryLogDelete(int $id): array
    {
        if (!Auth::canWrite($this->pdo)) {
            throw new ApiException(403, 'forbidden', '没有删除库存记录的权限');
        }
        $row = Db::one($this->pdo, 'SELECT * FROM inventory_log WHERE id = ? AND owner_user_id = ?', [$id, $this->ownerId()]);
        if (!$row) {
            throw new ApiException(404, 'not_found', '库存记录不存在');
        }
        $this->pdo->prepare('DELETE FROM inventory_log WHERE id = ? AND owner_user_id = ?')->execute([$id, $this->ownerId()]);
        $this->event('inventory.log.delete', '删除库存记录：' . (string) ($row['face_name'] ?? '') . ' ' . (string) ($row['delta'] ?? ''), 'inventory', $id);
        return $this->inventoryList();
    }
}
