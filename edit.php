<?php
require 'db.php';
session_start();

// 安全性檢查：確保使用者已登入
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error_msg = '';

// --- 1. 處理更新請求 ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        // A. 唯一性檢查 (排除自己，避免更新時撞號)
        $check_fields = [
            'worker_no' => '工號',
            'passport_no' => '護照號碼',
            'arc_no' => '居留證號'
        ];

        foreach ($check_fields as $col => $label) {
            if (!empty($_POST[$col])) {
                $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM workers WHERE $col = ? AND id != ?");
                $check_stmt->execute([$_POST[$col], $id]);
                if ($check_stmt->fetchColumn() > 0) {
                    throw new Exception("儲存失敗：該「{$label}」已被其他移工使用。");
                }
            }
        }

        // B. 照片處理 (檢查目錄是否存在)
        $photo_sql = "";
        $photo_params = [];
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
            if (!is_dir('uploads')) { mkdir('uploads', 0777, true); }
            $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $photo_name = "IMG_" . time() . "_" . rand(1000, 9999) . "." . $ext;
            
            if (move_uploaded_file($_FILES['photo']['tmp_name'], "uploads/" . $photo_name)) {
                $photo_sql = "photo_path = ?, ";
                $photo_params[] = $photo_name;
            }
        }

        // C. 定義所有欄位
        $fields = [
            'company_name', 'agency_name', 'worker_no', 'nationality', 'name_chinese', 
            'name_native', 'gender', 'birthday', 'phone', 'residence_address', 'department', 
            'job_title', 'specialty_main', 'specialty_sub', 'language_level', 'work_unit', 
            'passport_no', 'passport_expiry_date', 'arc_no', 'arc_expiry_date', 'unified_id', 
            'contract_start_date', 'contract_end_date', 'renewal_s1', 'renewal_e1', 
            'renewal_company1', 'renewal_s2', 'renewal_e2', 'renewal_company2', 
            'renewal_s3', 'renewal_e3', 'renewal_company3', 'recruitment_permit_no', 
            'recruitment_permit_date', 'recruitment_agency_applicant', 'recruitment_agency_user', 
            'intro_permit_no', 'intro_permit_date', 'employment_permit_no', 'employment_permit_date', 
            'entry_date', 'transfer_no', 'transfer_date', 'abscond_date', 'departure_date', 
            'issue_date', 'issue_no', 'approved_count', 'salary_grade', 'levy_level',
            'termination_permit_no', 'termination_permit_date'
        ];

        $update_parts = [];
        $data_params = [];
        foreach ($fields as $field) {
            $update_parts[] = "$field = ?";
            // 日期欄位空值處理為 NULL
            if (strpos($field, 'date') !== false || $field == 'birthday') {
                $data_params[] = (!empty($_POST[$field]) ? $_POST[$field] : null);
            } else {
                $data_params[] = $_POST[$field] ?? '';
            }
        }
        
        // 組合 SQL
        $sql = "UPDATE workers SET $photo_sql " . implode(', ', $update_parts) . " WHERE id = ?";
        // 合併參數：[照片檔名] + [所有欄位資料] + [移工ID]
        $final_params = array_merge($photo_params, $data_params, [$id]);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($final_params);
        
        header("Location: list.php?msg=updated");
        exit;
    } catch (Exception $e) {
        $error_msg = $e->getMessage();
    }
}

// --- 2. 讀取現有資料 ---
$stmt = $pdo->prepare("SELECT * FROM workers WHERE id = ?");
$stmt->execute([$id]);
$w = $stmt->fetch();
if (!$w) { die("找不到該移工資料。"); }

// 計算年齡
$age = "";
if (!empty($w['birthday'])) {
    $birthDate = new DateTime($w['birthday']);
    $today = new DateTime('today');
    $age = $birthDate->diff($today)->y;
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>編輯移工檔案 | MWMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background: #f0f2f5; font-family: 'Microsoft JhengHei', sans-serif; padding: 20px; }
        .tab-radio { display: none; }
        .tab-nav { display: flex; border-bottom: 2px solid #dee2e6; margin-bottom: 0; }
        .tab-label { padding: 12px 25px; cursor: pointer; background: #e9ecef; border: 1px solid #dee2e6; border-bottom: none; margin-right: 5px; border-radius: 8px 8px 0 0; color: #666; font-weight: bold; transition: 0.3s; }
        .tab-pane-custom { display: none; padding: 30px; border: 1px solid #dee2e6; border-top: none; background: #fff; border-radius: 0 0 8px 8px; min-height: 520px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        
        /* 頁籤選中效果 */
        #t-1:checked ~ .tab-nav label[for="t-1"], #t-2:checked ~ .tab-nav label[for="t-2"], 
        #t-3:checked ~ .tab-nav label[for="t-3"], #t-4:checked ~ .tab-nav label[for="t-4"] 
        { background: #fff; border-top: 4px solid #ffc107; color: #000; position: relative; top: 1px; }
        
        #t-1:checked ~ .tab-content #c-1, #t-2:checked ~ .tab-content #c-2, 
        #t-3:checked ~ .tab-content #c-3, #t-4:checked ~ .tab-content #c-4 { display: block; }
        
        .form-label { font-weight: bold; font-size: 0.85rem; color: #444; margin-top: 10px; display: block; }
        .photo-preview { width: 140px; height: 180px; object-fit: cover; border: 2px solid #eee; border-radius: 8px; background: #f8f9fa; }
        .section-title { border-left: 5px solid #ffc107; padding-left: 10px; margin: 25px 0 10px 0; font-weight: bold; color: #333; background: #fdf7e3; padding: 8px 10px; border-radius: 0 4px 4px 0; }
        .btn-warning { color: #000; }
    </style>
</head>
<body>

<div class="container bg-white p-4 rounded shadow">
    <h4 class="fw-bold mb-4 border-bottom pb-2">✏️ 編輯移工檔案: <?php echo htmlspecialchars($w['name_chinese']); ?></h4>

    <?php if ($error_msg): ?>
        <div class="alert alert-danger shadow-sm">⚠️ <?php echo htmlspecialchars($error_msg); ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="radio" name="tabs" id="t-1" class="tab-radio" checked>
        <input type="radio" name="tabs" id="t-2" class="tab-radio">
        <input type="radio" name="tabs" id="t-3" class="tab-radio">
        <input type="radio" name="tabs" id="t-4" class="tab-radio">
        
        <div class="tab-nav">
            <label for="t-1" class="tab-label">1. 基本與專長</label>
            <label for="t-2" class="tab-label">2. 證件與續聘</label>
            <label for="t-3" class="tab-label">3. 招募監控</label>
            <label for="t-4" class="tab-label">4. 發文日期</label>
        </div>

        <div class="tab-content">
            <div id="c-1" class="tab-pane-custom">
                <div class="row">
                    <div class="col-md-3 text-center border-end">
                        <img src="uploads/<?php echo (!empty($w['photo_path']) ? htmlspecialchars($w['photo_path']) : 'default.png'); ?>" class="photo-preview mb-3 shadow-sm">
                        <div class="px-3">
                            <label class="form-label">更換大頭照</label>
                            <input type="file" name="photo" class="form-control form-control-sm" accept="image/*">
                        </div>
                    </div>
                    <div class="col-md-9">
                        <div class="row g-2">
                            <div class="col-md-4"><label class="form-label">公司別</label><input name="company_name" class="form-control" value="<?php echo htmlspecialchars($w['company_name']); ?>"></div>
                            <div class="col-md-4"><label class="form-label">仲介公司</label><input name="agency_name" class="form-control" value="<?php echo htmlspecialchars($w['agency_name']); ?>"></div>
                            <div class="col-md-4"><label class="form-label text-danger">工號 (唯一)</label><input name="worker_no" class="form-control fw-bold" value="<?php echo htmlspecialchars($w['worker_no']); ?>" required></div>
                            
                            <div class="col-md-4"><label class="form-label">中文姓名</label><input name="name_chinese" class="form-control" value="<?php echo htmlspecialchars($w['name_chinese']); ?>" required></div>
                            <div class="col-md-4"><label class="form-label">英文原名</label><input name="name_native" class="form-control" value="<?php echo htmlspecialchars($w['name_native']); ?>"></div>
                            <div class="col-md-4"><label class="form-label">國籍</label><input name="nationality" class="form-control" value="<?php echo htmlspecialchars($w['nationality']); ?>"></div>
                            
                            <div class="col-md-2"><label class="form-label">性別</label><select name="gender" class="form-select"><option value="男" <?php echo ($w['gender']=='男'?'selected':''); ?>>男</option><option value="女" <?php echo ($w['gender']=='女'?'selected':''); ?>>女</option></select></div>
                            <div class="col-md-3"><label class="form-label">生日</label><input type="date" name="birthday" class="form-control" value="<?php echo $w['birthday']; ?>"></div>
                            <div class="col-md-2"><label class="form-label">年齡</label><input class="form-control bg-light" value="<?php echo $age; ?>" readonly></div>
                            <div class="col-md-5"><label class="form-label">居住地址</label><input name="residence_address" class="form-control" value="<?php echo htmlspecialchars($w['residence_address']); ?>"></div>
                            
                            <div class="col-12 section-title">🛠️ 職務與能力</div>
                            <div class="col-md-3"><label class="form-label">職稱</label><input name="job_title" class="form-control" value="<?php echo htmlspecialchars($w['job_title']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">主要專長</label><input name="specialty_main" class="form-control" value="<?php echo htmlspecialchars($w['specialty_main']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">語言程度</label><input name="language_level" class="form-control" value="<?php echo htmlspecialchars($w['language_level']); ?>"></div>
                            <div class="col-md-3"><label class="form-label">工作單位</label><input name="work_unit" class="form-control" value="<?php echo htmlspecialchars($w['work_unit']); ?>"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="c-2" class="tab-pane-custom">
                <div class="row g-3">
                    <div class="col-md-3"><label class="form-label text-danger">護照號碼</label><input name="passport_no" class="form-control fw-bold" value="<?php echo htmlspecialchars($w['passport_no']); ?>"></div>
                    <div class="col-md-3"><label class="form-label">護照效期</label><input type="date" name="passport_expiry_date" class="form-control" value="<?php echo $w['passport_expiry_date']; ?>"></div>
                    <div class="col-md-3"><label class="form-label text-danger">居留證號 (ARC)</label><input name="arc_no" class="form-control fw-bold" value="<?php echo htmlspecialchars($w['arc_no']); ?>"></div>
                    <div class="col-md-3"><label class="form-label">ARC 效期</label><input type="date" name="arc_expiry_date" class="form-control" value="<?php echo $w['arc_expiry_date']; ?>"></div>
                    
                    <div class="col-12 section-title">🔄 續聘紀錄</div>
                    <div class="col-md-4"><label class="form-label">續聘1 (起訖日)</label>
                        <div class="input-group">
                            <input type="date" name="renewal_s1" class="form-control" value="<?php echo $w['renewal_s1']; ?>">
                            <input type="date" name="renewal_e1" class="form-control" value="<?php echo $w['renewal_e1']; ?>">
                        </div>
                    </div>
                    <div class="col-md-8"><label class="form-label">續聘1公司</label><input name="renewal_company1" class="form-control" value="<?php echo htmlspecialchars($w['renewal_company1']); ?>"></div>
                    
                    <div class="col-md-4"><label class="form-label">續聘2 (起訖日)</label>
                        <div class="input-group">
                            <input type="date" name="renewal_s2" class="form-control" value="<?php echo $w['renewal_s2']; ?>">
                            <input type="date" name="renewal_e2" class="form-control" value="<?php echo $w['renewal_e2']; ?>">
                        </div>
                    </div>
                    <div class="col-md-8"><label class="form-label">續聘2公司</label><input name="renewal_company2" class="form-control" value="<?php echo htmlspecialchars($w['renewal_company2']); ?>"></div>
                </div>
            </div>

            <div id="c-3" class="tab-pane-custom">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">初招(重招)函號</label><input name="recruitment_permit_no" class="form-control" value="<?php echo htmlspecialchars($w['recruitment_permit_no']); ?>"></div>
                    <div class="col-md-6"><label class="form-label">招募函日期</label><input type="date" name="recruitment_permit_date" class="form-control" value="<?php echo $w['recruitment_permit_date']; ?>"></div>
                    <div class="col-md-6"><label class="form-label">代辦仲介</label><input name="recruitment_agency_applicant" class="form-control" value="<?php echo htmlspecialchars($w['recruitment_agency_applicant']); ?>"></div>
                    <div class="col-md-3"><label class="form-label">核准人數</label><input type="number" name="approved_count" class="form-control" value="<?php echo (int)$w['approved_count']; ?>"></div>
                    <div class="col-md-3"><label class="form-label">安定費級別</label><input name="levy_level" class="form-control" value="<?php echo htmlspecialchars($w['levy_level']); ?>"></div>
                </div>
            </div>

            <div id="c-4" class="tab-pane-custom">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">聘僱許可函號</label><input name="employment_permit_no" class="form-control" value="<?php echo htmlspecialchars($w['employment_permit_no']); ?>"></div>
                    <div class="col-md-6"><label class="form-label">聘僱許可日期</label><input type="date" name="employment_permit_date" class="form-control" value="<?php echo $w['employment_permit_date']; ?>"></div>
                    
                    <div class="col-md-4"><label class="form-label">入境日期</label><input type="date" name="entry_date" class="form-control" value="<?php echo $w['entry_date']; ?>"></div>
                    <div class="col-md-4"><label class="form-label text-danger">報備逃逸</label><input type="date" name="abscond_date" class="form-control" value="<?php echo $w['abscond_date']; ?>"></div>
                    <div class="col-md-4"><label class="form-label">離境日期</label><input type="date" name="departure_date" class="form-control" value="<?php echo $w['departure_date']; ?>"></div>
                    
                    <div class="col-md-6"><label class="form-label text-secondary">廢聘許可函號</label><input name="termination_permit_no" class="form-control" value="<?php echo htmlspecialchars($w['termination_permit_no']); ?>"></div>
                    <div class="col-md-6"><label class="form-label text-secondary">廢聘許可日期</label><input type="date" name="termination_permit_date" class="form-control" value="<?php echo $w['termination_permit_date']; ?>"></div>
                </div>
            </div>
        </div>

        <div class="mt-4 border-top pt-4 text-center">
            <button type="submit" class="btn btn-warning px-5 fw-bold shadow">
                <i class="fas fa-save"></i> 儲存更新資料
            </button>
            <a href="list.php" class="btn btn-outline-secondary px-4 ms-2">
                <i class="fas fa-undo"></i> 放棄並返回
            </a>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>