<?php
declare(strict_types=1);

/**
 * Company-scoped data inspection and permanent deletion for SaaS administrators.
 * Inspects installed tables and columns dynamically so schema differences across
 * environments never cause silent misbehavior or crashes.
 */
final class PortalCompanyDataCleanup
{
    public const CATEGORIES = [
        'services',
        'products',
        'memberships',
        'rentals',
        'orders',
        'ledger_cash',
    ];

    public const CATALOG_CATEGORIES = [
        'services',
        'products',
        'memberships',
        'rentals',
    ];

    private const MAX_ITEMS = 500;

    /** @var array<string, string> lowercase => actual table name */
    private array $tables = [];
    /** @var array<string, array<string, string>> actual table => [lowercase => actual column] */
    private array $columns = [];

    public function __construct(private PDO $db)
    {
        $this->loadTables();
    }

    private function driver(): string
    {
        return (string)$this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    private function quote(string $identifier): string
    {
        $char = $this->driver() === 'mysql' ? '`' : '"';
        return $char . str_replace($char, $char . $char, $identifier) . $char;
    }

    private function loadTables(): void
    {
        $driver = $this->driver();
        $sql = match ($driver) {
            'mysql' => 'SHOW TABLES',
            'sqlite' => "SELECT name FROM sqlite_master WHERE type = 'table'",
            'pgsql' => "SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema()",
            default => throw new RuntimeException('Databasedriveren støttes ikke for datarydding.'),
        };
        foreach ($this->db->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $this->tables[strtolower((string)$table)] = (string)$table;
        }
    }

    private function table(string ...$candidates): ?string
    {
        foreach ($candidates as $name) {
            $found = $this->tables[strtolower($name)] ?? null;
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    }

    /** @return array<string, string> lowercase => actual column name */
    private function columns(string $table): array
    {
        if (isset($this->columns[$table])) {
            return $this->columns[$table];
        }
        $driver = $this->driver();
        if ($driver === 'mysql') {
            $cols = $this->db->query('SHOW COLUMNS FROM ' . $this->quote($table))->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($driver === 'sqlite') {
            $cols = array_column($this->db->query('PRAGMA table_info(' . $this->quote($table) . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');
        } else {
            $stmt = $this->db->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?');
            $stmt->execute([$table]);
            $cols = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
        $map = [];
        foreach ($cols as $col) {
            $map[strtolower((string)$col)] = (string)$col;
        }
        return $this->columns[$table] = $map;
    }

    private function col(string $table, string ...$candidates): ?string
    {
        $cols = $this->columns($table);
        foreach ($candidates as $candidate) {
            $found = $cols[strtolower($candidate)] ?? null;
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    }

    private function assertCompanyExists(string $companyId): void
    {
        if (trim($companyId) === '' || strlen($companyId) > 64) {
            throw new InvalidArgumentException('Ugyldig bedrifts-ID.');
        }
        $companies = $this->table('tenant_companies');
        if ($companies === null) {
            throw new RuntimeException('Tabellen tenant_companies er ikke tilgjengelig.');
        }
        $stmt = $this->db->prepare('SELECT 1 FROM ' . $this->quote($companies) . ' WHERE ' . $this->quote('id') . ' = ?');
        $stmt->execute([$companyId]);
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException('Bedriften finnes ikke.');
        }
    }

    private function categoryMeta(string $category): array
    {
        return match ($category) {
            'services' => [
                'table' => $this->table('reservation_services'),
                'label' => 'Tjenester',
                'title_cols' => ['service_name', 'name'],
                'amount_cols' => ['price'],
                'date_cols' => ['created_at', 'updated_at'],
                'product_types' => ['service', 'reservation'],
            ],
            'products' => [
                'table' => $this->table('sales_products'),
                'label' => 'Produkter',
                'title_cols' => ['name', 'product_name'],
                'amount_cols' => ['selling_price', 'price'],
                'date_cols' => ['created_at', 'updated_at'],
                'product_types' => ['product'],
            ],
            'memberships' => [
                'table' => $this->table('membership_plans'),
                'label' => 'Medlemskap',
                'title_cols' => ['name', 'plan_name'],
                'amount_cols' => ['price'],
                'date_cols' => ['created_at', 'updated_at'],
                'product_types' => ['membership'],
            ],
            'rentals' => [
                'table' => $this->table('rental_objects', 'rental_object'),
                'label' => 'Utleie',
                'title_cols' => ['object_name', 'name'],
                'amount_cols' => ['rental_price', 'price'],
                'date_cols' => ['created_at', 'updated_at'],
                'product_types' => ['rental'],
            ],
            'orders' => [
                'table' => $this->table('sales_orders'),
                'label' => 'Ordrer',
                'title_cols' => ['order_number', 'id'],
                'amount_cols' => ['total_amount', 'subtotal'],
                'date_cols' => ['order_date', 'created_at', 'updated_at'],
                'product_types' => [],
            ],
            'ledger_cash' => [
                'table' => $this->table('unified_ledger'),
                'label' => 'Unified Ledger (kontant)',
                'title_cols' => ['item_name', 'order_id'],
                'amount_cols' => ['selling_price'],
                'date_cols' => ['transaction_date', 'created_at'],
                'product_types' => [],
            ],
            default => throw new InvalidArgumentException('Ugyldig kategori for datarydding.'),
        };
    }

    private function cashCondition(string $table): string
    {
        $methodCol = $this->col($table, 'payment_method');
        if ($methodCol === null) {
            return '1 = 0';
        }
        $quoted = $this->quote($methodCol);
        return "LOWER(TRIM(COALESCE({$quoted}, ''))) IN ('cash', 'kontant')";
    }

    public function overview(string $companyId): array
    {
        $this->assertCompanyExists($companyId);
        $categories = [];
        foreach (self::CATEGORIES as $category) {
            $categories[$category] = $this->loadCategoryOverview($companyId, $category);
        }
        return [
            'company_id' => $companyId,
            'categories' => $categories,
        ];
    }

    private function loadCategoryOverview(string $companyId, string $category): array
    {
        $meta = $this->categoryMeta($category);
        $table = $meta['table'];
        if ($table === null) {
            return [
                'available' => false,
                'label' => $meta['label'],
                'count' => 0,
                'truncated' => false,
                'items' => [],
            ];
        }
        $idCol = $this->col($table, 'id');
        $companyCol = $this->col($table, 'company_id');
        if ($idCol === null || $companyCol === null) {
            return [
                'available' => false,
                'label' => $meta['label'],
                'count' => 0,
                'truncated' => false,
                'items' => [],
            ];
        }

        $where = $this->quote($companyCol) . ' = ?';
        if ($category === 'ledger_cash') {
            $where .= ' AND ' . $this->cashCondition($table);
        }

        $countStmt = $this->db->prepare('SELECT COUNT(*) FROM ' . $this->quote($table) . ' WHERE ' . $where);
        $countStmt->execute([$companyId]);
        $totalCount = (int)$countStmt->fetchColumn();

        $selectCols = [$idCol => 'id'];
        $titleCol = $this->col($table, ...$meta['title_cols']);
        if ($titleCol !== null) {
            $selectCols[$titleCol] = 'title';
        }
        $amountCol = $this->col($table, ...$meta['amount_cols']);
        if ($amountCol !== null) {
            $selectCols[$amountCol] = 'amount';
        }
        $dateCol = $this->col($table, ...$meta['date_cols']);
        if ($dateCol !== null) {
            $selectCols[$dateCol] = 'date_value';
        }

        $extraAliases = [
            'sku', 'plan_code', 'billing_cycle', 'duration_minutes', 'category',
            'is_active', 'is_available', 'status', 'payment_status', 'payment_method',
            'currency', 'order_id', 'module_source', 'item_type', 'quantity', 'customer_name',
        ];
        foreach ($extraAliases as $alias) {
            $actual = $this->col($table, $alias);
            if ($actual !== null && !isset($selectCols[$actual])) {
                $selectCols[$actual] = $alias;
            }
        }

        $selectSql = [];
        foreach ($selectCols as $actual => $alias) {
            $selectSql[] = $this->quote($actual) . ' AS ' . $this->quote($alias);
        }
        $orderBy = $dateCol !== null
            ? $this->quote($dateCol) . ' DESC, ' . $this->quote($idCol) . ' DESC'
            : $this->quote($idCol) . ' DESC';

        $sql = 'SELECT ' . implode(', ', $selectSql)
            . ' FROM ' . $this->quote($table)
            . ' WHERE ' . $where
            . ' ORDER BY ' . $orderBy
            . ' LIMIT ' . self::MAX_ITEMS;
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$companyId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->formatItem($category, $row);
        }

        return [
            'available' => true,
            'label' => $meta['label'],
            'count' => $totalCount,
            'truncated' => $totalCount > self::MAX_ITEMS,
            'items' => $items,
        ];
    }

    private function formatItem(string $category, array $row): array
    {
        $currency = !empty($row['currency']) ? (string)$row['currency'] : 'NOK';
        $subtitleParts = [];
        $statusLabel = '';

        switch ($category) {
            case 'services':
                if (isset($row['duration_minutes']) && $row['duration_minutes'] !== null) {
                    $subtitleParts[] = (int)$row['duration_minutes'] . ' min';
                }
                if (array_key_exists('is_active', $row)) {
                    $statusLabel = (int)$row['is_active'] === 1 ? 'Aktiv' : 'Inaktiv';
                }
                break;

            case 'products':
                if (!empty($row['sku'])) {
                    $subtitleParts[] = 'SKU: ' . $row['sku'];
                }
                if (array_key_exists('is_active', $row)) {
                    $statusLabel = (int)$row['is_active'] === 1 ? 'Aktiv' : 'Inaktiv';
                }
                break;

            case 'memberships':
                if (!empty($row['plan_code'])) {
                    $subtitleParts[] = 'Kode: ' . $row['plan_code'];
                }
                if (!empty($row['billing_cycle'])) {
                    $subtitleParts[] = (string)$row['billing_cycle'];
                }
                if (array_key_exists('is_active', $row)) {
                    $statusLabel = (int)$row['is_active'] === 1 ? 'Aktiv' : 'Inaktiv';
                }
                break;

            case 'rentals':
                if (!empty($row['category'])) {
                    $subtitleParts[] = (string)$row['category'];
                }
                if (array_key_exists('is_available', $row)) {
                    $subtitleParts[] = (int)$row['is_available'] === 1 ? 'Tilgjengelig' : 'Utilgjengelig';
                }
                if (array_key_exists('is_active', $row)) {
                    $statusLabel = (int)$row['is_active'] === 1 ? 'Aktiv' : 'Inaktiv';
                }
                break;

            case 'orders':
                if (!empty($row['payment_status'])) {
                    $subtitleParts[] = 'Betaling: ' . $row['payment_status'];
                }
                $statusLabel = !empty($row['status']) ? (string)$row['status'] : 'ukjent';
                break;

            case 'ledger_cash':
                if (!empty($row['order_id'])) {
                    $subtitleParts[] = 'Ordre: ' . $row['order_id'];
                }
                if (!empty($row['module_source'])) {
                    $subtitleParts[] = (string)$row['module_source'];
                }
                if (!empty($row['customer_name'])) {
                    $subtitleParts[] = (string)$row['customer_name'];
                }
                if (isset($row['quantity']) && (int)$row['quantity'] > 1) {
                    $subtitleParts[] = 'Antall: ' . (int)$row['quantity'];
                }
                $method = !empty($row['payment_method']) ? (string)$row['payment_method'] : 'kontant';
                $statusLabel = $method . (!empty($row['status']) ? ' · ' . $row['status'] : '');
                break;
        }

        return [
            'id' => (string)$row['id'],
            'title' => (string)($row['title'] ?? $row['id']),
            'subtitle' => implode(' · ', $subtitleParts),
            'amount' => isset($row['amount']) && $row['amount'] !== null ? (float)$row['amount'] : null,
            'currency' => $currency,
            'status' => $statusLabel,
            'date' => isset($row['date_value']) && $row['date_value'] !== null ? (string)$row['date_value'] : null,
        ];
    }

    /**
     * Permanently deletes selected or all records in one category, or all catalog
     * categories ('all_catalog': services, products, memberships, rentals).
     */
    public function delete(string $companyId, string $category, string $mode, array $ids = []): array
    {
        $this->assertCompanyExists($companyId);
        if (!in_array($mode, ['selected', 'all'], true)) {
            throw new InvalidArgumentException('Ugyldig slettemodus.');
        }

        if ($category === 'all_catalog') {
            if ($mode !== 'all') {
                throw new InvalidArgumentException('Samlet sletting støtter bare modus "all".');
            }
            $ownTx = !$this->db->inTransaction();
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            try {
                $totals = ['deleted' => 0, 'related_deleted' => 0, 'by_category' => []];
                foreach (self::CATALOG_CATEGORIES as $cat) {
                    $res = $this->deleteCategoryInTransaction($companyId, $cat, 'all', []);
                    $totals['deleted'] += $res['deleted'];
                    $totals['related_deleted'] += $res['related_deleted'];
                    $totals['by_category'][$cat] = $res['deleted'];
                }
                if ($ownTx) {
                    $this->db->commit();
                }
                return [
                    'category' => 'all_catalog',
                    'mode' => 'all',
                    'deleted' => $totals['deleted'],
                    'related_deleted' => $totals['related_deleted'],
                    'by_category' => $totals['by_category'],
                ];
            } catch (Throwable $e) {
                if ($ownTx && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $e;
            }
        }

        if (!in_array($category, self::CATEGORIES, true)) {
            throw new InvalidArgumentException('Ugyldig kategori for datarydding.');
        }

        $cleanIds = [];
        if ($mode === 'selected') {
            foreach ($ids as $id) {
                if (!is_string($id) && !is_int($id)) {
                    throw new InvalidArgumentException('Ugyldig ID i utvalget.');
                }
                $trimmed = trim((string)$id);
                if ($trimmed === '' || strlen($trimmed) > 64) {
                    throw new InvalidArgumentException('Ugyldig ID i utvalget.');
                }
                $cleanIds[$trimmed] = $trimmed;
            }
            $cleanIds = array_values($cleanIds);
            if ($cleanIds === []) {
                throw new InvalidArgumentException('Velg minst én oppføring som skal slettes.');
            }
            if (count($cleanIds) > self::MAX_ITEMS) {
                throw new InvalidArgumentException('For mange valgte oppføringer i én forespørsel.');
            }
        }

        $ownTx = !$this->db->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }
        try {
            $result = $this->deleteCategoryInTransaction($companyId, $category, $mode, $cleanIds);
            if ($ownTx) {
                $this->db->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($ownTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function deleteCategoryInTransaction(string $companyId, string $category, string $mode, array $selectedIds): array
    {
        $meta = $this->categoryMeta($category);
        $table = $meta['table'];
        if ($table === null) {
            return ['category' => $category, 'mode' => $mode, 'deleted' => 0, 'related_deleted' => 0];
        }
        $idCol = $this->col($table, 'id');
        $companyCol = $this->col($table, 'company_id');
        if ($idCol === null || $companyCol === null) {
            return ['category' => $category, 'mode' => $mode, 'deleted' => 0, 'related_deleted' => 0];
        }

        $outputCol = $this->col($table, 'output_product_id');
        $select = $this->quote($idCol) . ' AS id'
            . ($outputCol !== null ? ', ' . $this->quote($outputCol) . ' AS output_product_id' : '');

        $where = $this->quote($companyCol) . ' = ?';
        $params = [$companyId];
        if ($category === 'ledger_cash') {
            $where .= ' AND ' . $this->cashCondition($table);
        }
        if ($mode === 'selected') {
            $placeholders = implode(', ', array_fill(0, count($selectedIds), '?'));
            $where .= ' AND ' . $this->quote($idCol) . " IN ({$placeholders})";
            $params = array_merge($params, $selectedIds);
        }

        $stmt = $this->db->prepare('SELECT ' . $select . ' FROM ' . $this->quote($table) . ' WHERE ' . $where);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return ['category' => $category, 'mode' => $mode, 'deleted' => 0, 'related_deleted' => 0];
        }

        $targetIds = array_values(array_unique(array_map(static fn($r) => (string)$r['id'], $rows)));
        $outputIds = [];
        foreach ($rows as $row) {
            if (!empty($row['output_product_id'])) {
                $outputIds[(string)$row['output_product_id']] = (string)$row['output_product_id'];
            }
        }
        $outputIds = array_values($outputIds);

        $relatedDeleted = 0;

        switch ($category) {
            case 'services':
                $relatedDeleted += $this->deleteByForeignKey('reservation_service_bookings', 'service_id', $targetIds);
                break;

            case 'products':
                $relatedDeleted += $this->deleteByForeignKey('sales_products_stock', 'product_id', $targetIds);
                $relatedDeleted += $this->deleteByForeignKey('sales_transactions', 'sales_product_id', $targetIds, $companyId);
                $this->nullifyForeignKey('sales_orders_items', 'product_id', $targetIds);
                break;

            case 'memberships':
                $relatedDeleted += $this->deleteByForeignKey('membership_members', 'membership_plan_id', $targetIds, $companyId);
                break;

            case 'rentals':
                $relatedDeleted += $this->deleteByForeignKey('rental_schedule', 'rental_object_id', $targetIds, $companyId);
                $relatedDeleted += $this->deleteByForeignKey('rental_bookings', 'rental_object_id', $targetIds, $companyId);
                break;

            case 'orders':
                $relatedDeleted += $this->deleteByForeignKey('sales_orders_items', 'order_id', $targetIds);
                break;

            case 'ledger_cash':
                break;
        }

        // Delete parent rows in chunks to stay well below bind-parameter limits.
        $deleted = 0;
        foreach (array_chunk($targetIds, 200) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            $delWhere = $this->quote($companyCol) . ' = ? AND ' . $this->quote($idCol) . " IN ({$placeholders})";
            if ($category === 'ledger_cash') {
                $delWhere .= ' AND ' . $this->cashCondition($table);
            }
            $delStmt = $this->db->prepare('DELETE FROM ' . $this->quote($table) . ' WHERE ' . $delWhere);
            $delStmt->execute(array_merge([$companyId], $chunk));
            $deleted += $delStmt->rowCount();
        }

        if ($meta['product_types'] !== []) {
            $relatedDeleted += $this->deleteOutputProducts($companyId, $meta['product_types'], $targetIds, $outputIds);
        }

        return [
            'category' => $category,
            'mode' => $mode,
            'deleted' => $deleted,
            'related_deleted' => $relatedDeleted,
        ];
    }

    private function deleteByForeignKey(string $tableName, string $fkColumn, array $ids, ?string $companyId = null): int
    {
        $table = $this->table($tableName);
        if ($table === null || $ids === []) {
            return 0;
        }
        $fk = $this->col($table, $fkColumn);
        if ($fk === null) {
            return 0;
        }
        $companyCol = $companyId !== null ? $this->col($table, 'company_id') : null;
        $deleted = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            $where = $this->quote($fk) . " IN ({$placeholders})";
            $params = $chunk;
            if ($companyCol !== null) {
                $where = $this->quote($companyCol) . ' = ? AND ' . $where;
                array_unshift($params, $companyId);
            }
            $stmt = $this->db->prepare('DELETE FROM ' . $this->quote($table) . ' WHERE ' . $where);
            $stmt->execute($params);
            $deleted += $stmt->rowCount();
        }
        return $deleted;
    }

    private function nullifyForeignKey(string $tableName, string $fkColumn, array $ids): void
    {
        $table = $this->table($tableName);
        if ($table === null || $ids === []) {
            return;
        }
        $fk = $this->col($table, $fkColumn);
        if ($fk === null) {
            return;
        }
        foreach (array_chunk($ids, 200) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            $stmt = $this->db->prepare('UPDATE ' . $this->quote($table) . ' SET ' . $this->quote($fk) . ' = NULL WHERE ' . $this->quote($fk) . " IN ({$placeholders})");
            $stmt->execute($chunk);
        }
    }

    private function deleteOutputProducts(string $companyId, array $productTypes, array $productIds, array $outputIds): int
    {
        $table = $this->table('output_products');
        if ($table === null) {
            return 0;
        }
        $idCol = $this->col($table, 'id');
        $companyCol = $this->col($table, 'company_id');
        if ($idCol === null || $companyCol === null) {
            return 0;
        }

        $matchedIds = [];
        foreach ($outputIds as $oid) {
            $matchedIds[$oid] = $oid;
        }

        $typeCol = $this->col($table, 'product_type');
        $productCol = $this->col($table, 'product_id');
        if ($typeCol !== null && $productCol !== null && $productIds !== []) {
            $typePlaceholders = implode(', ', array_fill(0, count($productTypes), '?'));
            foreach (array_chunk($productIds, 200) as $chunk) {
                $idPlaceholders = implode(', ', array_fill(0, count($chunk), '?'));
                $stmt = $this->db->prepare(
                    'SELECT ' . $this->quote($idCol)
                    . ' FROM ' . $this->quote($table)
                    . ' WHERE ' . $this->quote($companyCol) . ' = ?'
                    . ' AND ' . $this->quote($typeCol) . " IN ({$typePlaceholders})"
                    . ' AND ' . $this->quote($productCol) . " IN ({$idPlaceholders})"
                );
                $stmt->execute(array_merge([$companyId], $productTypes, $chunk));
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $foundId) {
                    $matchedIds[(string)$foundId] = (string)$foundId;
                }
            }
        }

        $allOutputIds = array_values($matchedIds);
        if ($allOutputIds === []) {
            return 0;
        }

        $deleted = 0;
        $deleted += $this->deleteByForeignKey('sales_cart', 'output_product_id', $allOutputIds, $companyId);
        foreach (array_chunk($allOutputIds, 200) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            $stmt = $this->db->prepare(
                'DELETE FROM ' . $this->quote($table)
                . ' WHERE ' . $this->quote($companyCol) . ' = ?'
                . ' AND ' . $this->quote($idCol) . " IN ({$placeholders})"
            );
            $stmt->execute(array_merge([$companyId], $chunk));
            $deleted += $stmt->rowCount();
        }
        return $deleted;
    }
}
