<?php
declare(strict_types=1);

function db(): PDO {
    static $connection = null;
    if ($connection instanceof PDO) return $connection;
    $connection = new PDO('sqlite:/var/www/data/inventory.sqlite');
    $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $connection->exec('PRAGMA busy_timeout=5000; PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
    $connection->exec('CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY AUTOINCREMENT, sku TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL, quantity INTEGER NOT NULL CHECK(quantity >= 0),
        minimum INTEGER NOT NULL CHECK(minimum >= 0),
        lead_days INTEGER NOT NULL CHECK(lead_days >= 1),
        baseline REAL NOT NULL CHECK(baseline >= 0)
    );
    CREATE TABLE IF NOT EXISTS sales (
        id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL REFERENCES products(id),
        quantity INTEGER NOT NULL CHECK(quantity > 0), sold_at TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS movements (
        id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL REFERENCES products(id),
        delta INTEGER NOT NULL, note TEXT NOT NULL, created_at TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);');

    // Clearly identified sample data for a first-run demonstration.
    $seeded = $connection->query("SELECT value FROM settings WHERE key='seeded'")->fetchColumn();
    if (!$seeded) {
        $connection->beginTransaction();
        try {
            $items = [
                ['USB-16', '16 GB USB Drive', 13, 8, 4, 1.3],
                ['MOUSE-01', 'Wireless Mouse', 6, 7, 5, 1.0],
                ['KEY-01', 'Mechanical Keyboard', 4, 5, 7, 0.6],
                ['HDMI-02', 'HDMI Cable', 21, 8, 3, 0.8],
            ];
            $insert = $connection->prepare('INSERT INTO products(sku,name,quantity,minimum,lead_days,baseline) VALUES(?,?,?,?,?,?)');
            $sale = $connection->prepare('INSERT INTO sales(product_id,quantity,sold_at) VALUES(?,?,?)');
            foreach ($items as $item) {
                $insert->execute($item);
                $id = (int)$connection->lastInsertId();
                for ($day = 1; $day <= 30; $day++) {
                    $quantity = ($day % 4 === 0 ? 2 : 1);
                    if ($item[0] === 'KEY-01' && $day % 3 !== 0) continue;
                    if ($item[0] === 'HDMI-02' && $day % 2 !== 0) continue;
                    $date = (new DateTimeImmutable('today', new DateTimeZone('UTC')))
                        ->modify("-$day days")->format('Y-m-d\TH:i:s\Z');
                    $sale->execute([$id, $quantity, $date]);
                }
            }
            $connection->exec("INSERT INTO settings(key,value) VALUES('seeded','1')");
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
    return $connection;
}

function recommendations(): array {
    $db = db();
    $products = $db->query('SELECT * FROM products ORDER BY name')->fetchAll();
    $since = (new DateTimeImmutable('today', new DateTimeZone('UTC')))->modify('-30 days');
    $stmt = $db->prepare('SELECT quantity, sold_at FROM sales WHERE product_id=? AND sold_at>=?');
    foreach ($products as &$p) {
        $stmt->execute([$p['id'], $since->format('Y-m-d\TH:i:s\Z')]);
        $days = array_fill(0, 30, 0);
        foreach ($stmt->fetchAll() as $sale) {
            $age = (int)$since->diff(new DateTimeImmutable($sale['sold_at']))->days;
            if ($age >= 0 && $age < 30) $days[$age] += (int)$sale['quantity'];
        }
        $recent = array_sum(array_slice($days, 23, 7)) / 7;
        $overall = array_sum($days) / 30;
        $observed = array_sum($days) > 0;
        $rate = $observed ? 0.65 * $recent + 0.35 * $overall : (float)$p['baseline'];
        $variance = 0.0;
        foreach ($days as $count) $variance += ($count - $overall) ** 2;
        $stddev = $observed ? sqrt($variance / 30) : max(0.2, $rate * 0.25);
        $lead = (int)$p['lead_days'];
        $safety = ceil(1.65 * $stddev * sqrt($lead));
        $reorder = max((int)$p['minimum'], (int)ceil($rate * $lead + $safety));
        $target = max($reorder, (int)ceil($rate * ($lead + 7) + $safety));
        $p['daily_demand'] = round($rate, 2);
        $p['reorder_point'] = $reorder;
        $p['suggested_order'] = (int)$p['quantity'] <= $reorder ? max(1, $target - (int)$p['quantity']) : 0;
        $p['days_left'] = $rate > 0 ? round((int)$p['quantity'] / $rate, 1) : null;
        $p['status'] = (int)$p['quantity'] <= $reorder ? 'Restock' : 'Healthy';
        $p['reason'] = sprintf('%.2f units/day forecast; %d-day supplier lead time; %d units safety stock.', $rate, $lead, $safety);
        $p['id'] = (int)$p['id'];
        $p['quantity'] = (int)$p['quantity'];
        $p['minimum'] = (int)$p['minimum'];
        $p['lead_days'] = $lead;
        $p['baseline'] = (float)$p['baseline'];
    }
    return $products;
}

function recent_movements(): array {
    return db()->query('SELECT m.delta,m.note,m.created_at,p.name FROM movements m JOIN products p ON p.id=m.product_id ORDER BY m.id DESC LIMIT 8')->fetchAll();
}

function change_quantity(int $id, int $delta, string $note, bool $sale = false): void {
    $db = db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $stmt = $db->prepare('UPDATE products SET quantity=quantity+? WHERE id=? AND quantity+?>=0');
        $stmt->execute([$delta, $id, $delta]);
        if ($stmt->rowCount() !== 1) throw new DomainException('Product not found or insufficient stock.');
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $db->prepare('INSERT INTO movements(product_id,delta,note,created_at) VALUES(?,?,?,?)')->execute([$id, $delta, $note, $now]);
        if ($sale) $db->prepare('INSERT INTO sales(product_id,quantity,sold_at) VALUES(?,?,?)')->execute([$id, -$delta, $now]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
