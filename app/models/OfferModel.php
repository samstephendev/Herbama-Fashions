<?php
/**
 * OfferModel — Heramba Fashion
 * ==============================
 * Manages promotional offers, discount codes, and admin CRUD.
 */

declare(strict_types=1);

class OfferModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = db();
    }

    /** Admin: list all offers. */
    public function adminList(): array
    {
        $stmt = $this->db->query('SELECT * FROM offers ORDER BY created_at DESC');
        return $stmt->fetchAll();
    }

    /** Find by ID. */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM offers WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Admin: create an offer. */
    public function createOffer(array $data, int $adminId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO offers 
             (title, code, type, value, min_order_value, max_discount, applies_to, applies_to_id, usage_limit, starts_at, ends_at, is_active)
             VALUES (:title, :code, :type, :val, :min, :max, :app, :app_id, :ulimit, :starts, :ends, :active)'
        );
        $stmt->execute([
            ':title'   => $data['title'],
            ':code'    => !empty($data['code']) ? strtoupper(trim($data['code'])) : null,
            ':type'    => $data['type'] ?? 'percent',
            ':val'     => (float)$data['value'],
            ':min'     => (float)($data['min_order_value'] ?? 0),
            ':max'     => !empty($data['max_discount']) ? (float)$data['max_discount'] : null,
            ':app'     => $data['applies_to'] ?? 'all',
            ':app_id'  => !empty($data['applies_to_id']) ? (int)$data['applies_to_id'] : null,
            ':ulimit'  => !empty($data['usage_limit']) ? (int)$data['usage_limit'] : null,
            ':starts'  => !empty($data['starts_at']) ? $data['starts_at'] : null,
            ':ends'    => !empty($data['ends_at']) ? $data['ends_at'] : null,
            ':active'  => (int)($data['is_active'] ?? 1),
        ]);
        $id = (int) $this->db->lastInsertId();
        db_audit_log('OFFER_CREATED', ['offer_id' => $id, 'title' => $data['title']], $adminId, 'offers', $id);
        return $id;
    }

    /** Admin: update an offer. */
    public function updateOffer(int $id, array $data, int $adminId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE offers 
             SET title = :title, code = :code, type = :type, value = :val, min_order_value = :min,
                 max_discount = :max, applies_to = :app, applies_to_id = :app_id, usage_limit = :ulimit, starts_at = :starts,
                 ends_at = :ends, is_active = :active
             WHERE id = :id'
        );
        $ok = $stmt->execute([
            ':title'   => $data['title'],
            ':code'    => !empty($data['code']) ? strtoupper(trim($data['code'])) : null,
            ':type'    => $data['type'] ?? 'percent',
            ':val'     => (float)$data['value'],
            ':min'     => (float)($data['min_order_value'] ?? 0),
            ':max'     => !empty($data['max_discount']) ? (float)$data['max_discount'] : null,
            ':app'     => $data['applies_to'] ?? 'all',
            ':app_id'  => !empty($data['applies_to_id']) ? (int)$data['applies_to_id'] : null,
            ':ulimit'  => !empty($data['usage_limit']) ? (int)$data['usage_limit'] : null,
            ':starts'  => !empty($data['starts_at']) ? $data['starts_at'] : null,
            ':ends'    => !empty($data['ends_at']) ? $data['ends_at'] : null,
            ':active'  => (int)($data['is_active'] ?? 1),
            ':id'      => $id,
        ]);
        if ($ok) {
            db_audit_log('OFFER_UPDATED', ['offer_id' => $id], $adminId, 'offers', $id);
        }
        return $ok;
    }

    /** Admin: delete an offer. */
    public function deleteOffer(int $id, int $adminId): bool
    {
        $stmt = $this->db->prepare('DELETE FROM offers WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $ok = $stmt->rowCount() > 0;
        if ($ok) {
            db_audit_log('OFFER_DELETED', ['offer_id' => $id], $adminId, 'offers', $id);
        }
        return $ok;
    }

    // ══════════════════════════════════════════════════════════════════════════
    // Admin helpers: validation, pause/resume, target lists
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Validate and normalise the admin offer form.
     *
     * @return array{0: array, 1: string[]} [clean data, error messages]
     */
    public function validateForm(array $post, ?int $offerId = null): array
    {
        $errors = [];
        $str = static fn(string $k): string => is_string($post[$k] ?? null) ? trim($post[$k]) : '';

        $title = mb_substr(strip_tags($str('title')), 0, 200);
        $code  = strtoupper(preg_replace('/\s+/', '', $str('code')));
        $type  = $str('type');
        $value = is_numeric($post['value'] ?? null) ? round((float)$post['value'], 2) : 0.0;
        $min   = is_numeric($post['min_order_value'] ?? null) ? round((float)$post['min_order_value'], 2) : 0.0;
        $max   = is_numeric($post['max_discount'] ?? null) && (float)$post['max_discount'] > 0 ? round((float)$post['max_discount'], 2) : null;
        $limit = is_numeric($post['usage_limit'] ?? null) && (int)$post['usage_limit'] > 0 ? (int)$post['usage_limit'] : null;
        $start = $str('starts_at');
        $end   = $str('ends_at');

        if ($title === '') {
            $errors[] = 'Offer title is required.';
        }
        if (!in_array($type, ['percent', 'fixed_amount', 'free_shipping'], true)) {
            $errors[] = 'Choose a valid discount type.';
            $type = 'percent';
        }
        if ($code !== '' && !preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
            $errors[] = 'Coupon code must be 3–50 letters, numbers, - or _ (no spaces).';
        } elseif ($code !== '' && $this->codeExists($code, $offerId)) {
            $errors[] = "Coupon code {$code} is already used by another offer.";
        }
        if ($type === 'percent' && ($value <= 0 || $value > 100)) {
            $errors[] = 'Percentage discount must be between 1 and 100.';
        } elseif ($type === 'fixed_amount' && $value <= 0) {
            $errors[] = 'Fixed discount must be more than ₹0.';
        } elseif ($type === 'free_shipping') {
            $value = 0.0;
        }
        if ($min < 0) {
            $errors[] = 'Minimum order value cannot be negative.';
        }

        $validDate = static fn(string $d): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)
            && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
        if ($start !== '' && !$validDate($start)) {
            $errors[] = 'Start date is not valid.';
            $start = '';
        }
        if ($end !== '' && !$validDate($end)) {
            $errors[] = 'Expiry date is not valid.';
            $end = '';
        }
        if ($start !== '' && $end !== '' && $end < $start) {
            $errors[] = 'Expiry date must be on or after the start date.';
        }

        // Target: "all", "category:<id>" or "product:<id>"
        $appliesTo   = 'all';
        $appliesToId = null;
        $target = $str('target');
        if (preg_match('/^(category|product):(\d+)$/', $target, $m)) {
            $appliesTo   = $m[1];
            $appliesToId = (int)$m[2];
            $table = $appliesTo === 'category' ? 'categories' : 'products';
            $chk = $this->db->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
            $chk->execute([':id' => $appliesToId]);
            if (!$chk->fetch()) {
                $errors[] = 'The selected ' . $appliesTo . ' no longer exists.';
            }
        }

        return [[
            'title'           => $title,
            'code'            => $code !== '' ? $code : null,
            'type'            => $type,
            'value'           => $value,
            'min_order_value' => $min,
            'max_discount'    => $type === 'percent' ? $max : null,
            'applies_to'      => $appliesTo,
            'applies_to_id'   => $appliesToId,
            'usage_limit'     => $limit,
            // Dates are whole days: the offer runs from 00:00 on the start date
            // until 23:59:59 on the expiry date.
            'starts_at'       => $start !== '' ? $start . ' 00:00:00' : null,
            'ends_at'         => $end !== '' ? $end . ' 23:59:59' : null,
            'is_active'       => !empty($post['is_active']) ? 1 : 0,
        ], $errors];
    }

    /** Is this coupon code taken by another offer? */
    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        $stmt = $this->db->prepare('SELECT id FROM offers WHERE code = :code AND id != :id LIMIT 1');
        $stmt->execute([':code' => $code, ':id' => $exceptId ?? 0]);
        return (bool)$stmt->fetch();
    }

    /** Admin: pause or resume an offer. Returns the new state (true = active) or null if not found. */
    public function toggleActive(int $id, int $adminId): ?bool
    {
        $offer = $this->findById($id);
        if (!$offer) {
            return null;
        }
        $newState = (int)$offer['is_active'] === 1 ? 0 : 1;
        $this->db->prepare('UPDATE offers SET is_active = :a WHERE id = :id')
            ->execute([':a' => $newState, ':id' => $id]);
        db_audit_log($newState ? 'OFFER_RESUMED' : 'OFFER_PAUSED', ['offer_id' => $id], $adminId, 'offers', $id);
        return (bool)$newState;
    }

    /** Admin: categories and products an offer can target. */
    public function targetOptions(): array
    {
        $cats = $this->db->query(
            'SELECT c.id, c.name, p.name AS parent_name
             FROM categories c LEFT JOIN categories p ON c.parent_id = p.id
             ORDER BY COALESCE(p.name, c.name), c.parent_id IS NOT NULL, c.name'
        )->fetchAll();
        $prods = $this->db->query('SELECT id, name FROM products ORDER BY name')->fetchAll();
        return ['categories' => $cats, 'products' => $prods];
    }

    /** Human-readable name of an offer's target, for the admin list and the shop. */
    public function targetLabel(array $offer): string
    {
        $id = (int)($offer['applies_to_id'] ?? 0);
        if (($offer['applies_to'] ?? 'all') === 'category' && $id > 0) {
            $stmt = $this->db->prepare('SELECT name FROM categories WHERE id = :id');
            $stmt->execute([':id' => $id]);
            return 'Category: ' . ($stmt->fetchColumn() ?: 'removed');
        }
        if (($offer['applies_to'] ?? 'all') === 'product' && $id > 0) {
            $stmt = $this->db->prepare('SELECT name FROM products WHERE id = :id');
            $stmt->execute([':id' => $id]);
            return 'Product: ' . ($stmt->fetchColumn() ?: 'removed');
        }
        return 'Whole order';
    }

    // ══════════════════════════════════════════════════════════════════════════
    // Discount engine (used by checkout preview and OrderModel::createOrder)
    // ══════════════════════════════════════════════════════════════════════════

    private const LIVE_SQL = 'is_active = 1
                   AND (starts_at IS NULL OR starts_at <= NOW())
                   AND (ends_at IS NULL OR ends_at >= NOW())
                   AND (usage_limit IS NULL OR usage_count < usage_limit)';

    /**
     * Work out the best discount for a cart.
     *
     * @param array       $lines    [['product_id' => int, 'line_total' => float], ...] (available items only)
     * @param float       $subtotal Cart subtotal
     * @param float       $shipping Shipping charge for this order
     * @param string|null $code     Coupon code typed by the customer (optional)
     * @param bool        $lock     Lock offer rows (FOR UPDATE) — use inside the order transaction
     *
     * @return array{discount: float, offer: ?array, code_error: ?string, code_applied: bool}
     *   The bigger of the coupon (if valid) and the best automatic offer wins.
     */
    public function bestDiscount(array $lines, float $subtotal, float $shipping, ?string $code = null, bool $lock = false): array
    {
        $forUpdate = $lock ? ' FOR UPDATE' : '';
        $categories = $this->categoryMap(array_map(static fn($l) => (int)$l['product_id'], $lines));

        $best = ['discount' => 0.0, 'offer' => null, 'code_error' => null, 'code_applied' => false];

        // Automatic offers (no code)
        $autoStmt = $this->db->prepare('SELECT * FROM offers WHERE code IS NULL AND ' . self::LIVE_SQL . $forUpdate);
        $autoStmt->execute();
        $auto = $autoStmt->fetchAll();
        foreach ($auto as $offer) {
            $d = $this->discountFor($offer, $lines, $subtotal, $shipping, $categories);
            if ($d['amount'] > $best['discount']) {
                $best['discount'] = $d['amount'];
                $best['offer']    = $offer;
            }
        }

        // Coupon typed by the customer
        $code = strtoupper(trim((string)$code));
        if ($code !== '') {
            $stmt = $this->db->prepare('SELECT * FROM offers WHERE code = :code AND ' . self::LIVE_SQL . ' LIMIT 1' . $forUpdate);
            $stmt->execute([':code' => $code]);
            $coupon = $stmt->fetch();

            if (!$coupon) {
                $best['code_error'] = "Coupon {$code} is not valid or has expired.";
            } else {
                $d = $this->discountFor($coupon, $lines, $subtotal, $shipping, $categories);
                if ($d['error'] !== null) {
                    $best['code_error'] = $d['error'];
                } elseif ($d['amount'] >= $best['discount']) {
                    $best['discount']     = $d['amount'];
                    $best['offer']        = $coupon;
                    $best['code_applied'] = true;
                } else {
                    $best['code_error'] = "A better automatic offer is already applied, so {$code} was not used.";
                }
            }
        }

        $best['discount'] = round(min($best['discount'], $subtotal + $shipping), 2);
        return $best;
    }

    /**
     * Discount one offer gives this cart.
     *
     * @return array{amount: float, error: ?string}
     */
    private function discountFor(array $offer, array $lines, float $subtotal, float $shipping, array $categories): array
    {
        if ($subtotal < (float)$offer['min_order_value']) {
            return [
                'amount' => 0.0,
                'error'  => 'This coupon needs a minimum order of ₹' . number_format((float)$offer['min_order_value'], 2) . '.',
            ];
        }

        // Only the items the offer covers count towards the discount.
        $eligible = 0.0;
        $targetId = (int)($offer['applies_to_id'] ?? 0);
        foreach ($lines as $line) {
            $pid = (int)$line['product_id'];
            $ok = match ($offer['applies_to']) {
                'product'  => $pid === $targetId,
                'category' => isset($categories[$pid]) && in_array($targetId, $categories[$pid], true),
                default    => true,
            };
            if ($ok) {
                $eligible += (float)$line['line_total'];
            }
        }
        if ($eligible <= 0) {
            return ['amount' => 0.0, 'error' => 'This coupon does not apply to the items in your cart.'];
        }

        $amount = match ($offer['type']) {
            'percent'       => round($eligible * (float)$offer['value'] / 100, 2),
            'fixed_amount'  => min($eligible, (float)$offer['value']),
            'free_shipping' => $shipping,
            default         => 0.0,
        };
        if ($offer['type'] === 'percent' && $offer['max_discount'] !== null && $amount > (float)$offer['max_discount']) {
            $amount = (float)$offer['max_discount'];
        }
        if ($offer['type'] === 'free_shipping' && $shipping <= 0) {
            return ['amount' => 0.0, 'error' => 'Shipping is already free for this order.'];
        }

        return ['amount' => round(max(0.0, $amount), 2), 'error' => null];
    }

    /** product_id => [its category id, that category's parent id] */
    private function categoryMap(array $productIds): array
    {
        $productIds = array_values(array_unique(array_filter($productIds)));
        if (empty($productIds)) {
            return [];
        }
        $in = implode(',', array_fill(0, count($productIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT p.id, p.category_id, c.parent_id
             FROM products p LEFT JOIN categories c ON p.category_id = c.id
             WHERE p.id IN ({$in})"
        );
        $stmt->execute($productIds);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['id']] = array_values(array_filter([(int)$row['category_id'], (int)$row['parent_id']]));
        }
        return $map;
    }
}
