<?php
// 1. 資料庫連線設定
$host = 'localhost';
$db   = 'migrant_db';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     die("資料庫連線失敗: " . $e->getMessage());
}

// --- [功能] 匯出 Excel ---
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    $filename = "移工名冊_" . date('Ymd') . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=$filename");
    echo "\xEF\xBB\xBF"; 
    $search = $_GET['search'] ?? '';
    if ($search) {
        $stmt = $pdo->prepare("SELECT name, nationality, arc_expiry, health_status FROM workers WHERE name LIKE ? OR nationality LIKE ?");
        $stmt->execute(["%$search%", "%$search%"]);
    } else {
        $stmt = $pdo->query("SELECT name, nationality, arc_expiry, health_status FROM workers");
    }
    echo "<table border='1'><tr><th>姓名</th><th>國籍</th><th>ARC 效期</th><th>健康狀態</th></tr>";
    while ($row = $stmt->fetch()) {
        echo "<tr><td>{$row['name']}</td><td>{$row['nationality']}</td><td>{$row['arc_expiry']}</td><td>{$row['health_status']}</td></tr>";
    }
    echo "</table>";
    exit;
}

// --- [功能] 處理 新增(add) 或 編輯(edit) ---
if (isset($_POST['action'])) {
    if ($_POST['action'] == 'add') {
        $sql = "INSERT INTO workers (name, nationality, arc_expiry, health_status) VALUES (?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$_POST['name'], $_POST['nationality'], $_POST['arc_expiry'], $_POST['health_status']]);
    } elseif ($_POST['action'] == 'edit') {
        $sql = "UPDATE workers SET name = ?, nationality = ?, arc_expiry = ?, health_status = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$_POST['name'], $_POST['nationality'], $_POST['arc_expiry'], $_POST['health_status'], $_POST['id']]);
    }
    header("Location: index.php");
    exit;
}

// --- [功能] 處理刪除 ---
if (isset($_GET['delete'])) {
    $sql = "DELETE FROM workers WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_GET['delete']]);
    header("Location: index.php");
    exit;
}

// --- [查詢] 讀取資料與搜尋 ---
$search = $_GET['search'] ?? '';
if ($search) {
    $sql = "SELECT * FROM workers WHERE name LIKE ? OR nationality LIKE ? ORDER BY arc_expiry ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(["%$search%", "%$search%"]);
} else {
    $sql = "SELECT * FROM workers ORDER BY arc_expiry ASC";
    $stmt = $pdo->query($sql);
}
$workers = $stmt->fetchAll();
$totalWorkers = $pdo->query("SELECT COUNT(*) FROM workers")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>移工管理系統 | CRUD+Export</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --primary-color: #2c3e50; --accent-color: #3498db; --warning-color: #e74c3c; --success-color: #27ae60; --bg-color: #f4f7f6; }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', "Microsoft JhengHei", sans-serif; }
        body { background-color: var(--bg-color); display: flex; min-height: 100vh; }
        .sidebar { width: 250px; background: var(--primary-color); color: white; display: flex; flex-direction: column; }
        .sidebar h2 { padding: 20px; text-align: center; border-bottom: 1px solid #3e4f5f; }
        .nav-menu { flex-grow: 1; list-style: none; padding: 10px; }
        .nav-menu li { padding: 15px; cursor: pointer; border-radius: 4px; }
        .nav-menu li:hover { background: var(--accent-color); }
        .main-content { flex-grow: 1; padding: 20px; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .data-table-container { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
        .btn { padding: 8px 12px; border: none; border-radius: 4px; cursor: pointer; color: white; text-decoration: none; font-size: 0.9rem; display: inline-block; }
        .btn-add { background: var(--success-color); }
        .btn-edit { background: var(--accent-color); padding: 5px 10px; font-size: 0.8rem; }
        .btn-del { background: var(--warning-color); padding: 5px 10px; font-size: 0.8rem; }
        .btn-excel { background: #1D6F42; }
        .btn-print { background: #607D8B; }
        #workerModal { display: none; position: fixed; z-index: 100; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); }
        .modal-content { background: white; margin: 10% auto; padding: 20px; width: 400px; border-radius: 8px; position: relative; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input, .form-group select { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; }
        @media print { .sidebar, .no-print, .btn { display: none !important; } body { background: white; } table { border: 1px solid #000; } }
    </style>
</head>
<body>

    <div class="sidebar no-print">
        <h2>MWMS 系統</h2>
        <ul class="nav-menu">
            <li><i class="fas fa-users"></i> 移工資料管理</li>
            <li><i class="fas fa-cog"></i> 系統設定</li>
        </ul>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <h1>移工管理 (共 <?php echo $totalWorkers; ?> 人)</h1>
            <div class="no-print" style="display:flex; gap:10px;">
                <a href="?export=excel&search=<?php echo urlencode($search); ?>" class="btn btn-excel"><i class="fas fa-file-excel"></i> 匯出</a>
                <button onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> 列印</button>
                <button class="btn btn-add" onclick="openModal('add')">+ 新增移工</button>
            </div>
        </div>

        <div class="data-table-container">
            <form method="GET" class="no-print" style="margin-bottom: 15px; display: flex; gap: 10px;">
                <input type="text" name="search" placeholder="搜尋姓名或國籍..." value="<?php echo htmlspecialchars($search); ?>" style="padding:8px; border:1px solid #ddd; border-radius:4px; flex:1;">
                <button type="submit" class="btn" style="background:var(--primary-color)">搜尋</button>
            </form>

            <table>
                <thead>
                    <tr>
                        <th>姓名</th>
                        <th>國籍</th>
                        <th>ARC 效期</th>
                        <th>健康狀態</th>
                        <th class="no-print">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($workers as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['name']); ?></td>
                        <td><?php echo htmlspecialchars($row['nationality']); ?></td>
                        <td><?php echo htmlspecialchars($row['arc_expiry']); ?></td>
                        <td><?php echo htmlspecialchars($row['health_status']); ?></td>
                        <td class="no-print">
                            <button class="btn btn-edit" onclick='openModal("edit", <?php echo json_encode($row); ?>)'>編輯</button>
                            <a href="?delete=<?php echo $row['id']; ?>" class="btn btn-del" onclick="return confirm('確定刪除？')">刪除</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="workerModal">
        <div class="modal-content">
            <h3 id="modalTitle">新增移工資料</h3>
            <form id="workerForm" method="POST" action="index.php" style="margin-top:15px;">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="workerId">
                
                <div class="form-group">
                    <label>姓名</label>
                    <input type="text" name="name" id="field_name" required>
                </div>
                <div class="form-group">
                    <label>國籍</label>
                    <select name="nationality" id="field_nationality">
                        <option value="越南">越南</option>
                        <option value="印尼">印尼</option>
                        <option value="泰國">泰國</option>
                        <option value="菲律賓">菲律賓</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>ARC 效期</label>
                    <input type="date" name="arc_expiry" id="field_arc_expiry" required>
                </div>
                <div class="form-group">
                    <label>健康狀態</label>
                    <select name="health_status" id="field_health_status">
                        <option value="正常">正常</option>
                        <option value="即將到期">即將到期</option>
                        <option value="異常">異常</option>
                    </select>
                </div>
                <div style="text-align:right; margin-top:20px;">
                    <button type="button" class="btn btn-del" onclick="closeModal()">取消</button>
                    <button type="submit" class="btn btn-add" id="submitBtn">儲存</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(mode, data = null) {
            const modal = document.getElementById('workerModal');
            const title = document.getElementById('modalTitle');
            const action = document.getElementById('formAction');
            const form = document.getElementById('workerForm');

            if (mode === 'edit' && data) {
                title.innerText = "編輯移工資料";
                action.value = "edit";
                document.getElementById('workerId').value = data.id;
                document.getElementById('field_name').value = data.name;
                document.getElementById('field_nationality').value = data.nationality;
                document.getElementById('field_arc_expiry').value = data.arc_expiry;
                document.getElementById('field_health_status').value = data.health_status;
            } else {
                title.innerText = "新增移工資料";
                action.value = "add";
                form.reset(); // 清空表單
            }
            modal.style.display = 'block';
        }

        function closeModal() {
            document.getElementById('workerModal').style.display = 'none';
        }

        // 點擊 Modal 以外的地方自動關閉
        window.onclick = function(event) {
            let modal = document.getElementById('workerModal');
            if (event.target == modal) closeModal();
        }
    </script>

</body>
</html>