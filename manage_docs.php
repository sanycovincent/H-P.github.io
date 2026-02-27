<?php
require 'db.php';
session_start();
if (!isset($_SESSION['user'])) { header("Location: login.php"); exit; }

$msg = "";

// --- A. 處理招募函新增 ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_permit'])) {
    $p_no = $_POST['permit_no'];
    $p_type = $_POST['permit_type'];
    $c_name = $_POST['company_name']; // 新增公司別
    $i_date = $_POST['issue_date'];
    $quota = (int)$_POST['quota'];
    
    // 計算到期日 (發文後 6 個月)
    $e_date = date('Y-m-d', strtotime($i_date . ' +6 months'));

    $stmt = $pdo->prepare("INSERT INTO recruitment_permits (permit_no, permit_type, company_name, issue_date, expiry_date, quota_approved) VALUES (?, ?, ?, ?, ?, ?)");
    if($stmt->execute([$p_no, $p_type, $c_name, $i_date, $e_date, $quota])) {
        $msg = "permit_added";
    }
}

// --- B. 處理展延 (+3個月) ---
if (isset($_GET['extend_id'])) {
    $id = (int)$_GET['extend_id'];
    $stmt = $pdo->prepare("SELECT expiry_date, extension_date FROM recruitment_permits WHERE id = ?");
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    if ($p && empty($p['extension_date'])) {
        $ext_date = date('Y-m-d', strtotime($p['expiry_date'] . ' +3 months'));
        $update = $pdo->prepare("UPDATE recruitment_permits SET extension_date = ? WHERE id = ?");
        $update->execute([$ext_date, $id]);
    }
    header("Location: manage_docs.php"); exit;
}

// 取得招募函清單
$permits = $pdo->query("SELECT * FROM recruitment_permits ORDER BY company_name DESC, issue_date DESC")->fetchAll();
// 取得移工清單 (上傳用)
$workers = $pdo->query("SELECT id, worker_no, name_chinese FROM workers ORDER BY worker_no ASC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>招募函與文件管理中心</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f4f7f6; font-family: 'Microsoft JhengHei', sans-serif; }
        .stat-card { border-radius: 12px; border: none; }
        .quota-bar { height: 10px; border-radius: 5px; background-color: #e9ecef; }
        .badge-sanyi { background-color: #e7f5ff; color: #1971c2; border: 1px solid #a5d8ff; } /* 三益藍 */
        .badge-pinyi { background-color: #fff4e6; color: #d9480f; border: 1px solid #ffd8a8; } /* 品益橘 */
    </style>
</head>
<body class="py-4">
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold text-success"><i class="bi bi-file-earmark-check-fill"></i> 招募函管理與效期監控</h2>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">返回首頁</a>
    </div>

    <div class="card shadow-sm mb-4 border-0">
        <div class="card-body">
            <h5 class="fw-bold mb-3"><i class="bi bi-plus-circle"></i> 新增招募許可函</h5>
            <form method="POST" class="row g-3">
                <input type="hidden" name="add_permit" value="1">
                <div class="col-md-2">
                    <label class="form-label small fw-bold">公司別</label>
                    <select name="company_name" class="form-select" required>
                        <option value="三益">三益</option>
                        <option value="品益">品益</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">類別</label>
                    <select name="permit_type" class="form-select">
                        <option value="初招">初招</option>
                        <option value="重招">重招</option>
                        <option value="遞補">遞補</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">招募許可函號</label>
                    <input type="text" name="permit_no" class="form-control" placeholder="輸入函號" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">發文日期</label>
                    <input type="date" name="issue_date" class="form-control" required>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-bold">配額</label>
                    <input type="number" name="quota" class="form-control" min="1" required>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">新增監控</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-5">
        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-calendar-check text-primary"></i> 效期與配額監控看板</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-muted">
                            <th class="ps-4">公司</th>
                            <th>類別</th>
                            <th>招募許可函號</th>
                            <th>有效期限 (6+3)</th>
                            <th>配額進度 (已用/核准)</th>
                            <th class="text-center">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($permits as $p): 
                            $final_expiry = $p['extension_date'] ?: $p['expiry_date'];
                            $is_expired = (strtotime($final_expiry) < time());
                            $percent = ($p['quota_approved'] > 0) ? round(($p['quota_used'] / $p['quota_approved']) * 100) : 0;
                            $comp_class = ($p['company_name'] == '三益') ? 'badge-sanyi' : 'badge-pinyi';
                        ?>
                        <tr class="<?php echo ($is_expired) ? 'table-light text-muted' : ''; ?>">
                            <td class="ps-4">
                                <span class="badge <?php echo $comp_class; ?>"><?php echo $p['company_name']; ?></span>
                            </td>
                            <td><span class="badge bg-secondary"><?php echo $p['permit_type']; ?></span></td>
                            <td class="fw-bold"><?php echo htmlspecialchars($p['permit_no']); ?></td>
                            <td>
                                <div class="<?php echo ($is_expired) ? '' : 'text-danger fw-bold'; ?>">
                                    <?php echo $final_expiry; ?>
                                </div>
                                <?php if($p['extension_date']): ?>
                                    <span class="badge bg-warning text-dark small">已展延</span>
                                <?php elseif(!$is_expired): ?>
                                    <small class="text-muted">原到期：<?php echo $p['expiry_date']; ?></small>
                                <?php endif; ?>
                            </td>
                            <td style="min-width: 180px;">
                                <div class="d-flex justify-content-between mb-1 small">
                                    <span><?php echo "{$p['quota_used']} / {$p['quota_approved']} 人"; ?></span>
                                    <span><?php echo $percent; ?>%</span>
                                </div>
                                <div class="progress quota-bar">
                                    <div class="progress-bar bg-<?php echo ($percent >= 100) ? 'danger' : 'success'; ?>" style="width: <?php echo $percent; ?>%"></div>
                                </div>
                            </td>
                            <td class="text-center">
                                <?php if(!$p['extension_date'] && !$is_expired): ?>
                                    <a href="manage_docs.php?extend_id=<?php echo $p['id']; ?>" class="btn btn-sm btn-outline-warning fw-bold" onclick="return confirm('確認要申請展延 3 個月嗎？')">展延</a>
                                <?php endif; ?>
                                <?php if($is_expired): ?>
                                    <span class="text-danger small fw-bold">已過期</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(empty($permits)): ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">暫無招募函監控資料</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-cloud-arrow-up text-success"></i> 移工電子附件上傳</h5>
        </div>
        <div class="card-body">
            <form action="manage_docs.php" method="POST" enctype="multipart/form-data" class="row g-3">
                <div class="col-md-3">
                    <select name="worker_id" class="form-select" required>
                        <option value="">選擇移工...</option>
                        <?php foreach($workers as $wk): ?>
                            <option value="<?php echo $wk['id']; ?>"><?php echo "[{$wk['worker_no']}] {$wk['name_chinese']}"; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <input type="text" name="doc_type" class="form-control" placeholder="文件類別(例:居留證)" required>
                </div>
                <div class="col-md-4">
                    <input type="file" name="doc_file" class="form-control" required>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-success w-100 fw-bold">開始上傳</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>